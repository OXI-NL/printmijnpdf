<?php

namespace App\Services\Backup;

use App\Mail\BackupFailed;
use App\Models\BackupRun;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Maakt één back-up van de site en zet hem in Dropbox: de database wegschrijven, samen met de bestanden en .env
 * inpakken in een ZIP met wachtwoord, versturen, en daarna de oudste back-ups opruimen. De uitkomst staat in
 * backup_runs. Mislukt het, dan krijgt de beheerder een mail en meldt de admin dat er geen back-up is.
 *
 * Er loopt er nooit meer dan één tegelijk. Dat bewaakt een slot op een bestand in de tijdelijke map, niet een regel in
 * de database of de cache: zo'n slot valt vanzelf weg als het proces wordt afgebroken, en het komt niet in de dump
 * terecht (een teruggezette database zou anders denken dat er nog een back-up loopt). Wat er op de server is
 * klaargezet (dump, ZIP), is na afloop altijd weer weg.
 */
class BackupRunner
{
    /** Zo lang houdt de planner rekening met één back-up voordat hij een volgende ronde mag starten. */
    public const MAX_MINUTES = 180;

    /** @var resource|null het open bestand waar het slot op ligt, zolang deze back-up loopt */
    private $lock = null;

    public function __construct(
        private DatabaseDumper $dumper,
        private BackupFiles $files,
        private BackupArchive $archive,
        private DropboxClient $dropbox,
    ) {}

    /**
     * @param  BackupRun|null  $run  een aangevraagde back-up; leeg = de nachtelijke
     *
     * @throws BackupException als er al een back-up loopt (er is dan niets gedaan)
     */
    public function run(?BackupRun $run = null): BackupRun
    {
        try {
            $locked = $this->acquireLock();
        } catch (BackupException $e) {
            // De tijdelijke map is niet te gebruiken: dat is een mislukte back-up, met een mail, geen stille nacht.
            return $this->fail(($run ?? new BackupRun)->fill(['started_at' => now()]), $e);
        }
        if (! $locked) {
            throw BackupException::alreadyRunning();
        }

        // Het slot is van ons: wat nog op Bezig staat, is een eerdere poging die is afgebroken.
        $this->markRunningAsInterrupted($run);

        $run ??= new BackupRun;
        $run->fill(['status' => BackupRun::RUNNING, 'started_at' => now(), 'finished_at' => null, 'message' => null])->save();

        $prefix = BackupSettings::prefix();
        $temp = BackupSettings::temp();
        $base = $temp.'/'.$prefix.now()->format('Y-m-d_Hi');
        $dumpFile = $base.'.dump';
        $zipFile = $base.'.zip';

        try {
            $missing = BackupSettings::missing();
            if ($missing !== []) {
                throw BackupException::notConfigured($missing);
            }

            $this->clearLeftovers($temp);

            $dumpName = $this->dumper->dump($dumpFile);
            $counts = $this->archive->create($zipFile, [$dumpName => $dumpFile] + $this->files->all(), (string) config('backup.password'));
            // De dump zit nu in de ZIP: de schijfruimte komt vrij voordat het versturen begint.
            @unlink($dumpFile);

            $size = (int) filesize($zipFile);
            $folder = BackupSettings::folder();
            $remote = $folder.'/'.basename($zipFile);
            $this->dropbox->upload($zipFile, $remote);

            $notes = [];
            if ($counts['skipped'] > 0) {
                $notes[] = $counts['skipped'] === 1 ? '1 bestand was niet leesbaar en is overgeslagen.' : "{$counts['skipped']} bestanden waren niet leesbaar en zijn overgeslagen.";
            }
            // De back-up staat er. Lukt het opruimen niet, dan is dat een aantekening, geen mislukte back-up.
            $pruned = 0;
            try {
                $pruned = $this->prune($folder, $prefix, BackupSettings::keep());
            } catch (Throwable $e) {
                report($e);
                $notes[] = 'Oude back-ups opruimen lukte niet: '.Str::limit($e->getMessage(), 300);
            }

            $run->update([
                'status' => BackupRun::SUCCEEDED, 'finished_at' => now(), 'size_bytes' => $size, 'file_count' => $counts['files'],
                'remote_path' => $remote, 'pruned' => $pruned, 'message' => $notes !== [] ? implode(' ', $notes) : null,
            ]);
        } catch (Throwable $e) {
            $this->fail($run, $e);
        } finally {
            foreach ([$dumpFile, $dumpFile.'.cnf', $zipFile] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            $this->releaseLock();
        }

        return $run;
    }

    /**
     * Ruimt oude back-ups in Dropbox op: de nieuwste blijven staan, de rest gaat weg. Alleen bestanden van deze site
     * (zelfde begin van de naam, eindigend op .zip); al het andere in de map blijft ongemoeid.
     *
     * @return int hoeveel bestanden zijn weggehaald
     */
    public function prune(string $folder, string $prefix, int $keep): int
    {
        $own = array_values(array_filter(
            $this->dropbox->listFiles($folder),
            fn (array $file) => str_starts_with($file['name'], $prefix) && str_ends_with(strtolower($file['name']), '.zip'),
        ));
        // De datum en tijd staan in de naam (jjjj-mm-dd_uumm): aflopend op naam is nieuwste eerst.
        usort($own, fn (array $a, array $b) => strcmp($b['name'], $a['name']));

        $removed = 0;
        foreach (array_slice($own, max(1, $keep)) as $file) {
            $this->dropbox->delete($file['path']);
            $removed++;
        }

        return $removed;
    }

    /**
     * Een back-up die is afgebroken (een deploy, de server herstartte, het proces werd gestopt) staat anders voor
     * altijd op Bezig. Loopt er echt nog een, dan ligt het slot vast en gebeurt er niets.
     *
     * @return int hoeveel regels op Mislukt zijn gezet
     */
    public function failInterrupted(): int
    {
        if (! BackupRun::where('status', BackupRun::RUNNING)->exists()) {
            return 0;
        }

        try {
            if (! $this->acquireLock()) {
                return 0;
            }

            return $this->markRunningAsInterrupted();
        } catch (BackupException) {
            // De tijdelijke map is niet te gebruiken; de eerstvolgende back-up meldt dat zelf.
            return 0;
        } finally {
            $this->releaseLock();
        }
    }

    /** Legt vast waarom de back-up mislukte en mailt de beheerder. */
    private function fail(BackupRun $run, Throwable $e): BackupRun
    {
        report($e);
        $run->fill(['status' => BackupRun::FAILED, 'finished_at' => now(), 'message' => Str::limit($e->getMessage(), 1000)])->save();
        $this->notifyAdmin($run);

        return $run;
    }

    private function markRunningAsInterrupted(?BackupRun $except = null): int
    {
        return BackupRun::where('status', BackupRun::RUNNING)
            ->when($except?->exists, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->update(['status' => BackupRun::FAILED, 'finished_at' => now(), 'message' => BackupException::interrupted()->getMessage()]);
    }

    /**
     * @return bool false als een andere back-up het slot vasthoudt
     *
     * @throws BackupException als de tijdelijke map niet te gebruiken is
     */
    private function acquireLock(): bool
    {
        $directory = BackupSettings::temp();
        try {
            File::ensureDirectoryExists($directory, 0700);
            $handle = @fopen($directory.'/backup.lock', 'c');
        } catch (Throwable) {
            $handle = false;
        }
        if ($handle === false) {
            throw BackupException::tempNotWritable($directory);
        }
        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }
        $this->lock = $handle;

        return true;
    }

    private function releaseLock(): void
    {
        if (is_resource($this->lock)) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
        }
        $this->lock = null;
    }

    /**
     * Wat een eerdere, afgebroken poging liet staan: een dump of een halve ZIP hoort niet op de server te blijven.
     * De map is alleen van de back-up; het slotbestand blijft staan.
     */
    private function clearLeftovers(string $directory): void
    {
        foreach (File::files($directory) as $file) {
            if (preg_match('/\.(dump|cnf|zip)$/', $file->getFilename()) === 1) {
                @unlink($file->getPathname());
            }
        }
    }

    private function notifyAdmin(BackupRun $run): void
    {
        try {
            $to = trim((string) config('mail.admin_email'));
            if ($to !== '') {
                Mail::to($to)->send(new BackupFailed($run));
            }
        } catch (Throwable $e) {
            // De melding in de admin blijft; een mail die niet lukt mag dat niet verstoren.
            report($e);
        }
    }
}
