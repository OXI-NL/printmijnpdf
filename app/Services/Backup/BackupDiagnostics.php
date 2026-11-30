<?php

namespace App\Services\Backup;

use App\Models\BackupRun;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

/**
 * De knop "Test back-up" op Admin → Back-up: staan de instellingen er, kan deze server een ZIP met wachtwoord maken
 * en de database wegschrijven, hoeveel gaat er mee, en is Dropbox bereikbaar. Er wordt niets verstuurd of gewijzigd.
 */
class BackupDiagnostics
{
    public function __construct(private DropboxClient $dropbox, private BackupFiles $files) {}

    /**
     * @return array<int, array{label: string, ok: bool, detail: string, hint: string|null}>
     */
    public function run(): array
    {
        $missing = BackupSettings::missing();

        $checks = [[
            'label' => 'Instellingen',
            'ok' => $missing === [],
            'detail' => $missing === []
                ? 'De gegevens van Dropbox en het wachtwoord van de ZIP zijn ingesteld. Map in Dropbox: '.BackupSettings::folder().'.'
                : 'Leeg: '.implode(', ', $missing).'.',
            'hint' => $missing === [] ? null
                : 'Zet ze in Ploi → '.BackupSettings::site().' → Environment. De drie DROPBOX-waarden mogen dezelfde zijn als bij het ERP. Bewaar BACKUP_ARCHIVE_PASSWORD ook in je wachtwoordkluis: zonder is een back-up niet te openen.',
        ]];

        $aes = BackupArchive::isSupported();
        $checks[] = [
            'label' => 'ZIP met wachtwoord',
            'ok' => $aes,
            'detail' => $aes ? 'PHP kan een ZIP met AES-256 maken.' : 'De zip-uitbreiding van PHP ontbreekt of kan niet versleutelen.',
            'hint' => $aes ? null : 'Laat de zip-uitbreiding van PHP (met libzip 1.2 of nieuwer) op de server installeren.',
        ];

        $checks[] = $this->dumpCheck();
        $checks[] = $this->contentCheck();

        if (DropboxClient::isConfigured()) {
            $checks[] = $this->dropboxCheck();
        }

        return $checks;
    }

    /**
     * @return array{label: string, ok: bool, detail: string, hint: string|null}
     */
    private function dumpCheck(): array
    {
        $driver = DatabaseDumper::driver();
        if ($driver === 'sqlite') {
            $file = (string) config('database.connections.'.DatabaseDumper::connection().'.database');
            $ok = is_file($file) && is_readable($file);

            return [
                'label' => 'Database wegschrijven',
                'ok' => $ok,
                'detail' => $ok ? 'Database van het type SQLite ('.BackupRun::formatBytes((int) filesize($file)).'): een kopie van het bestand gaat in de back-up.' : 'Het SQLite-bestand is niet te lezen.',
                'hint' => null,
            ];
        }
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return ['label' => 'Database wegschrijven', 'ok' => false, 'detail' => 'Database van het type '.($driver ?: 'onbekend').': daar kan de site geen back-up van maken.', 'hint' => null];
        }

        $program = (string) config('backup.mysqldump', 'mysqldump');
        try {
            $result = Process::timeout(10)->run([$program, '--version']);
            $ok = $result->successful();
            $detail = $ok ? trim($result->output()) : Str::limit(trim($result->errorOutput() ?: $result->output()), 300);
        } catch (Throwable $e) {
            $ok = false;
            $detail = Str::limit($e->getMessage(), 300);
        }

        return [
            'label' => 'Database wegschrijven (mysqldump)',
            'ok' => $ok,
            'detail' => $detail !== '' ? $detail : 'Het programma gaf geen antwoord.',
            'hint' => $ok ? null : 'Het programma mysqldump is niet gevonden. Zet het volledige pad in BACKUP_MYSQLDUMP (bijvoorbeeld /usr/bin/mysqldump).',
        ];
    }

    /**
     * @return array{label: string, ok: bool, detail: string, hint: string|null}
     */
    private function contentCheck(): array
    {
        try {
            $summary = $this->files->summary();

            return [
                'label' => 'Wat er meegaat',
                'ok' => true,
                'detail' => 'Naast de database: '.($summary['files'] === 1 ? '1 bestand' : "{$summary['files']} bestanden").', samen '
                    .BackupRun::formatBytes($summary['bytes']).'. Daarbij de PDF van '
                    .($summary['order_pdfs'] === 1 ? '1 order die' : "{$summary['order_pdfs']} orders die").' nog gemaakt moet'.($summary['order_pdfs'] === 1 ? '' : 'en').' worden.',
                'hint' => null,
            ];
        } catch (Throwable $e) {
            return ['label' => 'Wat er meegaat', 'ok' => false, 'detail' => Str::limit($e->getMessage(), 300), 'hint' => null];
        }
    }

    /**
     * @return array{label: string, ok: bool, detail: string, hint: string|null}
     */
    private function dropboxCheck(): array
    {
        try {
            $prefix = BackupSettings::prefix();
            $own = array_filter($this->dropbox->listFiles(BackupSettings::folder()), fn (array $file) => str_starts_with($file['name'], $prefix));
            $count = count($own);

            return [
                'label' => 'Verbinding met Dropbox',
                'ok' => true,
                'detail' => 'Dropbox is bereikbaar en de toegang wordt geaccepteerd. In '.BackupSettings::folder().' '
                    .($count === 1 ? 'staat 1 back-up' : "staan {$count} back-ups").' van deze site.'
                    // Lezen is hiermee bewezen, schrijven nog niet: dat zegt de test er alleen bij zolang er niets staat.
                    .($count === 0 ? ' Of de site er ook mag schrijven, blijkt bij de eerste back-up.' : ''),
                'hint' => null,
            ];
        } catch (Throwable $e) {
            return ['label' => 'Verbinding met Dropbox', 'ok' => false, 'detail' => Str::limit($e->getMessage(), 500), 'hint' => null];
        }
    }
}
