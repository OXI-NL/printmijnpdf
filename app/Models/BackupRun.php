<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eén back-up naar Dropbox: de nachtelijke, of een die met de knop op Admin → Back-up is aangevraagd.
 */
class BackupRun extends Model
{
    /** Aangevraagd met de knop; de planner pakt hem binnen een minuut op. */
    public const REQUESTED = 'requested';

    public const RUNNING = 'running';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    protected $fillable = [
        'status', 'requested_by', 'started_at', 'finished_at', 'size_bytes', 'file_count', 'remote_path', 'pruned', 'message',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'size_bytes' => 'integer',
        'file_count' => 'integer',
        'pruned' => 'integer',
    ];

    public static function lastSucceeded(): ?self
    {
        return self::where('status', self::SUCCEEDED)->orderByDesc('finished_at')->orderByDesc('id')->first();
    }

    /** Is er een back-up aangevraagd of bezig? */
    public static function hasActive(): bool
    {
        return self::whereIn('status', [self::REQUESTED, self::RUNNING])->exists();
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::REQUESTED => 'Aangevraagd',
            self::RUNNING => 'Bezig',
            self::SUCCEEDED => 'Gelukt',
            self::FAILED => 'Mislukt',
            default => (string) $this->status,
        };
    }

    /** De omvang van de ZIP, leesbaar: "84,3 MB". */
    public function sizeLabel(): string
    {
        return self::formatBytes((int) $this->size_bytes);
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024 * 1024) {
            return number_format(max(1, (int) ceil($bytes / 1024)), 0, ',', '.').' kB';
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', '.').' MB';
        }

        return number_format($bytes / (1024 * 1024 * 1024), 2, ',', '.').' GB';
    }
}
