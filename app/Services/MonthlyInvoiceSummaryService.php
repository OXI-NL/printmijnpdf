<?php

namespace App\Services;

use App\Models\FinancialReport;
use App\Services\Accounting\Period;
use App\Services\Accounting\ReportManager;
use App\Services\Accounting\ReportPdf;

/**
 * Het maandoverzicht van de knop op Financieel: dezelfde PDF als bij Maandrapportage, zonder iets vast te leggen.
 * Is de maand definitief, dan is dit het bewaarde bestand.
 */
class MonthlyInvoiceSummaryService
{
    public static function generate(int $year, int $month): string
    {
        $final = FinancialReport::where('year', $year)->where('month', $month)->where('version', 1)->whereNotNull('finalized_at')->first();
        if ($final) {
            return ReportManager::pdf($final, session('admin_username'));
        }
        $preview = ReportManager::preview(new Period($year, $month));

        return ReportPdf::render($preview['data'], $preview['settings'], $preview['checks']);
    }

    public static function filename(int $year, int $month): string
    {
        return FinancialReport::filenameFor('pdf', new Period($year, $month));
    }
}
