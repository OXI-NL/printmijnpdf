<?php

namespace Tests\Feature;

use App\Services\Backup\BackupException;
use App\Services\Backup\DatabaseDumper;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/** De database wegschrijven met mysqldump: de juiste opties, en het wachtwoord nooit op de opdrachtregel */
class BackupDatabaseDumperTest extends TestCase
{
    private string $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->target = sys_get_temp_dir().'/pmp-dump-test-'.uniqid().'.dump';
        config([
            'database.connections.backup_mysql' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306,
                'database' => 'printmijnpdf', 'username' => 'pmp', 'password' => 'ge#heim "met" spatie',
            ],
            'backup.connection' => 'backup_mysql',
            'backup.mysqldump' => 'mysqldump',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->target);
        @unlink($this->target.'.cnf');
        parent::tearDown();
    }

    /** De waarde van een optie als --result-file=… uit de opdracht. */
    private function option(array $command, string $name): ?string
    {
        foreach ($command as $part) {
            if (str_starts_with($part, $name.'=')) {
                return substr($part, strlen($name) + 1);
            }
        }

        return null;
    }

    public function test_mysqldump_krijgt_de_juiste_opties_en_het_wachtwoord_staat_alleen_in_een_afgeschermd_bestand(): void
    {
        $seen = [];
        Process::fake(function (PendingProcess $process) use (&$seen) {
            $options = $this->option($process->command, '--defaults-extra-file');
            $seen = [
                'command' => $process->command,
                'options' => file_get_contents($options),
                'mode' => fileperms($options) & 0777,
            ];
            file_put_contents($this->option($process->command, '--result-file'), "CREATE TABLE orders (id int);\n-- Dump completed on 2026-12-01  4:30:02\n");

            return Process::result();
        });

        $name = (new DatabaseDumper)->dump($this->target);

        $this->assertSame('database/printmijnpdf.sql', $name);
        $this->assertSame('mysqldump', $seen['command'][0]);
        foreach (['--single-transaction', '--quick', '--no-tablespaces', '--loose-set-gtid-purged=OFF', '--default-character-set=utf8mb4'] as $flag) {
            $this->assertContains($flag, $seen['command']);
        }
        $this->assertSame('printmijnpdf', end($seen['command']));
        $this->assertSame($this->target, $this->option($seen['command'], '--result-file'));

        // Het wachtwoord staat niet op de opdrachtregel, wel in een bestand dat alleen de eigenaar leest
        $this->assertStringNotContainsString('ge#heim', implode(' ', $seen['command']));
        $this->assertSame(0600, $seen['mode']);
        $this->assertStringContainsString("[client]\nuser=\"pmp\"\n", $seen['options']);
        $this->assertStringContainsString("password='ge#heim \"met\" spatie'\n", $seen['options']);
        $this->assertStringContainsString("host=\"127.0.0.1\"\nport=3306\n", $seen['options']);

        // En dat bestand is daarna weer weg
        $this->assertFileDoesNotExist($this->target.'.cnf');
    }

    public function test_afgekapte_dump_wordt_niet_geaccepteerd(): void
    {
        Process::fake(function (PendingProcess $process) {
            file_put_contents($this->option($process->command, '--result-file'), "CREATE TABLE orders (id int);\n");

            return Process::result();
        });

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('het einde van de dump ontbreekt');

        (new DatabaseDumper)->dump($this->target);
    }

    public function test_fout_van_mysqldump_komt_in_de_melding_en_het_wachtwoordbestand_is_weg(): void
    {
        Process::fake(fn () => Process::result(errorOutput: "mysqldump: Got error: 1045: Access denied for user 'pmp'@'localhost'", exitCode: 2));

        try {
            (new DatabaseDumper)->dump($this->target);
            $this->fail('Er had een fout moeten komen.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('Access denied', $e->getMessage());
            $this->assertStringNotContainsString('ge#heim', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->target.'.cnf');
    }

    public function test_onbekend_soort_database_geeft_een_duidelijke_fout(): void
    {
        config(['database.connections.backup_mysql.driver' => 'pgsql']);

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('pgsql');

        (new DatabaseDumper)->dump($this->target);
    }
}
