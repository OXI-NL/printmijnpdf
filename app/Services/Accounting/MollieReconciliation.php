<?php

namespace App\Services\Accounting;

use App\Models\MollieBalanceTransaction;
use App\Models\MolliePeriod;
use App\Models\Order;
use App\Services\MollieFeeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Aansluiting met Mollie. Haalt de mutaties op de balance op (alleen lezen) en telt ze per soort.
 *
 * Mollie geeft per mutatie het brutobedrag (initialAmount), de ingehouden kosten (deductions) en het netto resultaat.
 * Bruto en kosten worden apart geteld en nooit samen met netto, zodat niets dubbel meetelt.
 *
 * Rechten van het token: balances.read voor de mutaties, balance-reports.read voor begin- en eindsaldo en invoices.read
 * voor de maandfactuur. Ontbreekt een recht, dan is dat onderdeel "niet beschikbaar" en gaat de rest door.
 */
class MollieReconciliation
{
    private const CATEGORIES = [
        'payment' => 'payments', 'capture' => 'payments',
        'refund' => 'refunds', 'returned-refund' => 'refunds',
        'chargeback' => 'chargebacks', 'chargeback-reversal' => 'chargebacks',
        'outgoing-transfer' => 'payouts', 'outgoing-custom-amount-transfer' => 'payouts', 'canceled-outgoing-transfer' => 'payouts',
        'canceled-transfer' => 'payouts', 'returned-transfer' => 'payouts',
    ];

    /** Haalt de gegevens van één maand op bij Mollie en bewaart ze. */
    public static function sync(Period $period): MolliePeriod
    {
        $record = MolliePeriod::firstOrNew(['year' => $period->year, 'month' => $period->month]);
        $errors = [];

        if (! MollieFeeService::isConfigured()) {
            $record->fill(['errors' => ['transactions' => 'MOLLIE_ORG_TOKEN is niet ingesteld.']])->save();

            return $record;
        }

        $client = MollieFeeService::client();

        self::attempt('transactions', $errors, function () use ($client, $period, $record) {
            // Nieuwste eerst. Een week extra, zodat een betaling rond middernacht ook wordt gevonden.
            foreach ($client->balanceTransactions->iteratorForPrimary(['limit' => 250]) as $transaction) {
                if (Carbon::parse($transaction->createdAt)->lt($period->start()->subWeek())) {
                    break;
                }
                self::store($transaction);
            }
            $record->transactions_synced_at = now();
        });

        self::attempt('balance', $errors, function () use ($client, $period, $record) {
            $report = $client->balanceReports->getForPrimary([
                'from' => $period->start()->toDateString(),
                'until' => $period->end()->addDay()->toDateString(), // tot, niet tot en met
                'grouping' => 'status-balances',
            ]);
            $record->opening_balance = self::balance($report->totals, 'open');
            $record->closing_balance = self::balance($report->totals, 'close');
        });

        self::attempt('invoices', $errors, function () use ($client, $period, $record) {
            // De factuur over een maand heeft een datum op of kort na de laatste dag van die maand.
            $from = $period->end()->toDateString();
            $until = $period->end()->addDays(10)->toDateString();
            $invoices = [];
            foreach ($client->invoices->page(null, 50) as $invoice) {
                if ($invoice->issuedAt >= $from && $invoice->issuedAt <= $until) {
                    $invoices[] = [
                        'reference' => $invoice->reference,
                        'issued_on' => $invoice->issuedAt,
                        'net' => self::cents($invoice->netAmount),
                        'vat' => self::cents($invoice->vatAmount),
                        'gross' => self::cents($invoice->grossAmount),
                    ];
                }
            }
            $record->invoices = $invoices;
        });

        $record->errors = $errors;
        $record->save();

        return $record;
    }

    private static function attempt(string $part, array &$errors, callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            // Alleen de soort fout: een melding van de API-client kan verzoekgegevens bevatten.
            Log::warning("Mollie-aansluiting: {$part} niet opgehaald (".class_basename($e).', code '.$e->getCode().')');
            $errors[$part] = $e->getCode() === 403 || $e->getCode() === 401
                ? 'Het Mollie-token heeft hier geen recht op.'
                : 'Ophalen bij Mollie is niet gelukt.';
        }
    }

    private static function store(object $transaction): void
    {
        MollieBalanceTransaction::updateOrCreate(['transaction_id' => $transaction->id], [
            'type' => (string) $transaction->type,
            'occurred_at' => Carbon::parse($transaction->createdAt)->timezone(config('app.timezone')),
            'initial_amount' => self::cents($transaction->initialAmount),
            'deductions' => self::cents($transaction->deductions ?? null) ?? 0,
            'result_amount' => self::cents($transaction->resultAmount),
            'payment_id' => self::context($transaction, 'paymentId'),
            'refund_id' => self::context($transaction, 'refundId'),
            'chargeback_id' => self::context($transaction, 'chargebackId'),
            'settlement_id' => self::context($transaction, 'settlementId'),
        ]);
    }

    private static function cents(?object $amount): ?int
    {
        return isset($amount->value) ? Money::fromDecimal((string) $amount->value) : null;
    }

    /** Mollie documenteert de context zowel plat als genest per soort. */
    private static function context(object $transaction, string $key): ?string
    {
        $context = $transaction->context ?? null;
        if (! is_object($context)) {
            return null;
        }
        if (isset($context->{$key})) {
            return (string) $context->{$key};
        }
        foreach (get_object_vars($context) as $value) {
            if (is_object($value) && isset($value->{$key})) {
                return (string) $value->{$key};
            }
        }

        return null;
    }

    /** Saldo = in behandeling + beschikbaar. Ontbreekt een van beide, dan is het saldo onbekend. */
    private static function balance(object $totals, string $moment): ?int
    {
        $pending = self::cents($totals->pendingBalance->{$moment}->amount ?? null);
        $available = self::cents($totals->availableBalance->{$moment}->amount ?? null);

        return $pending === null || $available === null ? null : $pending + $available;
    }

    /** Het overzicht van een maand uit de bewaarde gegevens. Bedragen zijn null zolang ze niet zijn opgehaald. */
    public static function statement(Period $period): array
    {
        $record = MolliePeriod::where('year', $period->year)->where('month', $period->month)->first();
        $result = [
            'synced_at' => $record?->transactions_synced_at?->format('d-m-Y H:i'),
            // Pas volledig als er ná het einde van de maand is opgehaald
            'complete' => (bool) $record?->transactions_synced_at?->gt($period->end()),
            'errors' => $record?->errors ?? [],
            'opening' => $record?->opening_balance,
            'closing' => $record?->closing_balance,
            'invoices' => $record?->invoices,
            'payments' => null, 'refunds' => null, 'chargebacks' => null, 'other' => null, 'fees' => null, 'payouts' => null,
            'expected_closing' => null, 'difference' => null,
            'payout_lines' => [], 'foreign' => 0, 'foreign_amount' => null,
        ];
        if (! $result['synced_at']) {
            return $result;
        }

        $transactions = MollieBalanceTransaction::whereBetween('occurred_at', [$period->start(), $period->end()])
            ->orderBy('occurred_at')->orderBy('id')->get();
        $known = Order::whereIn('mollie_payment_id', $transactions->pluck('payment_id')->filter()->unique())->pluck('mollie_payment_id')->flip();

        $sums = ['payments' => 0, 'refunds' => 0, 'chargebacks' => 0, 'other' => 0, 'fees' => 0, 'payouts' => 0];
        $result['foreign_amount'] = 0;
        foreach ($transactions as $transaction) {
            $category = self::CATEGORIES[$transaction->type] ?? 'other';
            $sums[$category] += $transaction->initial_amount;
            $sums['fees'] += $transaction->deductions;
            if ($category === 'payouts') {
                $result['payout_lines'][] = [
                    'date' => $transaction->occurred_at->toDateString(),
                    'amount' => $transaction->result_amount,
                    'reference' => $transaction->settlement_id ?? $transaction->transaction_id,
                ];
            }
            // Dezelfde balance kan ook betalingen van een andere site van NIVO bevatten.
            if ($transaction->payment_id !== null && ! isset($known[$transaction->payment_id])) {
                $result['foreign']++;
                $result['foreign_amount'] += $transaction->result_amount;
            }
        }
        $result = array_merge($result, $sums);

        if ($result['opening'] !== null) {
            $result['expected_closing'] = $result['opening'] + array_sum($sums);
            if ($result['closing'] !== null) {
                $result['difference'] = $result['closing'] - $result['expected_closing'];
            }
        }

        return $result;
    }
}
