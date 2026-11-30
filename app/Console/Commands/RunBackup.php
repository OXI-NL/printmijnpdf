<?php

namespace App\Console\Commands;

use App\Models\BackupRun;
use App\Services\Backup\BackupException;
use App\Services\Backup\BackupRunner;
use App\Services\Backup\BackupSettings;
use Illuminate\Console\Command;

/**
 * De back-up van de site naar Dropbox. De planner draait dit elke nacht (config backup.time) en kijkt elke minuut of
 * er met de knop op Admin → Back-up een is aangevraagd (--pending). Staat de back-up niet ingesteld, dan doet de
 * nachtelijke ronde niets: op een omgeving zonder Dropbox hoort er niet elke nacht een foutmelding te komen.
 */
class RunBackup extends Command
{
    protected $signature = 'backup:run {--pending : Alleen een back-up maken als die in de admin is aangevraagd}';

    protected $description = 'Maakt een back-up van de database, de bestanden en .env en zet hem in Dropbox';

    public function handle(BackupRunner $backup): int
    {
        $backup->failInterrupted();

        $run = null;
        if ($this->option('pending')) {
            $run = BackupRun::where('status', BackupRun::REQUESTED)->orderBy('id')->first();
            if ($run === null) {
                return self::SUCCESS;
            }
        } elseif (! BackupSettings::isConfigured()) {
            $this->info('De back-up is niet ingesteld ('.implode(', ', BackupSettings::missing()).'). Er is niets gedaan.');

            return self::SUCCESS;
        }

        try {
            $run = $backup->run($run);
        } catch (BackupException $e) {
            // Er loopt al een back-up: een aangevraagde blijft staan en komt de volgende minuut opnieuw aan de beurt.
            $this->info($e->getMessage());

            return self::SUCCESS;
        }

        if ($run->status !== BackupRun::SUCCEEDED) {
            $this->error('Back-up mislukt: '.$run->message);

            return self::FAILURE;
        }

        $this->info("Back-up gelukt: {$run->remote_path} ({$run->sizeLabel()}, {$run->file_count} bestanden)."
            .($run->pruned > 0 ? " {$run->pruned} oude opgeruimd." : '')
            .($run->message ? ' '.$run->message : ''));

        return self::SUCCESS;
    }
}
