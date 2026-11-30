<?php

namespace App\Services\Backup;

use ZipArchive;

/**
 * Pakt de back-up in: één ZIP waarvan elk bestand met het wachtwoord is versleuteld (AES-256). In de ZIP zitten
 * klantgegevens en .env; zonder wachtwoord mag niemand die kunnen lezen, ook niet wie bij de Dropbox kan.
 */
class BackupArchive
{
    /** Bestanden die al zijn samengeperst: opnieuw persen kost alleen rekentijd. */
    private const STORED = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'zip', 'gz'];

    public static function isSupported(): bool
    {
        return class_exists(ZipArchive::class) && ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256);
    }

    /**
     * @param  array<string, string>  $entries  naam in de ZIP => pad op de server
     * @return array{files: int, skipped: int} hoeveel bestanden erin zitten, en hoeveel niet leesbaar waren
     */
    public function create(string $zipFile, array $entries, string $password): array
    {
        if (! self::isSupported()) {
            throw BackupException::encryptionUnsupported();
        }

        $zip = new ZipArchive;
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw BackupException::archiveFailed('het bestand kon niet worden aangemaakt.');
        }

        $files = 0;
        $skipped = 0;

        try {
            foreach ($entries as $name => $path) {
                $name = ltrim(str_replace('\\', '/', (string) $name), '/');
                // Een bestand dat niet te lezen is, laat het sluiten van de hele ZIP mislukken: liever overslaan en melden.
                if (! is_file($path) || ! is_readable($path)) {
                    $skipped++;

                    continue;
                }
                // addFile leest pas bij close(): de bestanden gaan van schijf de ZIP in, niet eerst het geheugen in.
                if (! $zip->addFile($path, $name) || ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
                    throw BackupException::archiveFailed("{$name} kon niet worden toegevoegd.");
                }
                if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::STORED, true)) {
                    $zip->setCompressionName($name, ZipArchive::CM_STORE);
                }
                $files++;
            }
        } catch (BackupException $e) {
            $zip->unchangeAll();
            @$zip->close();

            throw $e;
        }

        // Pas hier worden de bestanden echt gelezen en versleuteld.
        if (@$zip->close() !== true) {
            throw BackupException::archiveFailed('het inpakken is afgebroken (een bestand verdween of de schijf is vol).');
        }

        return ['files' => $files, 'skipped' => $skipped];
    }
}
