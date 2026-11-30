<?php

namespace Tests\Feature;

use App\Models\BackupRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\InteractsWithBackup;
use Tests\TestCase;

/** Admin → Back-up: zien of hij aan staat en gelukt is, testen, en er met de knop een aanvragen */
class AdminBackupTest extends TestCase
{
    use InteractsWithBackup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBackup();
    }

    protected function tearDown(): void
    {
        $this->tearDownBackup();
        parent::tearDown();
    }

    private function admin(): static
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_username' => 'Printoperator']);
    }

    public function test_zonder_inloggen_geen_toegang(): void
    {
        $this->get('/admin/back-up')->assertRedirect(route('admin.login'));
        $this->post('/admin/back-up/test')->assertRedirect(route('admin.login'));
        $this->post('/admin/back-up/nu')->assertRedirect(route('admin.login'));
        $this->assertSame(0, BackupRun::count());
    }

    public function test_pagina_zegt_dat_de_back_up_uit_staat_en_wat_er_ontbreekt(): void
    {
        $this->admin()->get('/admin/back-up')
            ->assertOk()
            ->assertSee('De back-up staat uit.')
            ->assertSee('DROPBOX_APP_KEY, DROPBOX_APP_SECRET, DROPBOX_REFRESH_TOKEN, BACKUP_ARCHIVE_PASSWORD')
            ->assertSee('04:30 (staat uit)')
            ->assertSee('/PrintMijnPDF-back-up')
            ->assertSee('Er is nog geen back-up gemaakt.');
    }

    public function test_uit_staan_is_boven_de_bestellingen_te_zien_en_aan_staan_met_een_verse_back_up_niet(): void
    {
        $this->admin()->get('/admin/orders')->assertOk()->assertSee('De back-up naar Dropbox staat uit.');

        $this->configureBackup();
        BackupRun::create(['status' => BackupRun::SUCCEEDED, 'started_at' => now()->subHours(3), 'finished_at' => now()->subHours(3), 'size_bytes' => 2048, 'file_count' => 4]);

        $this->admin()->get('/admin/orders')->assertOk()
            ->assertDontSee('zonder back-up')
            ->assertDontSee('staat uit');
    }

    public function test_gemiste_nachten_staan_boven_de_bestellingen(): void
    {
        $this->configureBackup();

        $this->admin()->get('/admin/orders')->assertOk()->assertSee('Er is nog geen back-up naar Dropbox gelukt.');

        // Laatste gelukte back-up van maandagnacht, nu is het donderdagochtend
        $this->travelTo('2026-12-03 09:00:00');
        BackupRun::create(['status' => BackupRun::SUCCEEDED, 'started_at' => '2026-12-01 04:30:00', 'finished_at' => '2026-12-01 04:31:00', 'size_bytes' => 2048, 'file_count' => 4]);
        BackupRun::create(['status' => BackupRun::FAILED, 'started_at' => '2026-12-02 04:30:00', 'finished_at' => '2026-12-02 04:30:05', 'message' => 'Dropbox: geen verbinding.']);

        $this->admin()->get('/admin/orders')->assertOk()
            ->assertSee('2 nachten zonder back-up. De laatste gelukte is van 01-12-2026 04:31.');

        $this->admin()->get('/admin/back-up')->assertOk()
            ->assertSee('2 nachten zonder back-up')
            ->assertSee('Dropbox: geen verbinding.')
            ->assertSee('Mislukt')
            ->assertSee('Gelukt');
    }

    public function test_nu_een_back_up_maken_zet_een_aanvraag_klaar(): void
    {
        $this->configureBackup();

        $this->admin()->post('/admin/back-up/nu')->assertRedirect(route('admin.backup'))->assertSessionHas('success');

        $run = BackupRun::sole();
        $this->assertSame(BackupRun::REQUESTED, $run->status);
        $this->assertSame('Printoperator', $run->requested_by);

        // Een tweede klik maakt geen tweede aanvraag
        $this->admin()->post('/admin/back-up/nu')->assertRedirect(route('admin.backup'))->assertSessionHas('error');
        $this->assertSame(1, BackupRun::count());

        $this->admin()->get('/admin/back-up')->assertOk()->assertSee('Er is een back-up aangevraagd');
    }

    public function test_nu_een_back_up_maken_kan_niet_als_hij_uit_staat(): void
    {
        $this->admin()->post('/admin/back-up/nu')->assertRedirect(route('admin.backup'))->assertSessionHas('error');

        $this->assertSame(0, BackupRun::count());
    }

    public function test_test_back_up_toont_per_onderdeel_de_uitkomst_en_verstuurt_niets(): void
    {
        $this->configureBackup();
        $this->backupOrder('paid', 'pdfs/open.pdf');
        $this->backupOrder('shipped', 'pdfs/verzonden.pdf');
        $this->fakeDropbox([
            ['.tag' => 'file', 'name' => 'printmijnpdf-nl-2026-11-30_0430.zip', 'path_display' => '/PrintMijnPDF-back-up/printmijnpdf-nl-2026-11-30_0430.zip', 'size' => 100],
            ['.tag' => 'file', 'name' => 'iets-anders.zip', 'path_display' => '/PrintMijnPDF-back-up/iets-anders.zip', 'size' => 100],
        ]);

        $this->admin()->followingRedirects()->post('/admin/back-up/test')
            ->assertOk()
            ->assertSee('Uitkomst van de test')
            ->assertSee('De gegevens van Dropbox en het wachtwoord van de ZIP zijn ingesteld.')
            ->assertSee('PHP kan een ZIP met AES-256 maken.')
            ->assertSee('Database van het type SQLite')
            ->assertSee('Naast de database: 2 bestanden')
            ->assertSee('de PDF van 1 order die nog gemaakt moet worden')
            ->assertSee('staat 1 back-up van deze site')
            ->assertDontSee('Niet in orde')
            ->assertDontSee('Test-Wachtwoord-123');

        $this->assertSame([], $this->uploads);
        $this->assertSame([], $this->deleted);
        $this->assertSame(0, BackupRun::count());
    }

    public function test_test_back_up_zegt_wat_er_ontbreekt_zonder_dropbox_aan_te_roepen(): void
    {
        Http::fake();

        $this->admin()->followingRedirects()->post('/admin/back-up/test')
            ->assertOk()
            ->assertSee('Niet in orde')
            ->assertSee('Leeg: DROPBOX_APP_KEY, DROPBOX_APP_SECRET, DROPBOX_REFRESH_TOKEN, BACKUP_ARCHIVE_PASSWORD.')
            ->assertDontSee('Verbinding met Dropbox');

        Http::assertNothingSent();
    }
}
