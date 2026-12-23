<?php

namespace App\Services\Accounting\Xml;

use App\Services\Accounting\Ledger;
use App\Services\Accounting\Money;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Verkoopboeking voor Exact Online: onderwerp Transacties (GLTransactions).
 *
 * Bronnen: het schema eExact-XML.xsd uit Import/Export (XML) en verkoopboekingen die in december 2026 uit de eigen
 * administratie zijn geëxporteerd. De opbouw volgt die export regel voor regel:
 * - regel 0: de debiteur, bedrag inclusief btw (VATType S);
 * - regel 1 en verder: de omzet per tarief, exclusief btw en negatief (VATType V);
 * - regel 9999: de btw per tarief, negatief (VATType A).
 *
 * Een administratienummer staat niet in dit formaat: Exact importeert in de administratie die open staat. Zonder
 * boekstuknummer (entry, optioneel in het schema) geeft Exact er zelf een. Status 20 is open, dus nog niet verwerkt.
 */
class ExactOnlineGlTransactions implements ExactXmlFormat
{
    public function key(): string
    {
        return 'exact_online_gltransactions';
    }

    public function label(): string
    {
        return 'Exact Online – Transacties (eExact-XML.xsd)';
    }

    public function requiredSettings(): array
    {
        return [
            'exact_product' => 'Exact-product en versie',
            'exact_administration' => 'Administratienummer',
            'journal_code' => 'Dagboeknummer',
            'debtor_code' => 'Verzameldebiteur',
            'account_debtors' => 'Grootboekrekening debiteuren (tegenrekening van het dagboek)',
            'account_revenue' => 'Grootboekrekening omzet',
            'mollie_settlement' => 'Verwerking van de Mollie-ontvangsten',
        ];
    }

    public function problem(array $report, array $settings): ?string
    {
        foreach ($report['rates'] as $rate) {
            // Een creditboeking heeft in Exact een eigen soort (21). Daarvan is nog geen voorbeeld bekeken.
            if ($rate['net']['excl'] < 0 || $rate['net']['vat'] < 0) {
                return 'Er is meer terugbetaald dan verkocht. Voor zo\'n negatieve boeking is de XML nog niet uitgewerkt; boek deze met de hand.';
            }
            if ($rate['net']['vat'] !== 0 && (Ledger::vatMapping($settings, $rate['rate'])['vat_account'] ?? '') === '') {
                return 'Bij '.Money::rateLabel($rate['rate']).' ontbreekt de btw-rekening. Vul die in bij Boekhoudinstellingen.';
            }
        }

        return null;
    }

    public function build(array $report, array $settings): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        $root = $doc->appendChild($doc->createElement('eExact'));
        $transaction = $this->add($this->add($root, 'GLTransactions'), 'GLTransaction');
        $this->add($transaction, 'TransactionType', null, ['number' => '20']); // verkoopboeking
        $this->add($transaction, 'Journal', null, ['code' => $settings['journal_code'], 'type' => '20']);
        $this->add($transaction, 'Date', $report['booking_date']);
        $this->add($transaction, 'Description', $report['description']);

        $line = $this->line($transaction, 0, 'S', $settings['account_debtors'], $report, $settings, $report['booking_reference']);
        $this->amounts($line, $settings, $report['net']['incl']);
        $this->add($this->add($line, 'References'), 'YourRef', $report['booking_reference']);

        $rates = array_filter($report['rates'], fn ($rate) => $rate['net']['excl'] !== 0 || $rate['net']['vat'] !== 0);
        $number = 0;
        foreach ($rates as $rate) {
            $line = $this->line($transaction, ++$number, 'V', Ledger::vatMapping($settings, $rate['rate'])['account'], $report, $settings, $report['description'], true);
            $this->amounts($line, $settings, -$rate['net']['excl'], $rate, true);
        }
        foreach ($rates as $rate) {
            if ($rate['net']['vat'] !== 0) {
                $line = $this->line($transaction, 9999, 'A', Ledger::vatMapping($settings, $rate['rate'])['vat_account'], $report, $settings, $report['booking_reference']);
                $this->amounts($line, $settings, -$rate['net']['vat'], $rate);
            }
        }

        return $doc->saveXML();
    }

    private function line(DOMElement $transaction, int $number, string $vatType, string $account, array $report, array $settings, string $description, bool $costCenter = false): DOMElement
    {
        [$year, $month] = explode('-', $report['booking_date']);
        $line = $this->add($transaction, 'GLTransactionLine', null, ['type' => '20', 'linetype' => '0', 'line' => (string) $number, 'status' => '20']);
        $this->add($line, 'Date', $report['booking_date']);
        $this->add($line, 'VATType', $vatType);
        $this->add($line, 'FinYear', null, ['number' => $year]);
        $this->add($line, 'FinPeriod', null, ['number' => (string) (int) $month]);
        $this->add($line, 'GLAccount', null, ['code' => $account]);
        $this->add($line, 'Description', $description);
        $this->add($line, 'Account', null, ['code' => $settings['debtor_code']]);
        if ($costCenter && $settings['cost_center'] !== '') {
            $this->add($line, 'Costcenter', null, ['code' => $settings['cost_center']]);
        }

        return $line;
    }

    /** Amount en ForeignAmount, net als in de export. Het btw-bedrag is het geregistreerde, niet een nieuwe berekening. */
    private function amounts(DOMElement $line, array $settings, int $value, ?array $rate = null, bool $withVatAmount = false): void
    {
        foreach (['Amount', 'ForeignAmount'] as $name) {
            $amount = $this->add($line, $name);
            $this->add($amount, 'Currency', null, ['code' => $settings['currency']]);
            $this->add($amount, 'Value', Money::toDecimal($value));
            if ($name === 'ForeignAmount') {
                $this->add($amount, 'Rate', '1');
            }
            if ($rate === null) {
                continue;
            }
            if ($name === 'Amount') {
                $this->add($amount, 'VAT', null, ['code' => Ledger::vatMapping($settings, $rate['rate'])['code']]);
            }
            $this->add($amount, 'VATPercentage', '0.'.str_pad((string) Money::fromDecimal($rate['rate']), 4, '0', STR_PAD_LEFT)); // 21.00 → 0.2100
            $this->add($amount, 'VATBaseAmount', Money::toDecimal(-$rate['net']['excl']));
            if ($name === 'ForeignAmount' && $withVatAmount) {
                $this->add($amount, 'VATAmount', Money::toDecimal(-$rate['net']['vat']));
            }
        }
    }

    public function readBack(string $xml): array
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $xpath = new DOMXPath($doc);
        $sum = function (string $vatType) use ($xpath): int {
            $total = 0;
            foreach ($xpath->query("/eExact/GLTransactions/GLTransaction/GLTransactionLine[VATType='{$vatType}']/Amount/Value") as $node) {
                $total += Money::fromDecimal($node->textContent);
            }

            return $total;
        };

        return [
            'excl' => -$sum('V'),
            'vat' => -$sum('A'),
            'incl' => $sum('S'),
            'reference' => (string) $xpath->evaluate('string(//References/YourRef)'),
            'date' => (string) $xpath->evaluate('string(/eExact/GLTransactions/GLTransaction/Date)'),
        ];
    }

    /** Alle tekst gaat via de DOM, dus speciale tekens worden altijd veilig weggeschreven. */
    private function add(DOMElement $parent, string $name, ?string $text = null, array $attributes = []): DOMElement
    {
        $element = $parent->appendChild($parent->ownerDocument->createElement($name));
        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, (string) $value);
        }
        if ($text !== null) {
            $element->appendChild($parent->ownerDocument->createTextNode($text));
        }

        return $element;
    }
}
