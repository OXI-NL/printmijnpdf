<?php

namespace App\Http\Controllers;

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

        // Uitgelichte maand: de lopende maand, of december bij een afgesloten jaar
        $focusMonth = $year === $currentYear ? (int) now()->month : 12;
        $focus = $months[$focusMonth];
        $focusLastYear = $previousMonths[$focusMonth];

        // Zelfde periode vorig jaar, zodat een lopend jaar eerlijk vergeleken wordt
        $previousYearToDate = FinanceSummaryService::total(array_slice($previousMonths, 0, $focusMonth));
        $yearToDate = FinanceSummaryService::total(array_slice($months, 0, $focusMonth));

        return view('admin.finance', [
            'year' => $year,
            'currentYear' => $currentYear,
            'months' => $months,
            'yearTotal' => $yearTotal,
            'focusMonth' => $focusMonth,
            'focus' => $focus,
            'focusLastYear' => $focusLastYear,
            'yearToDate' => $yearToDate,
            'previousYearToDate' => $previousYearToDate,
            'allTime' => FinanceSummaryService::allTime(),
            'maxGross' => max(1, max(array_column($months, 'gross'))),
        ]);
    }
}
