<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancialReportEvent extends Model
{
    protected $fillable = ['financial_report_id', 'event', 'user', 'details'];

    public static function log(string $event, ?string $user, ?FinancialReport $report = null, ?string $details = null): void
    {
        static::create([
            'financial_report_id' => $report?->id,
            'event' => $event,
            'user' => $user,
            'details' => $details === null ? null : mb_substr($details, 0, 1000),
        ]);
    }
}
