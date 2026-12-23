<?php

namespace App\Console\Commands;

use App\Models\FinancialReport;
use App\Services\Accounting\Period;
use App\Services\Accounting\ReportManager;
use Illuminate\Console\Command;

/** Vergelijkt elke definitieve maand met de bestellingen en creditnota's van nu. Past geen cijfers aan. */
class DetectFinanceCorrections extends Command
{
    protected $signature = 'finance:detect-corrections';

    protected $description = 'Markeer definitieve maandrapportages waarvoor een correctie nodig is';

    public function handle(): int
    {
        $needed = [];
        $periods = FinancialReport::whereNotNull('finalized_at')->select('year', 'month')->distinct()->get();
        foreach ($periods as $row) {
            $period = new Period($row->year, $row->month);
            if (ReportManager::markCorrectionState($period)) {
                $needed[] = $period->label();
            }
        }
        $this->info($needed === [] ? 'Geen correcties nodig.' : 'Correctie nodig voor: '.implode(', ', $needed).'.');

        return self::SUCCESS;
    }
}
