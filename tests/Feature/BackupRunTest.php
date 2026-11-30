<?php

namespace Tests\Feature;

use App\Mail\BackupFailed;
use App\Models\BackupRun;
use App\Services\Backup\BackupException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\Support\InteractsWithBackup;
use Tests\TestCase;
use ZipArchive;

/** De nachtelijke back-up naar Dropbox: wat erin zit, wat niet, en wat er gebeurt als het misgaat (docs/back-up.md) */
class BackupRunTest extends TestCase
{
    use InteractsWithBackup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBackup();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        $this->tearDownBackup();
        parent::tearDown();
    }

    public function test_zonder_instellingen_doet_de_nachtelijke_ronde_niets(): void
    {
        Http::fake();

        $this->artisan('backup:run')->expectsOutputToContain('niet ingesteld')->assertSuccessful();

        $this->assertSame(0, BackupRun::count());
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_back_up_gaat_versleuteld_naar_dropbox_met_de_juiste_inhoud(): void
    {
        $this->travelTo('2026-12-01 04:30:00');
        $this->configureBackup();
        $this->fakeDropbox();

        $open = $this->backupOrder('paid', 'pdfs/open.pdf');
        Storage::disk('local')->put('pdfs/open-thumb.png', 'png');
        $inProductie = $this->backupOrder('processing', 'pdfs/in-productie.pdf');
        $wachtOpBetaling = $this->backupOrder('pending', 'pdfs/wacht.pdf');
        foreach (['shipped', 'delivered', 'cancelled', 'refunded'] as $klaar) {
            $this->backupOrder($klaar, "pdfs/{$klaar}.pdf");
            Storage::disk('local')->put("pdfs/{$klaar}-thumb.png", 'png');
        }
        Storage::disk('local')->put('pdfs/imposed/'.$open->order_number.'.pdf', '%PDF-1.4 inslag');
        Storage::disk('local')->put('invoices/PMP-2026-0001.pdf', '%PDF-1.4 factuur');
        Storage::disk('local')->put('credit_notes/C-PMP-261028-0001.pdf', '%PDF-1.4 creditnota');
        Storage::disk('local')->put('labels/'.$open->order_number.'.pdf', '%PDF-1.4 label');

        $this->artisan('backup:run')->expectsOutputToContain('Back-up gelukt')->assertSuccessful();

        $run = BackupRun::sole();
        $this->assertSame(BackupRun::SUCCEEDED, $run->status);
        $this->assertSame('/PrintMijnPDF-back-up/printmijnpdf-nl-2026-12-01_0430.zip', $run->remote_path);
        $this->assertSame($run->remote_path, $this->uploads[0]['path']);
        $this->assertSame(strlen($this->uploads[0]['body']), $run->size_bytes);
        $this->assertSame(9, $run->file_count);
        $this->assertNull($run->message);

        $zip = $this->uploadedZip();
        $this->assertSame([
            '.env',
            'database/printmijnpdf.sqlite',
            'storage/app/private/credit_notes/C-PMP-261028-0001.pdf',
            'storage/app/private/invoices/PMP-2026-0001.pdf',
            'storage/app/private/labels/'.$open->order_number.'.pdf',
            'storage/app/private/pdfs/in-productie.pdf',
            'storage/app/private/pdfs/open-thumb.png',
            'storage/app/private/pdfs/open.pdf',
            'storage/app/private/pdfs/wacht.pdf',
        ], $this->zipNames($zip));

        // Elk bestand is versleuteld met AES-256 en met het wachtwoord te lezen
        foreach ($this->zipNames($zip) as $name) {
            $this->assertSame(ZipArchive::EM_AES_256, $zip->statName($name)['encryption_method'], $name);
        }
        $this->assertSame('%PDF-1.4 pdfs/open.pdf', $zip->getFromName('storage/app/private/pdfs/open.pdf'));
        $this->assertStringContainsString('APP_KEY=base64:nagemaakt', $zip->getFromName('.env'));

        // De database in de ZIP is een werkende kopie
        $restored = $this->backupWork.'/teruggezet.sqlite';
        file_put_contents($restored, $zip->getFromName('database/printmijnpdf.sqlite'));
        $this->assertSame('staat in de dump', (new PDO('sqlite:'.$restored))->query('select naam from proef')->fetchColumn());
        $zip->close();

        // Zonder wachtwoord is er niets te lezen
        $dicht = $this->uploadedZip(password: null);
        $this->assertFalse(@$dicht->getFromName('.env'));
        $dicht->close();
        $this->assertStringNotContainsString('APP_KEY', $this->uploads[0]['body']);
        $this->assertStringNotContainsString('staat in de dump', $this->uploads[0]['body']);

        // Op de server blijft niets achter
        $this->assertSame([], $this->leftovers());
        Mail::assertNothingSent();
    }

    public function test_opruimen_laat_de_laatste_14_en_alles_van_anderen_staan(): void
    {
        $this->travelTo('2026-12-20 04:30:00');
        $this->configureBackup();

        $entries = [];
        for ($day = 1; $day <= 16; $day++) {
            $name = sprintf('printmijnpdf-nl-2026-12-%02d_0430.zip', $day);
            $entries[] = ['.tag' => 'file', 'name' => $name, 'path_display' => '/PrintMijnPDF-back-up/'.$name, 'size' => 100];
        }
        // Niet van deze site, geen ZIP, of een map: blijft altijd staan
        $entries[] = ['.tag' => 'file', 'name' => 'erp-erp-nivo-com-2026-11-01_0230.zip', 'path_display' => '/PrintMijnPDF-back-up/erp-erp-nivo-com-2026-11-01_0230.zip', 'size' => 100];
        $entries[] = ['.tag' => 'file', 'name' => 'printmijnpdf-nl-notities.txt', 'path_display' => '/PrintMijnPDF-back-up/printmijnpdf-nl-notities.txt', 'size' => 10];
        $entries[] = ['.tag' => 'folder', 'name' => 'printmijnpdf-nl-2026-01-01_0430.zip', 'path_display' => '/PrintMijnPDF-back-up/printmijnpdf-nl-2026-01-01_0430.zip'];
        $this->fakeDropbox($entries);

        $this->artisan('backup:run')->assertSuccessful();

        $this->assertSame([
            '/PrintMijnPDF-back-up/printmijnpdf-nl-2026-12-02_0430.zip',
            '/PrintMijnPDF-back-up/printmijnpdf-nl-2026-12-01_0430.zip',
        ], $this->deleted);
        $this->assertSame(2, BackupRun::sole()->pruned);
    }

    public function test_mislukt_opruimen_is_een_aantekening_geen_mislukte_back_up(): void
    {
        $this->configureBackup();
        $this->fakeDropbox(list: fn () => Http::response(['error_summary' => 'other/..'], 500));

        $this->artisan('backup:run')->assertSuccessful();

        $run = BackupRun::sole();
        $this->assertSame(BackupRun::SUCCEEDED, $run->status);
        $this->assertStringContainsString('Oude back-ups opruimen lukte niet', $run->message);
        Mail::assertNothingSent();
    }

    public function test_mislukken_mailt_de_beheerder_en_laat_niets_achter(): void
    {
        $this->configureBackup();
        config(['mail.admin_email' => 'beheer@example.com']);
        $this->fakeDropbox(upload: fn () => Http::response(['error_summary' => 'path/insufficient_space/..'], 409));

        $this->artisan('backup:run')->expectsOutputToContain('Back-up mislukt')->assertFailed();

        $run = BackupRun::sole();
        $this->assertSame(BackupRun::FAILED, $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertStringContainsString('De Dropbox is vol', $run->message);
        $this->assertStringNotContainsString('Test-Wachtwoord-123', $run->message);
        $this->assertSame([], $this->leftovers());

        Mail::assertSent(BackupFailed::class, function (BackupFailed $mail) use ($run) {
            $html = $mail->render();

            return $mail->hasTo('beheer@example.com')
                && $mail->run->is($run)
                && str_contains($html, 'De Dropbox is vol')
                && str_contains($html, 'Er is nog geen back-up gelukt');
        });
    }

    public function test_grootte_die_dropbox_terugmeldt_moet_kloppen(): void
    {
        $this->configureBackup();
        $this->fakeDropbox(upload: fn ($request) => Http::response(['size' => strlen($request->body()) - 1]));

        $this->artisan('backup:run')->assertFailed();

        $this->assertStringContainsString('niet volledig aangekomen', BackupRun::sole()->message);
        Mail::assertSent(BackupFailed::class);
    }

    public function test_afgebroken_run_wordt_de_volgende_keer_als_mislukt_afgesloten(): void
    {
        $this->configureBackup();
        $this->fakeDropbox();
        $afgebroken = BackupRun::create(['status' => BackupRun::RUNNING, 'started_at' => now()->subDay()]);

        $this->artisan('backup:run')->assertSuccessful();

        $afgebroken->refresh();
        $this->assertSame(BackupRun::FAILED, $afgebroken->status);
        $this->assertSame(BackupException::interrupted()->getMessage(), $afgebroken->message);
        $this->assertSame(1, BackupRun::where('status', BackupRun::SUCCEEDED)->count());
        $this->assertSame(0, BackupRun::where('status', BackupRun::RUNNING)->count());
    }

    public function test_aangevraagde_back_up_wordt_opgepakt(): void
    {
        $this->configureBackup();
        $this->fakeDropbox();

        // Niets aangevraagd: de minuutronde doet niets
        $this->artisan('backup:run --pending')->assertSuccessful();
        $this->assertSame(0, BackupRun::count());
        $this->assertSame([], $this->uploads);

        $aanvraag = BackupRun::create(['status' => BackupRun::REQUESTED, 'requested_by' => 'Printoperator']);
        $this->artisan('backup:run --pending')->assertSuccessful();

        $this->assertSame(1, BackupRun::count());
        $aanvraag->refresh();
        $this->assertSame(BackupRun::SUCCEEDED, $aanvraag->status);
        $this->assertSame('Printoperator', $aanvraag->requested_by);
        $this->assertCount(1, $this->uploads);
    }

    public function test_aangevraagde_back_up_zonder_instellingen_mislukt_met_uitleg(): void
    {
        Http::fake();
        $aanvraag = BackupRun::create(['status' => BackupRun::REQUESTED]);

        $this->artisan('backup:run --pending')->assertFailed();

        $aanvraag->refresh();
        $this->assertSame(BackupRun::FAILED, $aanvraag->status);
        $this->assertStringContainsString('BACKUP_ARCHIVE_PASSWORD', $aanvraag->message);
        Http::assertNothingSent();
    }

    public function test_er_loopt_er_nooit_meer_dan_een_tegelijk(): void
    {
        $this->configureBackup();
        $this->fakeDropbox();
        $aanvraag = BackupRun::create(['status' => BackupRun::REQUESTED]);

        // Een andere back-up houdt het slot vast
        mkdir($this->backupWork.'/temp', 0700, true);
        $slot = fopen($this->backupWork.'/temp/backup.lock', 'c');
        $this->assertTrue(flock($slot, LOCK_EX | LOCK_NB));

        try {
            $this->artisan('backup:run --pending')->expectsOutputToContain('Er loopt al een back-up')->assertSuccessful();
        } finally {
            flock($slot, LOCK_UN);
            fclose($slot);
        }

        // De aanvraag blijft staan voor de volgende minuut
        $this->assertSame(BackupRun::REQUESTED, $aanvraag->refresh()->status);
        $this->assertSame([], $this->uploads);
        Mail::assertNothingSent();
    }

    public function test_resten_van_een_afgebroken_poging_worden_opgeruimd(): void
    {
        $this->configureBackup();
        $this->fakeDropbox();
        mkdir($this->backupWork.'/temp', 0700, true);
        file_put_contents($this->backupWork.'/temp/printmijnpdf-nl-2026-11-29_0430.dump', 'oude dump');
        file_put_contents($this->backupWork.'/temp/printmijnpdf-nl-2026-11-29_0430.zip', 'halve zip');

        $this->artisan('backup:run')->assertSuccessful();

        $this->assertSame([], $this->leftovers());
    }
}
