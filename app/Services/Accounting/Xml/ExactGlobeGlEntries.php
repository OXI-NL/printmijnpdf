<?php

namespace App\Services\Accounting\Xml;

use App\Services\Accounting\Ledger;
use App\Services\Accounting\Money;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Verkoopboeking voor Exact Globe: topic GLEntries.
 *
 * Bronnen, beide van Exact:
 * - het schema eExact-Schema.xsd (GLEntries, GLEntry, FinEntryLine, Amount, VATTransaction);
 * - "Aufbau einer XML-Datei" (productupdates.exact.com, document 4c584faf-c638-478e-bf5a-fa8064c6300f), met een
 *   verkoopboeking als voorbeeld: het bedrag op de kop is inclusief btw, het bedrag op de regel exclusief met een
 *   btw-code, en de debiteur op de regel is verplicht.
 *
 * De tegenboeking staat niet in het bestand. Bij een verkoopboek boekt Exact die zelf op de tegenrekening. Of dat 1303
 * is, hangt af van de inrichting van dagboek 81; dat blijkt uit de proefimport.
 */
class ExactGlobeGlEntries implements ExactXmlFormat
{
    public function key(): string
    {
        return 'exact_globe_glentries';
    }

    public function label(): string
    {
        return 'Exact Globe – GLEntries (eExact-Schema.xsd)';
    }

    public function problem(array $report, array $settings): ?string
    {
        return null;
    }

    public function requiredSettings(): array
    {
        return [
            'exact_product' => 'Exact-product en versie',
            'exact_administration' => 'Administratienummer',
            'journal_code' => 'Dagboeknummer',
            'debtor_code' => 'Verzameldebiteur',
            'account_revenue' => 'Grootboekrekening omzet',
            'account_mollie' => 'Grootboekrekening Mollie-ontvangsten',
            'mollie_settlement' => 'Verwerking van de Mollie-ontvangsten',
        ];
    }

    public function build(array $report, array $settings): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        $root = $doc->appendChild($doc->createElement('eExact'));
        $entry = $this->add($this->add($root, 'GLEntries'), 'GLEntry');
        $this->add($entry, 'Division', null, ['code' => $settings['exact_administration']]);
        $this->add($entry, 'Description', $report['description']);
        $this->add($entry, 'Date', $report['booking_date']);
        $this->add($entry, 'DocumentDate', $report['booking_date']);
        $this->add($entry, 'Journal', null, ['code' => $settings['journal_code'], 'type' => 'V']);

        $amount = $this->add($entry, 'Amount');
        $this->add($amount, 'Currency', null, ['code' => $settings['currency']]);
        $this->add($amount, 'Value', Money::toDecimal($report['net']['incl']));

        $number = 0;
        foreach ($report['rates'] as $rate) {
            ['excl' => $excl, 'vat' => $vat] = $rate['net'];
            if ($excl === 0 && $vat === 0) {
                continue;
            }
            $mapping = Ledger::vatMapping($settings, $rate['rate']);

            $line = $this->add($entry, 'FinEntryLine', null, [
                'number' => (string) ++$number,
                'type' => 'N',
                'subtype' => $report['net']['incl'] < 0 ? 'C' : 'K', // C = creditnota, K = verkoopfactuur
            ]);
            $this->add($line, 'Date', $report['booking_date']);
            $this->add($line, 'GLAccount', null, ['code' => $mapping['account']]);
            $this->add($line, 'Description', $report['description']);
            if ($settings['cost_center'] !== '') {
                $this->add($line, 'Costcenter', null, ['code' => $settings['cost_center']]);
            }
            $this->add($line, 'Debtor', null, ['code' => $settings['debtor_code']]);

            $amount = $this->add($line, 'Amount');
            $this->add($amount, 'Currency', null, ['code' => $settings['currency']]);
            $this->add($amount, 'Debit', Money::toDecimal(max(0, -$excl)));
            $this->add($amount, 'Credit', Money::toDecimal(max(0, $excl)));
            $this->add($amount, 'VAT', null, ['code' => $mapping['code']]);

            // Het geregistreerde btw-bedrag, niet een nieuwe berekening over het maandtotaal
            $transaction = $this->add($line, 'VATTransaction', null, ['code' => $mapping['code']]);
            $this->add($transaction, 'VATAmount', Money::toDecimal($vat));
            $this->add($transaction, 'VATBaseAmount', Money::toDecimal($excl));

            $references = $this->add($line, 'FinReferences');
            $this->add($references, 'YourRef', $report['booking_reference']);
            $this->add($references, 'DocumentDate', $report['booking_date']);
        }

        return $doc->saveXML();
    }

    public function readBack(string $xml): array
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $xpath = new DOMXPath($doc);
        $sum = function (string $path) use ($xpath): int {
            $total = 0;
            foreach ($xpath->query('/eExact/GLEntries/GLEntry/'.$path) as $node) {
                $total += Money::fromDecimal($node->textContent);
            }

            return $total;
        };

        return [
            'excl' => $sum('FinEntryLine/Amount/Credit') - $sum('FinEntryLine/Amount/Debit'),
            'vat' => $sum('FinEntryLine/VATTransaction/VATAmount'),
            'incl' => $sum('Amount/Value'),
            'reference' => (string) $xpath->evaluate('string(//FinReferences/YourRef)'),
            'date' => (string) $xpath->evaluate('string(/eExact/GLEntries/GLEntry/Date)'),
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
