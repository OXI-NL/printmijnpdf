<?php

namespace App\Models;

use App\Services\Accounting\Period;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Eén versie van een maandrapportage. Zolang hij concept of gecontroleerd is, wordt hij ververst. Is hij definitief, dan
 * liggen de cijfers, instellingen en bestanden vast; dit model weigert elke wijziging daarvan.
 */
class FinancialReport extends Model
{
    public const CONCEPT = 'concept';
    public const CHECKED = 'gecontroleerd';
    public const FINAL = 'definitief';
    public const EXPORTED = 'geexporteerd';
    public const PROCESSED = 'verwerkt';

    public const NEEDED = 'nodig';
    public const CORRECTED = 'gecorrigeerd';

    private const FROZEN = [
        'year', 'month', 'version', 'kind', 'report_number', 'booking_reference', 'booking_date', 'settings', 'data',
        'checks', 'data_hash', 'check_result', 'generated_at', 'generated_by', 'finalized_at', 'finalized_by', 'pdf_path', 'pdf_hash',
    ];

    /** Mogen één keer gevuld worden en daarna niet meer veranderen. */
    private const WRITE_ONCE = ['xml_path', 'xml_hash', 'xml_settings', 'exported_at', 'exported_by', 'processed_at', 'processed_by'];

    protected $guarded = ['id'];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'version' => 'integer',
        'booking_date' => 'date',
        'settings' => 'array',
        'data' => 'array',
        'checks' => 'array',
        'xml_settings' => 'array',
        'generated_at' => 'datetime',
        'finalized_at' => 'datetime',
        'exported_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $report) {
            if ($report->getOriginal('finalized_at') === null) {
                return;
            }
            $changed = array_intersect(array_keys($report->getDirty()), self::FROZEN);
            foreach (self::WRITE_ONCE as $field) {
                // Alleen het vinkje 'verwerkt' mag weer leeg, en alleen zolang er geen XML is (ReportManager::undoProcessed).
                $undo = in_array($field, ['processed_at', 'processed_by'], true) && $report->$field === null && $report->xml_path === null;
                if ($report->isDirty($field) && $report->getRawOriginal($field) !== null && ! $undo) {
                    $changed[] = $field;
                }
            }
            if ($changed !== []) {
                throw new LogicException('Een definitieve rapportage kan niet worden gewijzigd ('.implode(', ', $changed).').');
            }
        });

        static::deleting(function (self $report) {
            if ($report->finalized_at !== null) {
                throw new LogicException('Een definitieve rapportage kan niet worden verwijderd.');
            }
        });
    }

    public function events()
    {
        return $this->hasMany(FinancialReportEvent::class)->latest('id');
    }

    public function isFinal(): bool
    {
        return $this->finalized_at !== null;
    }

    public function isCorrection(): bool
    {
        return $this->kind === 'correctie';
    }

    public function period(): Period
    {
        return new Period($this->year, $this->month);
    }

    /** Staat deze bestelling (of een creditnota ervan) in een definitieve rapportage? */
    public static function finalWith(string $orderNumber): bool
    {
        return static::whereNotNull('finalized_at')->where('data', 'like', '%"number":'.json_encode($orderNumber).'%')->exists();
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->correction_state ?? $this->status) {
            self::NEEDED => 'Correctie noodzakelijk',
            self::CORRECTED => 'Gecorrigeerd',
            self::CONCEPT => 'Concept',
            self::CHECKED => 'Gecontroleerd',
            self::FINAL => 'Definitief',
            self::EXPORTED => 'Geëxporteerd',
            self::PROCESSED => 'Verwerkt in Exact',
            default => $this->status,
        };
    }

    /** PMP_Maandoverzicht_2026-10.pdf; een correctie krijgt er _correctie1 achter */
    public function filename(string $type): string
    {
        return self::filenameFor($type, $this->period(), $this->isCorrection() ? $this->version - 1 : 0);
    }

    public static function filenameFor(string $type, Period $period, int $correction = 0): string
    {
        [$name, $extension] = match ($type) {
            'pdf' => ['Maandoverzicht', 'pdf'],
            'xml' => ['Exact', 'xml'],
            'zip' => ['Administratie', 'zip'],
        };

        return config('accounting.reference_prefix')."_{$name}_{$period->key()}".($correction > 0 ? "_correctie{$correction}" : '').".{$extension}";
    }
}
