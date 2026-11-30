<?php

namespace App\Services\Backup;

use Illuminate\Support\Str;

/**
 * Wat de back-up uit .env nodig heeft (config/backup.php), op één plek: staat hij aan, waar komt hij te staan en hoe
 * heten de bestanden.
 */
class BackupSettings
{
    public const DEFAULT_TIME = '04:30';

    public const DEFAULT_FOLDER = '/PrintMijnPDF-back-up';

    /**
     * De namen van de instellingen in .env die nog leeg zijn. Leeg = de back-up kan draaien.
     *
     * @return array<int, string>
     */
    public static function missing(): array
    {
        $missing = DropboxClient::missingSettings();
        if (trim((string) config('backup.password')) === '') {
            $missing[] = 'BACKUP_ARCHIVE_PASSWORD';
        }

        return $missing;
    }

    public static function isConfigured(): bool
    {
        return self::missing() === [];
    }

    /** De map in Dropbox, zoals Dropbox hem schrijft: "/PrintMijnPDF-back-up". */
    public static function folder(): string
    {
        $folder = DropboxClient::path((string) config('backup.dropbox.folder', self::DEFAULT_FOLDER));

        return $folder !== '' ? $folder : self::DEFAULT_FOLDER;
    }

    /**
     * Waar de bestandsnamen van deze site mee beginnen: "printmijnpdf-nl-". Opruimen kijkt alleen naar bestanden met
     * dit begin, zodat iets anders in dezelfde map nooit wordt weggehaald.
     */
    public static function prefix(): string
    {
        $name = trim((string) config('backup.name'));
        if ($name === '') {
            $name = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'printmijnpdf');
        }

        // Een punt wordt een streepje (printmijnpdf.nl → printmijnpdf-nl); slug zou hem weglaten.
        return (Str::slug(str_replace('.', '-', $name)) ?: 'printmijnpdf').'-';
    }

    public static function keep(): int
    {
        return max(1, (int) config('backup.keep', 14));
    }

    /** Het tijdstip van de nachtelijke back-up, als "uu:mm"; een onleesbare waarde valt terug op 04:30. */
    public static function time(): string
    {
        $time = trim((string) config('backup.time', self::DEFAULT_TIME));

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1 ? $time : self::DEFAULT_TIME;
    }

    /** De map op de server waar de dump en de ZIP worden klaargezet. */
    public static function temp(): string
    {
        return rtrim((string) config('backup.temp'), '/');
    }

    /** De naam van de site, voor meldingen en de mail: "printmijnpdf.nl". */
    public static function site(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'PrintMijnPDF');
    }
}
