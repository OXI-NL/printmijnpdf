<?php

namespace App\Services\Accounting;

use App\Models\CreditNote;
use App\Models\Order;
use App\Models\SeparateBooking;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * De centrale bron van alle financiële cijfers: welke bestellingen en creditnota's tellen, in welke maand en voor welk
 * bedrag. De pagina Financieel, de PDF, de XML en de controles rekenen allemaal hiermee.
 *
 * Een bestelling telt in de maand waarin ze betaald is, een terugbetaling in de maand van de creditnota. Bedragen worden
 * nooit opnieuw uit een maandtotaal berekend: het totaal is de som van de regels. Alles in centen.
 */
class Ledger
{
    public const PAID_STATUSES = ['paid', 'processing', 'shipped', 'delivered'];

    /**
     * Bestellingen met een geslaagde betaling. Een geannuleerde bestelling hoort erbij als er echt geld is
     * binnengekomen; zonder betaling of terugbetaling niet. Testbetalingen nooit.
     */
    public static function sales(): Builder
    {
        return self::withoutTests(Order::query())
            ->whereNotNull('paid_at')
            ->where(fn ($q) => $q
                ->whereIn('status', self::PAID_STATUSES)
                ->orWhere(fn ($q) => $q
                    ->whereIn('status', ['cancelled', 'refunded'])
                    ->where(fn ($q) => $q->whereNotNull('mollie_payment_id')->orWhereHas('creditNotes'))));
    }

    public static function creditNotes(): Builder
    {
        return CreditNote::query()->whereHas('order', fn ($q) => self::withoutTests($q));
    }

    public static function salesBetween(CarbonInterface $start, CarbonInterface $end): Builder
    {
        return self::sales()->whereBetween('paid_at', [$start, $end]);
    }

    public static function creditNotesBetween(CarbonInterface $start, CarbonInterface $end): Builder
    {
        return self::creditNotes()
            ->whereDate('credit_date', '>=', $start->toDateString())
            ->whereDate('credit_date', '<=', $end->toDateString());
    }

    private static function withoutTests($query)
    {
        return $query->where(fn ($q) => $q->whereNull('payment_mode')->orWhere('payment_mode', '!=', 'test'));
    }

    /**
     * Alle regels van een maand.
     *
     * @return array{sales: array, credits: array, excluded_tests: int}
     */
    public static function lines(Period $period): array
    {
        $separate = SeparateBooking::pluck('exact_reference', 'order_number');

        $sales = self::salesBetween($period->start(), $period->end())
            ->with(['invoice', 'creditNotes'])
            ->orderBy('paid_at')->orderBy('id')
            ->lazy(200) // per 200: een drukke maand past anders niet in het geheugen
            ->map(fn (Order $order) => self::saleLine($order, $separate[$order->order_number] ?? null))
            ->all();

        $credits = self::creditNotesBetween($period->start(), $period->end())
            ->with(['order.invoice', 'order.creditNotes'])
            ->orderBy('credit_date')->orderBy('id')
            ->lazy(200)
            ->map(fn (CreditNote $note) => self::creditLine($note, $period, $separate[$note->order->order_number] ?? null))
            ->all();

        return [
            'sales' => $sales,
            'credits' => $credits,
            'excluded_tests' => Order::where('payment_mode', 'test')->whereBetween('paid_at', [$period->start(), $period->end()])->count(),
        ];
    }

    private static function saleLine(Order $order, ?string $separate): array
    {
        $invoice = $order->invoice;
        // Is er een factuur, dan zijn de bedragen daarop leidend. Anders dezelfde berekening als een factuur zou geven,
        // met het tarief waarmee de site rekent (bewust niet dat uit de boekhoudinstellingen).
        $rate = Money::toDecimal(Money::fromDecimal((string) ($invoice->btw_percentage ?? config('invoice.btw_percentage', 21))));
        [$excl, $vat] = $invoice
            ? [(int) $invoice->amount_excl_btw, (int) $invoice->amount_btw]
            : Money::splitInclusive((int) $order->price_total, $rate);
        $refunded = (int) $order->creditNotes->sum('amount_incl_btw');

        return [
            'key' => 'order:'.$order->order_number,
            'number' => $order->order_number,
            'invoice_number' => $invoice?->invoice_number,
            'invoice_date' => $invoice?->invoice_date?->toDateString(),
            'ordered_on' => $order->created_at?->toDateString(),
            'paid_on' => $order->paid_at->toDateString(),
            'shipped_on' => $order->shipped_at?->toDateString(),
            'customer' => $order->customer_name,
            'excl' => $excl,
            'vat' => $vat,
            'incl' => $invoice ? (int) $invoice->amount_incl_btw : (int) $order->price_total,
            'rate' => $rate,
            'charged' => (int) $order->price_total,
            'fee' => $order->mollie_fee,
            'payment_id' => $order->mollie_payment_id,
            'status' => $order->status,
            'status_label' => match ($order->status) {
                'paid' => 'Betaald',
                'processing' => 'Productie',
                'shipped' => 'Verzonden',
                'delivered' => 'Afgeleverd',
                'cancelled' => 'Geannuleerd',
                'refunded' => 'Terugbetaald',
                default => $order->status,
            },
            'payment_label' => match (true) {
                $refunded <= 0 => 'Betaald',
                $refunded >= (int) $order->price_total => 'Terugbetaald',
                default => 'Deels terugbetaald',
            },
            'refunded' => $refunded,
            'separate' => $separate,
        ];
    }

    private static function creditLine(CreditNote $note, Period $period, ?string $separate): array
    {
        $order = $note->order;

        return [
            'key' => 'credit:'.$note->credit_number,
            'number' => $order->order_number,
            'credit_number' => $note->credit_number,
            'invoice_number' => $order->invoice?->invoice_number,
            'customer' => $order->customer_name,
            'credited_on' => $note->credit_date->toDateString(),
            'paid_on' => $order->paid_at?->toDateString(),
            'earlier_period' => $order->paid_at !== null && $order->paid_at->lt($period->start()),
            'excl' => (int) $note->amount_excl_btw,
            'vat' => (int) $note->amount_btw,
            'incl' => (int) $note->amount_incl_btw,
            'rate' => Money::toDecimal(Money::fromDecimal((string) $note->btw_percentage)),
            'fee' => $note->mollie_fee,
            'refund_id' => $note->mollie_refund_id,
            'payment_id' => $order->mollie_payment_id,
            'full' => (int) $note->amount_incl_btw >= (int) $order->price_total,
            'order_total' => (int) $order->price_total,
            'refunded_total' => (int) $order->creditNotes->sum('amount_incl_btw'),
            'separate' => $separate,
        ];
    }

    /** Totalen van een set regels. Los in Exact geboekte bestellingen tellen niet in de omzet, wel in de ontvangsten. */
    public static function summarize(array $sales, array $credits): array
    {
        $empty = ['excl' => 0, 'vat' => 0, 'incl' => 0];
        $totals = [
            'orders' => 0, 'invoiced' => 0, 'credit_notes' => 0, 'full_refunds' => 0, 'partial_refunds' => 0,
            'sales' => $empty, 'credits' => $empty, 'net' => $empty,
            'separate' => ['orders' => 0, 'credit_notes' => 0] + $empty,
            'received' => 0, 'refunded' => 0,
            'fees_payments' => 0, 'fees_refunds' => 0, 'fees' => 0, 'fees_missing' => 0, 'fees_known' => 0,
        ];
        $rates = [];

        foreach ([['sales', $sales, 1], ['credits', $credits, -1]] as [$type, $lines, $sign]) {
            foreach ($lines as $line) {
                $isSale = $type === 'sales';
                $totals[$isSale ? 'received' : 'refunded'] += $line['incl'];
                if ($line['fee'] === null) {
                    $totals['fees_missing']++;
                } else {
                    $totals['fees_known']++;
                    $totals[$isSale ? 'fees_payments' : 'fees_refunds'] += $line['fee'];
                    $totals['fees'] += $line['fee'];
                }

                if ($line['separate'] !== null) {
                    $totals['separate'][$isSale ? 'orders' : 'credit_notes']++;
                    foreach ($empty as $field => $_) {
                        $totals['separate'][$field] += $sign * $line[$field];
                    }

                    continue;
                }

                if ($isSale) {
                    $totals['orders']++;
                    $totals['invoiced'] += $line['invoice_number'] !== null ? 1 : 0;
                } else {
                    $totals['credit_notes']++;
                    $totals[$line['full'] ? 'full_refunds' : 'partial_refunds']++;
                }

                $rates[$line['rate']] ??= ['rate' => $line['rate'], 'sales' => $empty, 'credits' => $empty, 'net' => $empty];
                foreach ($empty as $field => $_) {
                    $totals[$type][$field] += $line[$field];
                    $totals['net'][$field] += $sign * $line[$field];
                    $rates[$line['rate']][$type][$field] += $line[$field];
                    $rates[$line['rate']]['net'][$field] += $sign * $line[$field];
                }
            }
        }

        krsort($rates, SORT_NUMERIC);
        // Onbekende kosten zijn geen nul: is er niets bekend, dan blijft het bedrag leeg.
        if ($totals['fees_known'] === 0 && $totals['fees_missing'] > 0) {
            $totals['fees'] = $totals['fees_payments'] = $totals['fees_refunds'] = null;
        }
        $totals['proceeds'] = $totals['fees'] === null ? null : $totals['received'] - $totals['refunded'] - $totals['fees'];

        return ['totals' => $totals, 'rates' => array_values($rates)];
    }

    /**
     * De verzamelboeking: ontvangsten debet, omzet en btw credit. Een negatieve maand draait de kanten om.
     *
     * @return array{lines: array, debit: int, credit: int, total: int}
     */
    public static function booking(array $summary, array $settings): array
    {
        $lines = [];
        $add = function (string $account, string $description, int $debit) use (&$lines) {
            if ($debit !== 0) {
                $lines[] = ['account' => $account, 'description' => $description, 'debit' => max(0, $debit), 'credit' => max(0, -$debit)];
            }
        };

        // Een verkoopboek boekt op de debiteurenrekening. Is die niet ingevuld, dan staat het totaal direct op Mollie.
        $debtors = (string) $settings['account_debtors'];
        $add($debtors ?: (string) $settings['account_mollie'], $debtors ? 'Te ontvangen via Mollie' : 'Mollie-ontvangsten', $summary['totals']['net']['incl']);
        foreach ($summary['rates'] as $rate) {
            $mapping = self::vatMapping($settings, $rate['rate']);
            $label = Money::rateLabel($rate['rate']);
            $add($mapping['account'] ?? '', 'Omzet '.$settings['trade_name'].' '.$label, -$rate['net']['excl']);
            $add('btw-code '.($mapping['code'] ?? '?'), 'Af te dragen btw '.$label, -$rate['net']['vat']);
        }

        return [
            'lines' => $lines,
            'debit' => array_sum(array_column($lines, 'debit')),
            'credit' => array_sum(array_column($lines, 'credit')),
            'total' => $summary['totals']['net']['incl'],
        ];
    }

    /** @return array{code: string, account: string, vat_account: string}|null de btw-code, omzetrekening en btw-rekening voor een tarief */
    public static function vatMapping(array $settings, string $rate): ?array
    {
        foreach ($settings['vat_rates'] as $row) {
            if (Money::fromDecimal((string) $row['rate']) === Money::fromDecimal($rate)) {
                return ['code' => (string) $row['code'], 'account' => (string) ($row['account'] ?: $settings['account_revenue']), 'vat_account' => (string) ($row['vat_account'] ?? '')];
            }
        }

        return null;
    }

    /** Alleen wat de boeking bepaalt. Een nieuwe orderstatus of later bekende Mollie-kosten geven geen andere hash. */
    public static function hash(array $sales, array $credits): string
    {
        $pick = fn (array $line) => array_intersect_key($line, array_flip(['key', 'excl', 'vat', 'incl', 'rate', 'separate']));

        return hash('sha256', json_encode([array_map($pick, array_values($sales)), array_map($pick, array_values($credits))]));
    }
}
