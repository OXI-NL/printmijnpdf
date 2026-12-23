<?php

namespace App\Services\Accounting;

use App\Models\ExactTrialImport;
use App\Models\FinancialReport;
use App\Models\MollieBalanceTransaction;
use App\Models\Order;
use App\Services\Accounting\Xml\ExactXml;
use Throwable;

/**
 * De automatische controles. Elke uitkomst is ok, warn (aandacht) of block (geblokkeerd) en hoort bij:
 * - rapport: de cijfers zelf. Een blokkade houdt definitief maken tegen.
 * - xml: de export naar Exact. Een blokkade houdt alleen de XML tegen; de PDF blijft gewoon werken.
 */
class ReportChecks
{
    /** Blokkades die pas na een proefimport weg kunnen; een proefbestand mag dan wel. */
    public const AFTER_TRIAL = ['trial_import', 'rounding_exact'];

    private array $results = [];

    private function __construct(private readonly Period $period, private readonly array $data, private readonly array $settings) {}

    /** @return array<int, array{id: string, scope: string, label: string, level: string, message: string, items: string[]}> */
    public static function run(Period $period, array $data, array $settings): array
    {
        $checks = new self($period, $data, $settings);
        $checks->period();
        $checks->orders();
        $checks->credits();
        $checks->amounts();
        $checks->mollie();
        $checks->exact();

        return $checks->results;
    }

    /** Alleen de controles voor de export, voor een rapportage die al definitief is */
    public static function runExact(Period $period, array $data, array $settings): array
    {
        $checks = new self($period, $data, $settings);
        $checks->exact();

        return $checks->results;
    }

    public static function result(array $checks, ?string $scope = null): string
    {
        $levels = array_column(array_filter($checks, fn ($check) => $scope === null || $check['scope'] === $scope), 'level');

        return in_array('block', $levels, true) ? 'block' : (in_array('warn', $levels, true) ? 'warn' : 'ok');
    }

    /** Alle blokkades voor de definitieve XML; met $trial zonder die van de proefimport */
    public static function xmlBlockers(array $checks, bool $trial = false): array
    {
        return array_values(array_filter($checks, fn ($check) => $check['level'] === 'block'
            && ! ($trial && in_array($check['id'], self::AFTER_TRIAL, true))));
    }

    private function add(string $id, string $scope, string $label, string $level, string $message, array $items = []): void
    {
        $this->results[] = compact('id', 'scope', 'label', 'level', 'message', 'items');
    }

    /** Zonder $items is de controle in orde, anders geldt $level met deze bestellingen of transacties erbij. */
    private function list(string $id, string $label, array $items, string $level, string $problem, string $ok = 'Geen gevonden.'): void
    {
        $items = array_values(array_unique($items));
        $this->add($id, 'rapport', $label, $items === [] ? 'ok' : $level, $items === [] ? $ok : $problem, $items);
    }

    private function period(): void
    {
        $ended = $this->period->hasEnded();
        $this->add('period', 'rapport', 'Boekingsperiode', $ended ? 'ok' : 'block', $ended
            ? ucfirst($this->period->label()).' is afgesloten.'
            : ucfirst($this->period->label()).' is nog niet voorbij. Er kunnen nog bestellingen bij komen.');

        $date = $this->data['booking_date'];
        $lastDay = $this->period->end()->toDateString();
        $this->add('booking_date', 'rapport', 'Boekingsdatum', $date === $lastDay ? 'ok' : ($this->data['kind'] === 'correctie' ? 'warn' : 'block'), $date === $lastDay
            ? 'Laatste dag van de maand.'
            : 'De boekingsdatum valt buiten '.$this->period->label().'. Overleg met de accountant in welk btw-tijdvak deze correctie hoort.');

        if ($this->data['kind'] === 'correctie') {
            $this->add('correction', 'rapport', 'Correctie', 'warn', 'Deze rapportage bevat alleen het verschil met wat eerder definitief is gemaakt. Boek hem naast de eerdere boeking, niet in plaats daarvan.');
        }
    }

    private function orders(): void
    {
        $sales = $this->data['sales'];

        $this->list('missing_orders', 'Ontbrekende bestellingen', $this->data['missing_orders'], 'block',
            'Deze bestellingen of creditnota\'s staan in een definitieve rapportage, maar niet meer in de database. Ze blijven meetellen; zoek uit waarom ze weg zijn.');

        $undated = Order::whereIn('status', Ledger::PAID_STATUSES)->whereNull('paid_at')
            ->where(fn ($q) => $q->whereNull('payment_mode')->orWhere('payment_mode', '!=', 'test'))
            ->whereBetween('created_at', [$this->period->start(), $this->period->end()])->pluck('order_number')->all();
        $this->list('undated_orders', 'Bestellingen zonder betaaldatum', $undated, 'block',
            'Deze bestellingen staan op betaald, maar hebben geen betaaldatum. Ze tellen daardoor in geen enkele maand mee.');

        $this->list('duplicate_orders', 'Dubbele bestellingen', $this->duplicates(array_column($sales, 'number')), 'block', 'Deze bestelnummers komen dubbel voor.');

        $paymentIds = array_filter(array_column($sales, 'payment_id'));
        $shared = $paymentIds === [] ? [] : Order::whereNotNull('paid_at')
            ->whereIn('mollie_payment_id', fn ($q) => $q->select('mollie_payment_id')->from('orders')->whereNotNull('mollie_payment_id')
                ->whereNotNull('paid_at')->groupBy('mollie_payment_id')->havingRaw('count(*) > 1'))
            ->pluck('mollie_payment_id', 'order_number')->all();
        $inPeriod = array_flip($paymentIds);
        $shared = array_filter($shared, fn ($id) => isset($inPeriod[$id]));
        $this->list('duplicate_payments', 'Dubbele betalingen', array_map(fn ($number, $id) => "{$number}: {$id}", array_keys($shared), $shared), 'block',
            'Eén Mollie-betaling is aan meer dan één bestelling gekoppeld.');

        $this->list('missing_payment_id', 'Ontbrekende betaalgegevens', $this->numbers($sales, fn ($line) => empty($line['payment_id'])), 'warn',
            'Bij deze betaalde bestellingen staat geen Mollie-betaling.');

        $this->list('cancelled_paid', 'Geannuleerd maar wel betaald', $this->numbers($sales, fn ($line) => $line['status'] === 'cancelled' && $line['refunded'] < $line['charged']), 'warn',
            'Deze bestellingen zijn geannuleerd, maar het geld is niet (helemaal) terugbetaald. Ze tellen mee als omzet zolang er geen terugbetaling is.');

        $separate = array_values(array_filter($sales, fn ($line) => $line['separate'] !== null));
        $this->list('separate_bookings', 'Los geboekte facturen', array_map(fn ($line) => "{$line['number']}: {$line['separate']}", $separate), 'warn',
            'Deze facturen staan al los in Exact en tellen hier niet mee in de omzet. De ontvangst loopt wel via Mollie: letter die in Exact af op de debiteur van de factuur.');
    }

    private function credits(): void
    {
        $credits = $this->data['credits'];
        $where = fn (callable $test) => array_map(fn ($line) => "{$line['credit_number']} ({$line['number']})", array_values(array_filter($credits, $test)));

        $isCorrection = $this->data['kind'] === 'correctie';
        $this->list('invalid_credits', "Ongeldige creditnota's", $isCorrection ? [] : $where(fn ($line) => $line['incl'] <= 0
            || $line['refunded_total'] > $line['order_total'] || $line['paid_on'] === null), 'block',
            'Een creditnota zonder bedrag, zonder betaalde bestelling, of samen hoger dan het bedrag van de bestelling.');

        $seen = [];
        $doubles = [];
        foreach ($credits as $line) {
            $key = "{$line['number']}|{$line['incl']}|{$line['credited_on']}";
            if (isset($seen[$key])) {
                $doubles[] = "{$line['number']}: {$seen[$key]} en {$line['credit_number']}";
            }
            $seen[$key] = $line['credit_number'];
        }
        $this->list('duplicate_refunds', 'Dubbele terugbetalingen', $doubles, 'warn',
            'Twee creditnota\'s voor dezelfde bestelling, op dezelfde dag, met hetzelfde bedrag. Controleer in Mollie of er echt twee keer is terugbetaald.');

        $this->list('separate_credits', "Creditnota's bij los geboekte facturen", $where(fn ($line) => $line['separate'] !== null), 'warn',
            'De factuur staat los in Exact, dus deze creditnota telt hier niet mee. Boek hem los in Exact.');
    }

    private function amounts(): void
    {
        $lines = array_merge($this->data['sales'], $this->data['credits']);
        $name = fn ($line) => $line['credit_number'] ?? $line['number'];

        $broken = array_filter($lines, fn ($line) => $line['excl'] + $line['vat'] !== $line['incl']);
        $mismatch = array_filter($this->data['sales'], fn ($line) => $line['invoice_number'] !== null && $line['charged'] !== $line['incl'] && $this->data['kind'] !== 'correctie');
        $this->list('financial_data', 'Financiële gegevens', array_merge(
            array_map(fn ($line) => $name($line).': exclusief + btw is niet gelijk aan inclusief', array_values($broken)),
            array_map(fn ($line) => $name($line).": factuur {$line['invoice_number']} wijkt af van het betaalde bedrag", array_values($mismatch)),
        ), 'block', 'Bij deze regels kloppen de bedragen niet met elkaar.', 'Alle regels tellen op.');

        // Een regel mag hoogstens een cent van een nieuwe berekening afwijken; meer is geen afronding.
        $odd = array_filter($lines, fn ($line) => abs(Money::vatOver($line['excl'], $line['rate']) - $line['vat']) > 1);
        $this->list('vat_lines', 'Btw per regel', array_map(fn ($line) => $name($line).': '.Money::euro($line['vat']).' btw over '.Money::euro($line['excl']), array_values($odd)), 'block',
            'De btw op deze regels past niet bij het tarief.', 'De btw past bij het tarief.');

        $differences = [];
        foreach ($this->data['rates'] as $rate) {
            $calculated = Money::vatOver($rate['net']['excl'], $rate['rate']);
            if ($calculated !== $rate['net']['vat']) {
                $differences[] = Money::rateLabel($rate['rate']).' over '.Money::euro($rate['net']['excl']).' is '.Money::euro($calculated).'; geregistreerd is '.Money::euro($rate['net']['vat']);
            }
        }
        $this->list('rounding', 'Afrondingsverschil btw', $differences, 'warn',
            'Verklaarbaar: de btw is per bestelling afgerond. Het geregistreerde bedrag is leidend en wordt niet aangepast of weggeboekt.', 'Geen verschil.');

        $booking = $this->data['booking'];
        $balanced = $booking['debit'] === $booking['credit'];
        $this->add('balance', 'rapport', 'Debet en credit', $balanced ? 'ok' : 'block', $balanced
            ? 'In evenwicht: '.Money::euro($booking['debit']).'.'
            : 'Debet '.Money::euro($booking['debit']).' en credit '.Money::euro($booking['credit']).' zijn niet gelijk.');
    }

    private function mollie(): void
    {
        if ($this->data['kind'] === 'correctie') {
            return; // de aansluiting staat in de gewone rapportage van de maand
        }

        $lines = array_merge($this->data['sales'], $this->data['credits']);
        $missing = array_map(fn ($line) => $line['credit_number'] ?? $line['number'], array_values(array_filter($lines, fn ($line) => $line['fee'] === null)));
        $this->list('missing_fees', 'Mollie-kosten', $missing, 'warn', 'Van deze betalingen of terugbetalingen zijn de kosten nog niet bekend. De netto opbrengst is voorlopig.', 'Bij elke betaling bekend.');

        $mollie = $this->data['mollie'];
        if (! $mollie['complete']) {
            $this->add('mollie_data', 'rapport', 'Aansluiting Mollie', 'warn', ($mollie['errors']['transactions'] ?? null)
                ?? ($mollie['synced_at'] ? 'De gegevens van Mollie zijn opgehaald voordat de maand voorbij was.' : 'De gegevens van Mollie zijn nog niet opgehaald. Klik op Rapportage controleren.'));

            return;
        }
        $this->add('mollie_data', 'rapport', 'Aansluiting Mollie', 'ok', 'Mutaties opgehaald op '.$mollie['synced_at'].'.');

        $paymentIds = array_filter(array_column($this->data['sales'], 'payment_id'));
        $refundIds = array_filter(array_column($this->data['credits'], 'refund_id'));
        $payments = collect();
        $refunds = collect();
        foreach (array_chunk($paymentIds, 500) as $chunk) {
            $payments = $payments->merge(MollieBalanceTransaction::whereIn('payment_id', $chunk)->where('type', 'payment')->get());
        }
        foreach (array_chunk($refundIds, 500) as $chunk) {
            $refunds = $refunds->merge(MollieBalanceTransaction::whereIn('refund_id', $chunk)->where('type', 'refund')->get());
        }
        $payments = $payments->groupBy('payment_id');
        $refunds = $refunds->groupBy('refund_id');

        $absent = $double = $amounts = $shifted = [];
        foreach ($this->data['sales'] as $line) {
            $found = $payments[$line['payment_id'] ?? ''] ?? null;
            if ($found === null) {
                if ($line['payment_id']) {
                    $absent[] = "{$line['number']}: {$line['payment_id']}";
                }

                continue;
            }
            if ($found->count() > 1) {
                $double[] = "{$line['number']}: {$line['payment_id']}";
            }
            if ($found[0]->initial_amount !== $line['charged']) {
                $amounts[] = "{$line['number']}: bestelling ".Money::euro($line['charged']).', Mollie '.Money::euro($found[0]->initial_amount);
            }
            if (! $found[0]->occurred_at->between($this->period->start(), $this->period->end())) {
                $shifted[] = "{$line['number']}: Mollie boekte de betaling op ".$found[0]->occurred_at->format('d-m-Y');
            }
        }
        foreach ($this->data['credits'] as $line) {
            $found = $refunds[$line['refund_id'] ?? ''] ?? null;
            if ($found === null) {
                $absent[] = "{$line['credit_number']}: terugbetaling {$line['refund_id']}";

                continue;
            }
            if ($found->count() > 1) {
                $double[] = "{$line['credit_number']}: {$line['refund_id']}";
            }
            if (abs($found[0]->initial_amount) !== $line['incl']) {
                $amounts[] = "{$line['credit_number']}: creditnota ".Money::euro($line['incl']).', Mollie '.Money::euro(abs($found[0]->initial_amount));
            }
            if (! $found[0]->occurred_at->between($this->period->start(), $this->period->end())) {
                $shifted[] = "{$line['credit_number']}: Mollie boekte de terugbetaling op ".$found[0]->occurred_at->format('d-m-Y');
            }
        }

        $this->list('missing_payments', 'Ontbrekende betalingen', $absent, 'block', 'Deze betalingen of terugbetalingen staan niet in de mutaties van Mollie.', 'Alles is bij Mollie teruggevonden.');
        $this->list('duplicate_transactions', 'Dubbele Mollie-transacties', $double, 'block', 'Mollie heeft deze betaling of terugbetaling meer dan één keer geboekt.');
        $this->list('mollie_amounts', 'Bedragen bij Mollie', $amounts, 'block', 'Het bedrag bij Mollie wijkt af.', 'Gelijk aan de bestellingen.');
        $this->list('shifted', 'Verschil in datum', $shifted, 'warn', 'Mollie telt deze mutatie in een andere maand. Dat verklaart een verschil tussen de omzet en de aansluiting.');

        $transactions = MollieBalanceTransaction::whereBetween('occurred_at', [$this->period->start(), $this->period->end()])
            ->whereIn('type', ['refund', 'chargeback'])->get();
        $orders = Order::whereIn('mollie_payment_id', $transactions->pluck('payment_id')->filter()->unique())->with('creditNotes')->get()->keyBy('mollie_payment_id');
        $uncredited = $chargebacks = [];
        foreach ($transactions as $transaction) {
            $order = $orders[$transaction->payment_id] ?? null;
            if ($order === null || $order->payment_mode === 'test') {
                continue;
            }
            $item = "{$order->order_number}: ".Money::euro(abs($transaction->initial_amount)).' op '.$transaction->occurred_at->format('d-m-Y');
            if ($transaction->type === 'chargeback') {
                $chargebacks[] = $item;
            } elseif (! $order->creditNotes->contains('mollie_refund_id', $transaction->refund_id)) {
                $uncredited[] = $item;
            }
        }
        $this->list('missing_credits', "Ontbrekende creditnota's", $uncredited, 'block', 'Mollie heeft geld terugbetaald, maar er is geen creditnota. De omzet staat daardoor te hoog.');
        $this->list('chargebacks', 'Chargebacks', $chargebacks, 'warn', 'De bank heeft deze betalingen teruggehaald. Dat verlaagt het saldo bij Mollie, niet de omzet. Bespreek met de accountant of er een creditnota of afboeking nodig is.');

        if ($mollie['foreign'] > 0) {
            $this->add('foreign', 'rapport', 'Betalingen zonder bestelling', 'warn', "{$mollie['foreign']} mutatie(s) bij Mollie, samen ".Money::euro($mollie['foreign_amount']).', horen niet bij een bestelling op deze site. Dat klopt als NIVO dezelfde Mollie-rekening ook ergens anders voor gebruikt.');
        }

        if ($mollie['difference'] === null) {
            $this->add('mollie_balance', 'rapport', 'Saldo bij Mollie', 'warn', 'Begin- en eindsaldo zijn niet beschikbaar. '.($mollie['errors']['balance'] ?? ''));
        } else {
            $this->add('mollie_balance', 'rapport', 'Saldo bij Mollie', $mollie['difference'] === 0 ? 'ok' : 'warn', $mollie['difference'] === 0
                ? 'Beginsaldo plus alle mutaties is gelijk aan het eindsaldo.'
                : 'Er blijft een onverklaard verschil van '.Money::euro($mollie['difference']).' tussen de mutaties en het eindsaldo.');
        }
    }

    private function exact(): void
    {
        $settings = $this->settings;

        $unknown = array_filter($this->data['rates'], fn ($rate) => Ledger::vatMapping($settings, $rate['rate']) === null);
        $this->add('vat_rate', 'xml', 'Btw-tarieven', $unknown === [] ? 'ok' : 'block', $unknown === []
            ? 'Elk tarief staat in de instellingen.'
            : 'Voor dit tarief staat niets in de boekhoudinstellingen.', array_map(fn ($rate) => Money::rateLabel($rate['rate']), array_values($unknown)));

        $uncoded = array_filter($this->data['rates'], fn ($rate) => (Ledger::vatMapping($settings, $rate['rate'])['code'] ?? 'x') === '');
        $this->add('vat_code', 'xml', 'Btw-codes', $uncoded === [] ? 'ok' : 'block', $uncoded === []
            ? 'Bij elk tarief ingevuld.'
            : 'Voor dit tarief ontbreekt de btw-code.', array_map(fn ($rate) => Money::rateLabel($rate['rate']), array_values($uncoded)));

        $format = ExactXml::format($settings);
        $names = ['account_revenue' => 'Grootboekrekening omzet', 'account_mollie' => 'Grootboekrekening Mollie-ontvangsten', 'journal_code' => 'Dagboeknummer'];
        $required = ($format?->requiredSettings() ?? ['exact_product' => 'Exact-product en versie', 'exact_administration' => 'Administratienummer', 'xml_format' => 'XML-importformaat']) + $names;
        $empty = array_filter($required, fn ($_, $key) => trim((string) ($settings[$key] ?? '')) === '', ARRAY_FILTER_USE_BOTH);
        $this->add('settings', 'xml', 'Exact-instellingen', $empty === [] ? 'ok' : 'block', $empty === []
            ? 'Alles wat dit formaat nodig heeft is ingevuld.'
            : 'Nog in te vullen bij Boekhoudinstellingen.', array_values($empty));

        if (in_array($settings['mollie_settlement'], ['debtor', 'separate'], true)) {
            $this->add('settlement', 'xml', 'Mollie-ontvangsten', 'warn', 'De verkoopboeking komt op '.($settings['account_debtors'] ?: 'de debiteurenrekening').". Het totaal moet daarna nog naar {$settings['account_mollie']}, anders blijft het openstaan.");
        }

        if ($this->data['totals']['net'] === ['excl' => 0, 'vat' => 0, 'incl' => 0]) {
            $this->add('nothing_to_book', 'xml', 'Boeking', 'block', 'Er is niets te boeken in deze periode. Een XML-bestand is niet nodig.');

            return;
        }

        $problem = $format?->problem(self::xmlInput($this->data), $settings);
        if ($format === null || $problem !== null) {
            $this->add('format', 'xml', 'XML-importformaat', 'block', $problem ?? 'Er is nog geen importformaat gekozen. Dat hangt af van het Exact-product.');

            return;
        }
        $this->add('format', 'xml', 'XML-importformaat', 'ok', $format->label());

        $vatOnly = array_filter($this->data['rates'], fn ($rate) => $rate['net']['excl'] === 0 && $rate['net']['vat'] !== 0);
        if ($vatOnly !== []) {
            $this->add('vat_only', 'xml', 'Boeking', 'block', 'Er blijft alleen een btw-bedrag over, zonder omzet. Dat kan niet als verkoopregel; boek het met de hand.');

            return;
        }
        if ($empty !== [] || $unknown !== [] || $uncoded !== []) {
            return; // zonder deze gegevens valt er geen XML te maken
        }

        try {
            $xml = $format->build(self::xmlInput($this->data), $settings);
            $errors = ExactXml::validate($xml, $settings);
            $this->add('schema', 'xml', 'XML-schema', $errors === [] ? 'ok' : 'block', $errors === [] ? 'De XML voldoet aan '.$settings['xsd_name'].'.' : 'De XML is niet goedgekeurd.', $errors);

            $read = $format->readBack($xml);
            $expected = $this->data['totals']['net'] + ['reference' => $this->data['booking_reference'], 'date' => $this->data['booking_date']];
            $same = $read == $expected;
            $this->add('pdf_xml', 'xml', 'PDF en XML', $same ? 'ok' : 'block', $same ? 'Zelfde bedragen, referentie en datum.' : 'De bedragen in de XML wijken af van de rapportage.');
        } catch (Throwable $e) {
            $this->add('schema', 'xml', 'XML-schema', 'block', 'De XML kon niet worden gemaakt.', [$e->getMessage()]);
        }

        $trial = ExactTrialImport::latestFor($settings);
        $this->add('trial_import', 'xml', 'Proefimport', $trial ? 'ok' : 'block', $trial
            ? 'Bevestigd op '.$trial->created_at->format('d-m-Y').' door '.($trial->confirmed_by ?: 'onbekend').'.'
            : 'Met deze instellingen is nog geen proefimport in Exact bevestigd. Download het proefbestand en bevestig de uitkomst bij Boekhoudinstellingen.');

        foreach ($this->data['rates'] as $rate) {
            if (Money::vatOver($rate['net']['excl'], $rate['rate']) !== $rate['net']['vat']) {
                $kept = (bool) $trial?->vat_amount_kept;
                $this->add('rounding_exact', 'xml', 'Btw-bedrag in Exact', $kept ? 'ok' : 'block', $kept
                    ? 'Uit de proefimport bleek dat Exact het aangeleverde btw-bedrag overneemt.'
                    : 'Het btw-bedrag wijkt een paar cent af van een berekening over het maandtotaal. Bevestig bij de proefimport dat Exact het aangeleverde bedrag overneemt.');

                break;
            }
        }

        $exported = FinancialReport::where('booking_reference', $this->data['booking_reference'])->whereNotNull('exported_at')->first();
        $this->add('exported_before', 'xml', 'Eerder geëxporteerd', $exported ? 'warn' : 'ok', $exported
            ? "{$this->data['booking_reference']} is al geëxporteerd op ".$exported->exported_at->format('d-m-Y').'. Importeer hem niet nog een keer.'
            : 'Deze boekingsreferentie is nog niet geëxporteerd.');
    }

    /** Wat een XML-formaat nodig heeft: alleen totalen, geen klantgegevens. */
    public static function xmlInput(array $data): array
    {
        return [
            'booking_reference' => $data['booking_reference'],
            'booking_date' => $data['booking_date'],
            'description' => $data['description'],
            'rates' => $data['rates'],
            'net' => $data['totals']['net'],
        ];
    }

    private function numbers(array $lines, callable $test): array
    {
        return array_column(array_filter($lines, $test), 'number');
    }

    private function duplicates(array $values): array
    {
        return array_keys(array_filter(array_count_values($values), fn ($count) => $count > 1));
    }
}
