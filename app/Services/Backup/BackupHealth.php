<?php

namespace App\Services\Backup;

use App\Models\BackupRun;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Is er een recente back-up? Voor de melding boven de bestellingen en voor Admin → Back-up.
 */
class BackupHealth
{
    /** Na zoveel uur zonder gelukte back-up is er een nacht gemist (24 uur plus speling voor de duur van de back-up). */
    public const STALE_AFTER_HOURS = 26;

    /**
     * De melding voor de admin, of null als er niets te melden is.
     *
     * @return array{level: string, text: string}|null  level: "error" (er is geen recente back-up) of "off" (hij staat uit)
     */
    public static function notice(): ?array
    {
        try {
            if (! Schema::hasTable('backup_runs')) {
                return null;
            }
            if (! BackupSettings::isConfigured()) {
                return ['level' => 'off', 'text' => 'De back-up naar Dropbox staat uit.'];
            }

            $nights = self::nightsWithoutBackup();
            if ($nights === 0) {
                return null;
            }

            $last = BackupRun::lastSucceeded();
            if ($last === null) {
                return ['level' => 'error', 'text' => 'Er is nog geen back-up naar Dropbox gelukt.'];
            }

            return ['level' => 'error', 'text' => ($nights === 1 ? '1 nacht' : "{$nights} nachten").' zonder back-up. De laatste gelukte is van '
                .$last->finished_at->format('d-m-Y H:i').'.'];
        } catch (Throwable $e) {
            // De melding mag de bestellingen nooit onbereikbaar maken.
            report($e);

            return null;
        }
    }

    /**
     * Hoeveel nachten er geen gelukte back-up is. 0 = in orde, of de back-up staat op deze omgeving niet aan.
     */
    public static function nightsWithoutBackup(): int
    {
        if (! BackupSettings::isConfigured()) {
            return 0;
        }

        $last = BackupRun::lastSucceeded()?->finished_at;
        if ($last === null) {
            return 1;
        }

        $hours = (int) $last->diffInHours(now(), true);

        return $hours < self::STALE_AFTER_HOURS ? 0 : max(1, intdiv($hours, 24));
    }
}
