<?php

namespace App\Services\Accounting;

use App\Models\FinancialReport;
use Carbon\CarbonImmutable;
use FPDF;

/**
 * De maandrapportage als PDF (liggend A4). Rekent zelf niets uit: elk bedrag komt uit de rapportage, net als bij de XML.
 */
class ReportPdf extends FPDF
{
    private const RED = [230, 57, 70];
    private const GREY = [100, 100, 100];
    private const LEFT = 15;
    private const WIDTH = 267;
    private const BOTTOM = 192;

    private const ORDER_COLUMNS = [
        ['Bestelnr', 27, 'L'], ['Factuurnr', 23, 'L'], ['Besteld', 15, 'C'], ['Betaald', 15, 'C'], ['Klant', 34, 'L'],
        ['Excl. btw', 17, 'R'], ['Btw %', 10, 'R'], ['Btw', 15, 'R'], ['Incl. btw', 17, 'R'], ['Kosten', 13, 'R'], ['Netto', 17, 'R'],
        ['Betaling', 20, 'L'], ['Order', 18, 'L'], ['Mollie-referentie', 26, 'L'],
    ];

    private const CREDIT_COLUMNS = [
        ['Bestelnr', 27, 'L'], ['Factuurnr', 23, 'L'], ['Creditnotanr', 32, 'L'], ['Klant', 38, 'L'], ['Datum', 16, 'C'],
        ['Excl. btw', 19, 'R'], ['Btw', 17, 'R'], ['Incl. btw', 19, 'R'], ['Kosten', 15, 'R'], ['Terugbetaling', 31, 'L'], ['Mollie-referentie', 30, 'L'],
    ];

    /** Kolomkoppen die op een volgende pagina terugkomen */
    private ?array $columns = null;

    private string $footerText = '';

    private function __construct(
        private readonly array $data,
        private readonly array $settings,
        private readonly array $checks,
        private readonly bool $final,
        private readonly \DateTimeInterface $generatedAt,
    ) {
        parent::__construct('L', 'mm', 'A4');
    }

    public static function forReport(FinancialReport $report): string
    {
        return self::render($report->data, $report->settings, $report->checks, $report->isFinal(), $report->generated_at ?? now());
    }

    public static function render(array $data, array $settings, array $checks, bool $final = false, ?\DateTimeInterface $generatedAt = null): string
    {
        $pdf = new self($data, $settings, $checks, $final, $generatedAt ?? now());
        $pdf->build();

        return $pdf->Output('S');
    }

    private function build(): void
    {
        $this->footerText = $this->data['report_number'].'  |  '.($this->final ? 'Definitief' : 'Concept').'  |  Uitsluitend voor interne administratie';
        $this->SetTitle('Maandrapportage '.$this->data['period_label'], true);
        $this->SetAuthor($this->settings['company_name'], true);
        $this->AliasNbPages();
        $this->SetMargins(self::LEFT, 15, self::LEFT);
        $this->SetAutoPageBreak(false); // paginering doet ensure(), zodat kolomkoppen meekomen

        $this->AddPage();
        $this->heading();
        $this->summary();

        $regular = fn ($line) => $line['separate'] === null;
        $separate = fn ($line) => $line['separate'] !== null;
        ['sales' => $sales, 'credits' => $credits] = $this->data;
        $correction = $this->data['kind'] === 'correctie';
        $newPage = true;

        if (array_filter($sales, $regular) !== []) {
            $this->orders($correction ? 'VERSCHIL IN BESTELLINGEN' : 'BESTELLINGEN', array_filter($sales, $regular), $this->data['totals']['sales'], $newPage);
            $newPage = false;
        }
        if (array_filter($credits, $regular) !== []) {
            $this->credits($correction ? "VERSCHIL IN CREDITNOTA'S" : "CREDITNOTA'S EN TERUGBETALINGEN", array_filter($credits, $regular), $this->data['totals']['credits'], $newPage);
            $newPage = false;
        }
        if (array_filter($sales, $separate) !== []) {
            $this->orders('LOS IN EXACT GEBOEKT (TELT NIET MEE IN DE OMZET)', array_filter($sales, $separate), null, $newPage);
            $newPage = false;
        }
        if (array_filter($credits, $separate) !== []) {
            $this->credits("CREDITNOTA'S BIJ LOS GEBOEKTE FACTUREN (TELLEN NIET MEE)", array_filter($credits, $separate), null, $newPage);
            $newPage = false;
        }
        $this->attention($newPage);
    }

    // ---------------------------------------------------------------- Pagina 1

    private function heading(): void
    {
        $settings = $this->settings;
        $logo = public_path('PMP_beeldmerk.png');
        if (is_file($logo)) {
            $this->Image($logo, self::LEFT, 11, 0, 20);
        }

        $this->SetXY(36, 11);
        $this->style('B', 17, self::RED);
        $this->Cell(130, 8, self::latin($settings['trade_name']), 0, 2);
        $this->style('', 8.5, self::GREY);
        $this->Cell(130, 4.2, self::latin($settings['company_name']), 0, 2);
        $this->Cell(130, 4.2, self::latin(implode(', ', array_filter([$settings['address'], trim($settings['postcode'].' '.$settings['city'])]))), 0, 2);
        $this->Cell(130, 4.2, self::latin("KvK {$settings['kvk_number']}  |  Btw-id {$settings['btw_id']}"), 0, 2);

        $this->SetXY(150, 11);
        $this->style('B', 17, [0, 0, 0]);
        $this->Cell(132, 8, self::latin(($this->data['kind'] === 'correctie' ? 'Correctierapportage ' : 'Maandrapportage ').$this->data['period_label']), 0, 2, 'R');
        $this->style('B', 9, [255, 255, 255]);
        $this->SetFillColor(...($this->final ? [27, 127, 70] : [214, 120, 0]));
        $this->SetX(252);
        $this->Cell(30, 6, $this->final ? 'DEFINITIEF' : 'CONCEPT', 0, 2, 'C', true);

        $this->SetDrawColor(...self::RED);
        $this->SetLineWidth(0.5);
        $this->Line(self::LEFT, 35, self::LEFT + self::WIDTH, 35);
        $this->SetLineWidth(0.2);

        $start = CarbonImmutable::parse($this->data['period'].'-01');
        $facts = [
            'Rapportnummer' => $this->data['report_number'],
            'Periode' => $start->format('d-m-Y').' t/m '.$start->endOfMonth()->format('d-m-Y'),
            'Boekingsreferentie' => $this->data['booking_reference'],
            'Boekingsdatum' => self::date($this->data['booking_date']),
            'Versie' => (string) $this->data['version'],
            'Gegenereerd op' => $this->generatedAt->format('d-m-Y H:i'),
        ];
        $width = self::WIDTH / count($facts);
        $x = self::LEFT;
        foreach ($facts as $label => $value) {
            $this->SetXY($x, 37.5);
            $this->style('', 7.5, self::GREY);
            $this->Cell($width, 4, $label, 0, 2);
            $this->style('B', 9, [0, 0, 0]);
            $this->fit($width - 2, 5, $value);
            $x += $width;
        }
    }

    private function summary(): void
    {
        ['totals' => $totals, 'rates' => $rates, 'booking' => $booking] = $this->data;
        $settings = $this->settings;
        $correction = $this->data['kind'] === 'correctie';
        $top = 51;

        // Kolom 1: bestellingen en omzet
        $y = $this->block(15, $top, 82, 'BESTELLINGEN', [
            ['Betaalde bestellingen', (string) $totals['orders']],
            ['Waarvan gefactureerd', (string) $totals['invoiced']],
            ["Creditnota's", (string) $totals['credit_notes']],
            ['Volledige terugbetalingen', (string) $totals['full_refunds']],
            ['Gedeeltelijke terugbetalingen', (string) $totals['partial_refunds']],
        ]);
        $rows = [
            ['Verkopen excl. btw', self::cents($totals['sales']['excl'])],
            ["Creditnota's excl. btw", self::cents(-$totals['credits']['excl'])],
            ['Netto-omzet excl. btw', self::cents($totals['net']['excl']), 'B'],
        ];
        foreach ($rates as $rate) {
            $label = Money::rateLabel($rate['rate']);
            if (count($rates) > 1) {
                $rows[] = ["  waarvan tegen {$label}", self::cents($rate['net']['excl'])];
            }
            $rows[] = ["Af te dragen btw {$label}", self::cents($rate['net']['vat'])];
        }
        $rows[] = ['Totaal incl. btw', self::cents($totals['net']['incl']), 'B'];
        $left = $this->block(15, $y + 3, 82, 'OMZET', $rows);

        // Kolom 2: Mollie
        if ($correction) {
            $middle = $this->block(105, $top, 87, 'MOLLIE', []);
            $this->SetXY(105, $middle);
            $this->style('', 8.5, self::GREY);
            $this->MultiCell(87, 4.4, self::latin('Deze correctie bevat alleen het verschil met de eerdere rapportage. De aansluiting met Mollie staat in de gewone rapportage van deze maand.'), 0, 'L');
            $middle = $this->GetY();
        } else {
            $middle = $this->mollie($top, $totals);
        }

        // Kolom 3: boekingsgegevens
        $codes = implode(', ', array_map(fn ($rate) => ($rate['code'] !== '' ? $rate['code'] : '?').' ('.Money::rateLabel($rate['rate']).')', $settings['vat_rates']));
        $right = $this->block(200, $top, 82, 'BOEKINGSGEGEVENS EXACT', [
            ['Dagboek', trim($settings['journal_code'].' – '.$settings['journal_type'], ' –')],
            ['Omzet', $settings['account_revenue'] ?: 'niet ingevuld'],
            ['Debiteuren', $settings['account_debtors'] ?: 'niet ingevuld'],
            ['Mollie-ontvangsten', $settings['account_mollie'] ?: 'niet ingevuld'],
            ['Mollie-kosten', $settings['account_mollie_fees'] ?: 'niet ingevuld'],
            ['Btw-code', $codes],
            ['Boekingsperiode', $this->data['period']],
            ['Boekingsdatum', self::date($this->data['booking_date'])],
            ['Boekingsreferentie', $this->data['booking_reference'], 'B'],
            ['Omschrijving', $this->data['description']],
        ]);
        $this->SetXY(200, $right + 2);
        $this->style('I', 8, self::GREY);
        $transfer = $settings['account_debtors'] !== '' ? "Het totaal komt op {$settings['account_debtors']}. De overboeking naar {$settings['account_mollie']} is een aparte boeking. " : '';
        $this->MultiCell(82, 4, self::latin($transfer."De Mollie-kosten staan niet in deze boeking. Boek die met de factuur van Mollie op {$settings['account_mollie_fees']}."), 0, 'L');
        $right = $this->GetY();

        $attention = count($this->remarks());
        $this->SetXY(200, $right + 2);
        $this->style('B', 8.5, $attention === 0 ? [27, 127, 70] : [180, 90, 0]);
        $this->MultiCell(82, 4.2, self::latin($attention === 0 ? 'Alle controles op de cijfers zijn goedgekeurd.' : ($attention === 1 ? '1 aandachtspunt' : "{$attention} aandachtspunten").', zie de laatste pagina.'), 0, 'L');

        // De boeking zelf
        $this->SetY(max($left, $middle, $this->GetY()) + 5);
        $this->ensure(8 + 6.2 * (count($booking['lines']) + 2));
        $columns = [['Rekening', 40, 'L'], ['Omschrijving', 147, 'L'], ['Debet', 40, 'R'], ['Credit', 40, 'R']];
        $this->style('B', 10.5, [0, 0, 0]);
        $this->Cell(0, 7, self::latin('FINANCIËLE BOEKING'), 0, 1);
        $this->head($columns);
        foreach ($booking['lines'] as $line) {
            $this->row($columns, [$line['account'] !== '' ? $line['account'] : '?', $line['description'], $line['debit'] ? self::cents($line['debit']) : '', $line['credit'] ? self::cents($line['credit']) : ''], 6);
        }
        if ($booking['lines'] === []) {
            $this->row($columns, ['', 'Niets te boeken in deze periode.', '', ''], 6);
        }
        $this->totalRow($columns, ['Totaal', '', self::cents($booking['debit']), self::cents($booking['credit'])]);
    }

    private function mollie(float $top, array $totals): float
    {
        $mollie = $this->data['mollie'];
        $fees = fn (?int $cents) => $cents === null ? 'niet beschikbaar' : '- '.self::cents($cents);
        $rows = [
            ['Ontvangen betalingen', self::cents($totals['received'])],
            ['Terugbetaald', self::cents(-$totals['refunded'])],
            ['Mollie-kosten', $fees($totals['fees'])],
        ];
        if ($this->data['credits'] !== []) {
            $rows[] = ['  waarvan terugstortingen', $totals['fees_refunds'] === null ? 'niet beschikbaar' : self::cents($totals['fees_refunds'])];
        }
        $rows[] = ['Berekende netto opbrengst', $totals['proceeds'] === null ? 'niet beschikbaar' : self::cents($totals['proceeds']), 'B'];
        $y = $this->block(105, $top, 87, 'MOLLIE: BEREKEND UIT DE BESTELLINGEN', $rows);
        if ($totals['fees_missing'] > 0) {
            $this->SetXY(105, $y);
            $this->style('I', 7.5, self::RED);
            $this->MultiCell(87, 3.6, self::latin("Bij {$totals['fees_missing']} mutatie(s) zijn de Mollie-kosten nog niet bekend."), 0, 'L');
            $y = $this->GetY();
        }

        $value = fn (?int $cents) => $cents === null ? 'niet beschikbaar' : self::cents($cents);
        $rows = [
            ['Beginsaldo', $value($mollie['opening'])],
            ['Ontvangsten', $value($mollie['payments'])],
            ['Terugbetalingen', $value($mollie['refunds'])],
            ['Chargebacks', $value($mollie['chargebacks'])],
            ['Ingehouden kosten', $value($mollie['fees'])],
            ['Overige mutaties', $value($mollie['other'])],
            ['Uitbetaald aan de bank', $value($mollie['payouts']), 'B'],
            ['Eindsaldo, nog niet uitbetaald', $value($mollie['closing']), 'B'],
            ['Onverklaard verschil', $value($mollie['difference'])],
        ];
        foreach ($mollie['invoices'] ?? [] as $invoice) {
            $rows[] = ['Factuur '.$invoice['reference'], $value($invoice['gross'])];
        }
        $y = $this->block(105, $y + 3, 87, 'MOLLIE: WERKELIJKE MUTATIES OP DE REKENING', $rows);
        $this->SetXY(105, $y);
        $this->style('I', 7.5, self::GREY);
        $this->MultiCell(87, 3.6, self::latin('Een berekende opbrengst is geen uitbetaling: Mollie betaalt later uit. Voor de kosten en de btw daarover is de factuur van Mollie leidend.'), 0, 'L');

        return $this->GetY();
    }

    /** @param  array<int, array{0: string, 1: string, 2?: string}>  $rows  @return float de hoogte onder het blok */
    private function block(float $x, float $y, float $width, string $title, array $rows): float
    {
        $this->SetXY($x, $y);
        $this->style('B', 8.5, self::RED);
        $this->Cell($width, 5, self::latin($title), 0, 0);
        $this->SetDrawColor(...self::RED);
        $this->Line($x, $y + 5.3, $x + $width, $y + 5.3);
        $y += 6.2;
        $this->SetDrawColor(225, 225, 225);
        foreach ($rows as $row) {
            $this->SetXY($x, $y);
            $this->style($row[2] ?? '', 8.5, [0, 0, 0]);
            $label = self::latin($row[0]);
            $labelWidth = min($this->GetStringWidth($label) + 4, $width * 0.65);
            $this->Cell($labelWidth, 4.6, $label);
            $this->style('B', 8.5, [0, 0, 0]);
            $this->fit($width - $labelWidth, 4.6, $row[1], 'R');
            $this->Line($x, $y + 4.7, $x + $width, $y + 4.7);
            $y += 4.9;
        }

        return $y;
    }

    // ---------------------------------------------------------------- Specificaties

    private function orders(string $title, array $lines, ?array $sum, bool $newPage): void
    {
        $this->section($title, self::ORDER_COLUMNS, $newPage);
        $fees = $net = 0;
        $unknown = false;
        foreach ($lines as $line) {
            $fee = $line['fee'];
            $unknown = $unknown || $fee === null;
            $fees += $fee ?? 0;
            $net += $line['incl'] - ($fee ?? 0);
            $this->row(self::ORDER_COLUMNS, [
                $line['number'], $line['invoice_number'] ?? '-', self::date($line['ordered_on']), self::date($line['paid_on']), $line['customer'],
                self::cents($line['excl']), Money::rateLabel($line['rate']), self::cents($line['vat']), self::cents($line['incl']),
                $fee === null ? '-' : self::cents($fee), $fee === null ? '-' : self::cents($line['incl'] - $fee),
                $line['payment_label'], $line['status_label'], $line['payment_id'] ?? '-',
            ]);
        }
        $sum ??= self::sum($lines);
        $count = count($lines);
        $this->totalRow(self::ORDER_COLUMNS, [
            'Totaal', $count === 1 ? '1 bestelling' : "{$count} bestellingen", '', '', '',
            self::cents($sum['excl']), '', self::cents($sum['vat']), self::cents($sum['incl']),
            self::cents($fees), self::cents($net), $unknown ? 'kosten voorlopig' : '', '', '',
        ]);
    }

    private function credits(string $title, array $lines, ?array $sum, bool $newPage): void
    {
        $this->section($title, self::CREDIT_COLUMNS, $newPage);
        $fees = 0;
        foreach ($lines as $line) {
            $fees += $line['fee'] ?? 0;
            $this->row(self::CREDIT_COLUMNS, [
                $line['number'], $line['invoice_number'] ?? '-', $line['credit_number'], $line['customer'], self::date($line['credited_on']),
                self::cents(-$line['excl']), self::cents(-$line['vat']), self::cents(-$line['incl']),
                $line['fee'] === null ? '-' : self::cents($line['fee']),
                ($line['full'] ? 'Volledig' : 'Gedeeltelijk').($line['earlier_period'] ? ', betaald '.self::date($line['paid_on']) : ''),
                $line['refund_id'] ?? '-',
            ]);
        }
        $sum ??= self::sum($lines);
        $this->totalRow(self::CREDIT_COLUMNS, ['Totaal', '', '', '', '', self::cents(-$sum['excl']), self::cents(-$sum['vat']), self::cents(-$sum['incl']), self::cents($fees), '', '']);
    }

    /** Alleen opmerkingen over de cijfers. Wat er voor de XML nog ontbreekt verandert later en staat op de beheerpagina. */
    private function remarks(): array
    {
        return array_values(array_filter($this->checks, fn ($check) => $check['scope'] === 'rapport' && $check['level'] !== 'ok'));
    }

    private function attention(bool $newPage): void
    {
        $remarks = $this->remarks();
        if ($remarks === []) {
            return;
        }
        $this->columns = null;
        if ($newPage) {
            $this->AddPage();
        } else {
            $this->Ln(7);
            $this->ensure(30);
        }
        $this->style('B', 11, [0, 0, 0]);
        $this->Cell(0, 8, 'AANDACHTSPUNTEN', 0, 1);
        foreach ($remarks as $remark) {
            $items = $remark['items'];
            if (count($items) > 25) {
                $items = array_merge(array_slice($items, 0, 25), ['en nog '.(count($items) - 25)]);
            }
            $details = self::latin(implode('; ', $items));
            $this->style('', 8.5, [60, 60, 60]);
            $this->ensure(10 + 4.2 * (ceil($this->GetStringWidth($details) / 260) + ceil($this->GetStringWidth(self::latin($remark['message'])) / 260)));
            $this->style('B', 9, $remark['level'] === 'block' ? self::RED : [180, 90, 0]);
            $this->Cell(0, 5, self::latin($remark['label'].($remark['level'] === 'block' ? ' (geblokkeerd)' : '')), 0, 1);
            $this->style('', 8.5, [60, 60, 60]);
            $this->MultiCell(0, 4.2, self::latin($remark['message']), 0, 'L');
            if ($details !== '') {
                $this->MultiCell(0, 4.2, $details, 0, 'L');
            }
            $this->Ln(2);
        }
    }

    // ---------------------------------------------------------------- Bouwstenen

    private function section(string $title, array $columns, bool $newPage): void
    {
        $this->columns = null;
        if ($newPage) {
            $this->AddPage();
        } else {
            $this->Ln(7);
            $this->ensure(30);
        }
        $this->style('B', 11, [0, 0, 0]);
        $this->Cell(0, 8, self::latin($title), 0, 1);
        $this->head($columns);
        $this->columns = $columns;
    }

    private function head(array $columns): void
    {
        $this->style('B', 7.5, [255, 255, 255]);
        $this->SetFillColor(...self::RED);
        foreach ($columns as [$label, $width, $align]) {
            $this->Cell($width, 6.5, self::latin($label), 0, 0, $align, true);
        }
        $this->Ln();
    }

    private function row(array $columns, array $values, float $height = 5.2): void
    {
        $this->ensure($height);
        $this->style('', $height > 5.5 ? 8.5 : 7, [0, 0, 0]);
        $this->SetDrawColor(225, 225, 225);
        foreach ($columns as $i => [, $width, $align]) {
            $this->fit($width, $height, (string) $values[$i], $align, 'B');
        }
        $this->Ln();
    }

    private function totalRow(array $columns, array $values): void
    {
        $this->ensure(7);
        $this->columns = null;
        $this->style('B', 7.5, [0, 0, 0]);
        $this->SetFillColor(230, 230, 230);
        foreach ($columns as $i => [, $width, $align]) {
            $this->fit($width, 6.5, (string) $values[$i], $align, 0, true);
        }
        $this->Ln();
    }

    /** Past de tekst niet, dan wordt hij eerst kleiner en pas daarna afgekapt: een referentie moet leesbaar blijven. */
    private function fit(float $width, float $height, string $value, string $align = 'L', int|string $border = 0, bool $fill = false): void
    {
        $text = self::latin($value);
        $size = $this->FontSizePt;
        $available = $width - 2 * $this->cMargin;
        while ($this->GetStringWidth($text) > $available && $this->FontSizePt > 5) {
            $this->SetFontSize($this->FontSizePt - 0.25);
        }
        if ($this->GetStringWidth($text) > $available) {
            while ($text !== '' && $this->GetStringWidth($text.'...') > $available) {
                $text = substr($text, 0, -1);
            }
            $text .= '...';
        }
        $this->Cell($width, $height, $text, $border, 0, $align, $fill);
        $this->SetFontSize($size);
    }

    private function ensure(float $height): void
    {
        if ($this->GetY() + $height > self::BOTTOM) {
            $this->AddPage();
        }
    }

    public function Header(): void
    {
        if ($this->PageNo() === 1) {
            return;
        }
        $this->SetXY(self::LEFT, 10);
        $this->style('B', 9, self::RED);
        $this->Cell(100, 5, self::latin($this->settings['trade_name']));
        $this->style('', 8.5, self::GREY);
        $this->Cell(167, 5, self::latin(($this->data['kind'] === 'correctie' ? 'Correctierapportage ' : 'Maandrapportage ').$this->data['period_label'].'  |  '.$this->data['booking_reference']), 0, 1, 'R');
        $this->SetDrawColor(...self::RED);
        $this->Line(self::LEFT, 16, self::LEFT + self::WIDTH, 16);
        $this->SetY(19);
        if ($this->columns !== null) {
            $this->head($this->columns);
        }
    }

    public function Footer(): void
    {
        $this->SetY(-13);
        $this->style('', 7.5, [130, 130, 130]);
        $this->Cell(200, 4, self::latin($this->footerText));
        $this->Cell(67, 4, 'Pagina '.$this->PageNo().' van {nb}', 0, 0, 'R');
    }

    private function style(string $style, float $size, array $color): void
    {
        $this->SetFont('Arial', $style, $size);
        $this->SetTextColor(...$color);
    }

    private static function sum(array $lines): array
    {
        return [
            'excl' => array_sum(array_column($lines, 'excl')),
            'vat' => array_sum(array_column($lines, 'vat')),
            'incl' => array_sum(array_column($lines, 'incl')),
        ];
    }

    private static function date(?string $date): string
    {
        return $date === null ? '-' : CarbonImmutable::parse($date)->format('d-m-Y');
    }

    /** De kernfonts van FPDF kennen alleen windows-1252; daarin is 128 het euroteken. */
    private static function cents(int $cents): string
    {
        return '€ '.Money::plain($cents);
    }

    private static function latin(?string $value): string
    {
        $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string) $value);

        return $converted === false ? (string) mb_convert_encoding((string) $value, 'windows-1252', 'UTF-8') : $converted;
    }
}
