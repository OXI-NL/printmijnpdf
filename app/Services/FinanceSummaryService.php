<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Omzet per maand, met dezelfde toerekening als het maandoverzicht van de
 * facturen: een order telt in de maand van paid_at, een terugbetaling in de
 * maand van de creditnota. Bedragen in centen, incl. btw.
 */
class FinanceSummaryService
{
    public const PAID_STATUSES = ['paid', 'processing', 'shipped', 'delivered'];

    /**
     * @return array<int, array{month:int, orders:int, gross:int, credits:int, mollie:int, missing_fees:int, net:int}>
     */
    public static function months(int $year): array
    {
        $start = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $end = $start->endOfYear();

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = ['month' => $m, 'orders' => 0, 'gross' => 0, 'credits' => 0, 'mollie' => 0, 'missing_fees' => 0, 'net' => 0];
        }

        Order::whereIn('status', self::PAID_STATUSES)
            ->whereBetween('paid_at', [$start, $end])
            ->get(['paid_at', 'price_total', 'mollie_fee'])
            ->each(function (Order $order) use (&$months) {
                $m = (int) $order->paid_at->month;
                $months[$m]['orders']++;
                $months[$m]['gross'] += (int) $order->price_total;
                $months[$m]['mollie'] += (int) $order->mollie_fee;
                $months[$m]['missing_fees'] += $order->mollie_fee === null ? 1 : 0;
            });

        CreditNote::whereBetween('credit_date', [$start->toDateString(), $end->toDateString()])
            ->get(['credit_date', 'amount_incl_btw', 'mollie_fee'])
            ->each(function (CreditNote $creditNote) use (&$months) {
                $m = (int) $creditNote->credit_date->month;
                $months[$m]['credits'] += (int) $creditNote->amount_incl_btw;
                $months[$m]['mollie'] += (int) $creditNote->mollie_fee;
                $months[$m]['missing_fees'] += $creditNote->mollie_fee === null ? 1 : 0;
            });

        foreach ($months as &$month) {
            $month['net'] = $month['gross'] - $month['credits'] - $month['mollie'];
        }

        return $months;
    }

    /** Optelsom van een reeks maanden */
    public static function total(array $months): array
    {
        $total = ['orders' => 0, 'gross' => 0, 'credits' => 0, 'mollie' => 0, 'missing_fees' => 0, 'net' => 0];
        foreach ($months as $month) {
            foreach ($total as $key => $_) {
                $total[$key] += $month[$key];
            }
        }

        return $total;
    }

    /** Omzet sinds de start: betaalde orders min alle creditnota's (het oude "Omzet totaal") */
    public static function allTime(): int
    {
        return (int) Order::whereIn('status', self::PAID_STATUSES)->sum('price_total')
            - (int) CreditNote::sum('amount_incl_btw');
    }

    public static function euro(int $cents, int $decimals = 2): string
    {
        $sign = $cents < 0 ? '− ' : '';

        return $sign.'€ '.number_format(abs($cents) / 100, $decimals, ',', '.');
    }
}
