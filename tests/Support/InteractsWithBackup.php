<?php

namespace Tests\Support;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Gedeelde opzet voor de back-uptests: een eigen tijdelijke map, een SQLite-bestand als "productiedatabase", een
 * nagemaakte .env en een nagemaakte Dropbox. Er gaat niets naar buiten en de echte .env wordt niet aangeraakt.
 */
trait InteractsWithBackup
{
    protected string $backupWork;

    /** @var array<int, array{path: string, body: string}> wat er naar Dropbox is "geüpload" */
    protected array $uploads = [];

    /** @var array<int, string> paden die in Dropbox zijn "weggehaald" */
    protected array $deleted = [];

    protected function setUpBackup(): void
    {
        $this->backupWork = sys_get_temp_dir().'/pmp-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->backupWork);

        // Een databasebestand buiten de transactie van RefreshDatabase, zoals de echte database op de server.
        $database = $this->backupWork.'/printmijnpdf.sqlite';
        touch($database);
        config(['database.connections.backup_sqlite' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::connection('backup_sqlite')->statement('create table proef (naam text)');
        DB::connection('backup_sqlite')->table('proef')->insert(['naam' => 'staat in de dump']);

        file_put_contents($this->backupWork.'/env', "APP_KEY=base64:nagemaakt\nMOLLIE_KEY=test_nagemaakt\n");

        config([
            'backup.temp' => $this->backupWork.'/temp',
            'backup.connection' => 'backup_sqlite',
            'backup.files' => ['.env' => $this->backupWork.'/env'],
            'backup.name' => 'printmijnpdf.nl',
            'backup.keep' => 14,
            'backup.dropbox.folder' => '/PrintMijnPDF-back-up',
            'backup.dropbox.app_key' => null,
            'backup.dropbox.app_secret' => null,
            'backup.dropbox.refresh_token' => null,
            'backup.password' => null,
        ]);
    }

    protected function tearDownBackup(): void
    {
        DB::purge('backup_sqlite');
        File::deleteDirectory($this->backupWork);
    }

    /** Zet de vier waarden die de back-up aanzetten. */
    protected function configureBackup(): void
    {
        config([
            'backup.dropbox.app_key' => 'sleutel',
            'backup.dropbox.app_secret' => 'geheim',
            'backup.dropbox.refresh_token' => 'verversen',
            'backup.password' => 'Test-Wachtwoord-123',
        ]);
    }

    /**
     * Een nagemaakte Dropbox.
     *
     * @param  array<int, array<string, mixed>>  $entries  wat er al in de map staat
     * @param  callable|null  $upload  eigen antwoord op een upload (voor fouten)
     * @param  callable|null  $list  eigen antwoord op het uitlezen van de map (voor fouten)
     */
    protected function fakeDropbox(array $entries = [], ?callable $upload = null, ?callable $list = null): void
    {
        Http::fake([
            'api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'toegang', 'expires_in' => 14400]),
            'content.dropboxapi.com/2/files/upload' => $upload ?? function ($request) {
                $path = json_decode($request->header('Dropbox-API-Arg')[0], true)['path'];
                $this->uploads[] = ['path' => $path, 'body' => $request->body()];

                return Http::response(['name' => basename($path), 'path_display' => $path, 'size' => strlen($request->body())]);
            },
            'api.dropboxapi.com/2/files/list_folder' => $list ?? Http::response(['entries' => $entries, 'has_more' => false]),
            'api.dropboxapi.com/2/files/delete_v2' => function ($request) {
                $this->deleted[] = $request['path'];

                return Http::response(['metadata' => ['path_display' => $request['path']]]);
            },
        ]);
    }

    /** Opent de laatst geüploade ZIP. */
    protected function uploadedZip(?string $password = 'Test-Wachtwoord-123'): ZipArchive
    {
        $file = $this->backupWork.'/geupload-'.count($this->uploads).'.zip';
        file_put_contents($file, end($this->uploads)['body']);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        if ($password !== null) {
            $zip->setPassword($password);
        }

        return $zip;
    }

    /** @return array<int, string> de namen in de ZIP */
    protected function zipNames(ZipArchive $zip): array
    {
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);

        return $names;
    }

    /** Wat er na een run nog in de tijdelijke map staat (het slotbestand telt niet mee). */
    protected function leftovers(): array
    {
        if (! is_dir($this->backupWork.'/temp')) {
            return [];
        }

        return array_values(array_diff(scandir($this->backupWork.'/temp'), ['.', '..', 'backup.lock']));
    }

    protected function backupOrder(string $status, string $pdf): Order
    {
        Storage::disk('local')->put($pdf, '%PDF-1.4 '.$pdf);

        return Order::create([
            'order_number' => 'PMP-'.strtoupper(uniqid()),
            'status' => $status,
            'pdf_original_name' => 'document.pdf',
            'pdf_stored_name' => basename($pdf),
            'pdf_path' => $pdf,
            'page_count' => 8,
            'format' => 'A4',
            'binding_type' => 'loose',
            'print_side' => 'single',
            'quantity' => 1,
            'price_startup' => 1000,
            'price_pages' => 80,
            'price_binding' => 0,
            'price_shipping' => 750,
            'price_total' => 1830,
            'customer_name' => 'Roxanne Planken',
            'customer_email' => 'roxanne@example.com',
            'address_street' => 'Dorpsstraat',
            'address_number' => '12',
            'address_postcode' => '1234AB',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ]);
    }
}
