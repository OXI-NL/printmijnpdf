<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

/**
 * Schrijft de database van de site weg naar één bestand, voor de back-up.
 *
 * MySQL en MariaDB: met mysqldump, in één transactie, zodat de site ondertussen gewoon bestellingen kan aannemen. Het
 * wachtwoord van de database staat niet op de opdrachtregel (daar is het voor andere processen te zien), maar in een
 * tijdelijk instellingenbestand dat alleen de eigenaar kan lezen en dat daarna weer weg is.
 * SQLite: een samenhangende kopie van het databasebestand (VACUUM INTO), ook als er op dat moment iets wordt opgeslagen.
 */
class DatabaseDumper
{
    /**
     * @return string de naam waaronder de dump in de ZIP komt, bijvoorbeeld "database/printmijnpdf.sql"
     */
    public function dump(string $target): string
    {
        $connection = self::connection();
        $config = (array) config("database.connections.{$connection}");
        $driver = (string) ($config['driver'] ?? '');

        return match ($driver) {
            'mysql', 'mariadb' => $this->mysql($config, $target),
            'sqlite' => $this->sqlite($connection, $config, $target),
            default => throw BackupException::unsupportedDatabase($driver !== '' ? $driver : 'onbekend'),
        };
    }

    /** De naam van de databaseverbinding die in de back-up gaat. */
    public static function connection(): string
    {
        return (string) (config('backup.connection') ?: config('database.default'));
    }

    /** Het soort database van die verbinding: mysql, mariadb, sqlite, of leeg als de verbinding niet bestaat. */
    public static function driver(): string
    {
        return (string) config('database.connections.'.self::connection().'.driver');
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function mysql(array $config, string $target): string
    {
        $database = (string) ($config['database'] ?? '');
        $options = $target.'.cnf';

        // Een leeg bestand met de juiste rechten, en dan pas de inhoud: het wachtwoord is geen moment voor anderen leesbaar.
        touch($options);
        chmod($options, 0600);
        file_put_contents($options, $this->clientOptions($config));

        try {
            $result = Process::timeout(3600)->run([
                (string) config('backup.mysqldump', 'mysqldump'),
                '--defaults-extra-file='.$options,
                // Eén momentopname van alle tabellen zonder ze op slot te zetten (InnoDB).
                '--single-transaction',
                '--quick',
                // Zonder dit vraagt MySQL 8 een recht dat de databasegebruiker van een site niet heeft.
                '--no-tablespaces',
                // Houdt de GTID-regels van MySQL uit de dump: met die regels weigert een server het terugzetten
                // (ERROR 3546, GTID_PURGED). Bij het ERP bleek dat pas bij echt terugzetten, niet in de tests.
                // "loose": MariaDB kent deze optie niet en slaat hem dan over in plaats van te stoppen.
                '--loose-set-gtid-purged=OFF',
                '--default-character-set=utf8mb4',
                '--result-file='.$target,
                $database,
            ]);
        } catch (Throwable $e) {
            throw BackupException::dumpFailed(Str::limit($e->getMessage(), 500));
        } finally {
            @unlink($options);
        }

        if ($result->failed()) {
            throw BackupException::dumpFailed(Str::limit(trim($result->errorOutput() ?: $result->output()), 500));
        }
        // mysqldump sluit af met een regel "-- Dump completed on …". Ontbreekt die, dan is het bestand afgekapt.
        if (! is_file($target) || ! str_contains($this->tail($target), 'Dump completed')) {
            throw BackupException::dumpIncomplete();
        }

        return 'database/'.$this->safeName($database).'.sql';
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sqlite(string $connection, array $config, string $target): string
    {
        $file = (string) ($config['database'] ?? '');
        if ($file === '' || $file === ':memory:' || ! is_file($file)) {
            throw BackupException::dumpFailed('het SQLite-bestand is niet te lezen.');
        }

        try {
            // VACUUM INTO weigert een bestaand doel.
            @unlink($target);
            DB::connection($connection)->unprepared("VACUUM INTO '".str_replace("'", "''", $target)."'");
        } catch (Throwable $e) {
            throw BackupException::dumpFailed(Str::limit($e->getMessage(), 500));
        }

        if (! is_file($target) || filesize($target) === 0) {
            throw BackupException::dumpIncomplete();
        }

        return 'database/'.$this->safeName(pathinfo($file, PATHINFO_FILENAME)).'.sqlite';
    }

    /**
     * De inloggegevens in de vorm van een instellingenbestand van MySQL.
     *
     * @param  array<string, mixed>  $config
     */
    private function clientOptions(array $config): string
    {
        $lines = ['[client]', 'user='.$this->quote((string) ($config['username'] ?? '')), 'password='.$this->quote((string) ($config['password'] ?? ''))];
        if (($config['unix_socket'] ?? '') !== '') {
            $lines[] = 'socket='.$this->quote((string) $config['unix_socket']);
        } else {
            $lines[] = 'host='.$this->quote((string) ($config['host'] ?? '127.0.0.1'));
            $lines[] = 'port='.(int) ($config['port'] ?? 3306);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Tussen aanhalingstekens, zodat een # of een spatie in een wachtwoord geen kwaad kan. Een backslash wordt
     * verdubbeld (MySQL leest die in zo'n bestand als begin van een stuurteken). Staat er een dubbel aanhalingsteken
     * in de waarde, dan komen er enkele omheen.
     */
    private function quote(string $value): string
    {
        $value = str_replace('\\', '\\\\', $value);

        return str_contains($value, '"') && ! str_contains($value, "'")
            ? "'".$value."'"
            : '"'.str_replace('"', '\\"', $value).'"';
    }

    private function tail(string $file): string
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return '';
        }
        fseek($handle, -min(300, (int) filesize($file)), SEEK_END);
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        return $tail;
    }

    private function safeName(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9_.-]+/', '-', $name) ?: 'database';
    }
}
