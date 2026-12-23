<?php

namespace App\Http\Controllers;

use App\Services\Accounting\Ledger;
use App\Services\Accounting\Period;
use App\Services\FinanceSummaryService;
use Illuminate\Http\Request;

/** Pagina Financieel: alleen voor het eigenaar-account (OwnerAuth) */
class AdminFinanceController extends Controller
{
    public function index(Request $request)
    {
        $currentYear = (int) now()->year;
        $year = (int) $request->input('jaar', $currentYear);
        if ($year < 2024 || $year > $currentYear) {
            $year = $currentYear;
        }

        $months = FinanceSummaryService::months($year);
        $previousMonths = FinanceSummaryService::months($year - 1);
        $yearTotal = FinanceSummaryService::total($months);

        // Tot en met welke maand er cijfers zijn: de lopende maand, of december bij een afgesloten jaar
        $lastMonth = $year === $currentYear ? (int) now()->month : 12;
        // De gekozen maand. Zonder keuze, of met een ongeldige of toekomstige maand, is dat de laatste
        $focusMonth = filter_var($request->input('maand'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $lastMonth]]) ?: $lastMonth;
        $focus = $months[$focusMonth];
        $focusLastYear = $previousMonths[$focusMonth];

        // De regels van de gekozen maand komen uit dezelfde bron als het maandtotaal, dus ze tellen daar altijd toe op
        $period = new Period($year, $focusMonth);
        $sales = Ledger::salesBetween($period->start(), $period->end())->with('invoice')->orderBy('paid_at')->orderBy('id')->get();
        $credits = Ledger::creditNotesBetween($period->start(), $period->end())->with('order')->orderBy('credit_date')->orderBy('id')->get();

        // Zelfde periode vorig jaar, zodat een lopend jaar eerlijk vergeleken wordt
        $previousYearToDate = FinanceSummaryService::total(array_slice($previousMonths, 0, $lastMonth));
        $yearToDate = FinanceSummaryService::total(array_slice($months, 0, $lastMonth));

        return view('admin.finance', [
            'year' => $year,
            'currentYear' => $currentYear,
            'months' => $months,
            'yearTotal' => $yearTotal,
            'lastMonth' => $lastMonth,
            'focusMonth' => $focusMonth,
            'previous' => $focusMonth > 1 ? [$year, $focusMonth - 1] : ($year > 2024 ? [$year - 1, 12] : null),
            'next' => $focusMonth < $lastMonth ? [$year, $focusMonth + 1] : ($year < $currentYear ? [$year + 1, 1] : null),
            'sales' => $sales,
            'credits' => $credits,
            'focus' => $focus,
            'focusLastYear' => $focusLastYear,
            'yearToDate' => $yearToDate,
            'previousYearToDate' => $previousYearToDate,
            'allTime' => FinanceSummaryService::allTime(),
            'maxGross' => max(1, max(array_column($months, 'gross'))),
        ]);
    }
}
