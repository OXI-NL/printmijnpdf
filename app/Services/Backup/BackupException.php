<?php

namespace App\Services\Backup;

use DomainException;

/**
 * De back-up naar Dropbox lukte niet. Nederlandse meldingen: ze staan op Admin → Back-up en in de mail aan de
 * beheerder. Er staat nooit een wachtwoord of sleutel in.
 */
class BackupException extends DomainException
{
    /**
     * @param  array<int, string>  $missing  namen van de instellingen in .env die leeg zijn
     */
    public static function notConfigured(array $missing): self
    {
        return new self('De back-up is niet ingesteld: '.implode(', ', $missing).' '.(count($missing) === 1 ? 'is' : 'zijn').' leeg.');
    }

    public static function alreadyRunning(): self
    {
        return new self('Er loopt al een back-up. Wacht tot die klaar is.');
    }

    public static function tempNotWritable(string $directory): self
    {
        return new self("De map waar de back-up wordt klaargezet is niet beschrijfbaar: {$directory}.");
    }

    public static function unsupportedDatabase(string $driver): self
    {
        return new self("Van een database van het type {$driver} kan de site geen back-up maken.");
    }

    public static function dumpFailed(string $detail): self
    {
        return new self('De database kon niet worden weggeschreven: '.($detail !== '' ? $detail : 'geen uitleg van het programma.'));
    }

    public static function dumpIncomplete(): self
    {
        return new self('De database is niet volledig weggeschreven: het einde van de dump ontbreekt.');
    }

    public static function archiveFailed(string $detail): self
    {
        return new self('De ZIP kon niet worden gemaakt: '.$detail);
    }

    public static function encryptionUnsupported(): self
    {
        return new self('Deze server kan geen ZIP met wachtwoord (AES-256) maken: de zip-uitbreiding van PHP ondersteunt dat niet.');
    }

    public static function dropbox(string $detail): self
    {
        return new self('Dropbox: '.$detail);
    }

    public static function interrupted(): self
    {
        return new self('De back-up is afgebroken voordat hij klaar was (de server is herstart of het proces is gestopt).');
    }
}
