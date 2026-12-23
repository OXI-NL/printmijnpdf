<?php

namespace App\Console\Commands;

use App\Models\FinancialReport;
use App\Services\Accounting\Period;
use App\Services\Accounting\ReportException;
use App\Services\Accounting\ReportManager;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Maakt het concept van de vorige maand klaar. Maakt nooit iets definitief en verstuurt niets. */
class MonthlyFinanceDraft extends Command
{
    protected $signature = 'finance:monthly-draft {--period= : Maand als 2026-10; standaard de vorige maand}';

    protected $description = 'Maak de conceptrapportage van de vorige maand';

    public function handle(): int
    {
        try {
            $period = $this->option('period') ? Period::parse($this->option('period')) : Period::previous();
            if (FinancialReport::where('year', $period->year)->where('month', $period->month)->exists()) {
                $this->info("Voor {$period->label()} is al een rapportage. Er is niets veranderd.");

                return self::SUCCESS;
            }
            $report = ReportManager::refresh($period, null, verify: false);
        } catch (InvalidArgumentException|ReportException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Concept {$report->booking_reference} gemaakt. Uitkomst van de controles: {$report->check_result}.");

        return self::SUCCESS;
    }
}
