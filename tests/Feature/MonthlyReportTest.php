<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\CreditNote;
use App\Models\ExactTrialImport;
use App\Models\FinancialReport;
use App\Models\Order;
use App\Models\SeparateBooking;
use App\Services\Accounting\Money;
use App\Services\Accounting\Period;
use App\Services\Accounting\ReportChecks;
use App\Services\Accounting\ReportException;
use App\Services\Accounting\ReportManager;
use App\Services\Accounting\ReportPdf;
use App\Services\Accounting\Xml\ExactXml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\OctoberBooks;
use Tests\TestCase;

/** Maandrapportage en Exact-export: de testscenario's uit de opdracht */
class MonthlyReportTest extends TestCase
{
    use OctoberBooks, RefreshDatabase;

    /** Zelfgemaakt minischema voor deze test. Dit is niet het schema van Exact. */
    private const XSD = <<<'XSD'
<?xml version="1.0"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">
  <xs:element name="eExact"><xs:complexType><xs:sequence>
    <xs:element name="GLEntries"><xs:complexType><xs:sequence>
      <xs:element name="GLEntry" maxOccurs="1"><xs:complexType><xs:sequence>
        <xs:any processContents="skip" maxOccurs="unbounded"/>
      </xs:sequence></xs:complexType></xs:element>
    </xs:sequence></xs:complexType></xs:element>
  </xs:sequence></xs:complexType></xs:element>
</xs:schema>
XSD;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-11-05 10:00:00');
        config(['mollie_fees.org_token' => null]);
        $this->period = Period::parse('2026-10');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------ hulpjes

    private function owner(): static
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_username' => 'eigenaar', 'admin_last_activity' => now()->getTimestamp()]);
    }

    private function preview(?Period $period = null): array
    {
        return ReportManager::preview($period ?? $this->period);
    }

    private function check(array $checks, string $id): array
    {
        foreach ($checks as $check) {
            if ($check['id'] === $id) {
                return $check;
            }
        }
        $this->fail("Controle {$id} ontbreekt.");
    }

    private function finalized(?Period $period = null): FinancialReport
    {
        $report = ReportManager::refresh($period ?? $this->period, 'eigenaar', true);
        $this->assertSame(FinancialReport::CHECKED, $report->status, json_encode(array_filter($report->checks, fn ($c) => $c['level'] === 'block')));

        return ReportManager::finalize($report, 'eigenaar');
    }

    /** Verzonnen technische gegevens; alleen om de export te kunnen testen. */
    private function exactReady(bool $trial = true, array $overrides = []): array
    {
        Storage::disk('local')->put('financial_reports/xsd/test.xsd', self::XSD);
        $data = array_merge(config('accounting.defaults'), [
            'exact_product' => 'Test', 'exact_administration' => '999', 'debtor_code' => '99999', 'mollie_settlement' => 'journal',
            'xml_format' => 'exact_globe_glentries', 'xsd_path' => 'financial_reports/xsd/test.xsd', 'xsd_hash' => hash('sha256', self::XSD), 'xsd_name' => 'test.xsd',
        ], $overrides);
        AccountingSetting::create(['effective_from' => '2024-01-01', 'data' => $data, 'created_by' => 'eigenaar']);
        if ($trial) {
            ExactTrialImport::create(['config_hash' => ExactTrialImport::hashFor($data), 'vat_amount_kept' => true, 'confirmed_by' => 'eigenaar']);
        }

        return $data;
    }

    private function amount(int $cents): object
    {
        return (object) ['currency' => 'EUR', 'value' => Money::toDecimal($cents)];
    }

    private function transaction(string $id, string $type, string $at, int $gross, int $fees = 0, array $context = []): object
    {
        return (object) [
            'id' => $id, 'type' => $type, 'createdAt' => $at,
            'initialAmount' => $this->amount($gross), 'deductions' => $this->amount($fees), 'resultAmount' => $this->amount($gross + $fees),
            'context' => (object) $context,
        ];
    }

    /** De mutaties die bij de bestellingen en creditnota's in de database horen */
    private function matchingTransactions(): array
    {
        $rows = [];
        foreach (Order::whereNotNull('paid_at')->get() as $order) {
            $rows[] = $this->transaction('baltr_'.$order->id, 'payment', $order->paid_at->toIso8601String(), $order->price_total, -35, ['paymentId' => $order->mollie_payment_id]);
        }
        foreach (CreditNote::with('order')->get() as $note) {
            $rows[] = $this->transaction('baltr_c'.$note->id, 'refund', $note->credit_date->setTime(13, 0)->toIso8601String(), -$note->amount_incl_btw, -25,
                ['paymentId' => $note->order->mollie_payment_id, 'refundId' => $note->mollie_refund_id]);
        }

        return $rows;
    }

    private function mollie(array $transactions, ?int $opening = null, ?int $closing = null): void
    {
        usort($transactions, fn ($a, $b) => strcmp($b->createdAt, $a->createdAt));
        $api = Mockery::mock(\Mollie\Api\MollieApiClient::class)->makePartial();
        $api->balanceTransactions = Mockery::mock();
        $api->balanceTransactions->shouldReceive('iteratorForPrimary')->andReturnUsing(fn () => new \ArrayIterator($transactions));
        $api->balanceReports = Mockery::mock();
        if ($opening === null) {
            $api->balanceReports->shouldReceive('getForPrimary')->andThrow(new \RuntimeException('geen recht', 403));
        } else {
            $side = fn (int $cents) => (object) ['amount' => $this->amount($cents)];
            $api->balanceReports->shouldReceive('getForPrimary')->andReturn((object) ['totals' => (object) [
                'pendingBalance' => (object) ['open' => $side(0), 'close' => $side(0)],
                'availableBalance' => (object) ['open' => $side($opening), 'close' => $side($closing)],
            ]]);
        }
        $api->invoices = Mockery::mock();
        $api->invoices->shouldReceive('page')->andThrow(new \RuntimeException('geen recht', 403));
        $this->app->instance('mollie.org_client', $api);
        config(['mollie_fees.org_token' => 'access_test']);
    }

    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $m);

        return implode("\n", array_map(fn ($s) => @gzuncompress($s) ?: $s, $m[1]));
    }

    private function render(array $preview): string
    {
        return ReportPdf::render($preview['data'], $preview['settings'], $preview['checks']);
    }

    // ------------------------------------------------------------ de cijfers

    public function test_oktober_2026_sluit_aan_op_de_opdracht(): void
    {
        $this->october();
        $data = $this->preview()['data'];

        $this->assertSame(['excl' => 50566, 'vat' => 10619, 'incl' => 61185], $data['totals']['sales']);
        $this->assertSame(['excl' => 3678, 'vat' => 772, 'incl' => 4450], $data['totals']['credits']);
        $this->assertSame(['excl' => 46888, 'vat' => 9847, 'incl' => 56735], $data['totals']['net']);
        $this->assertSame([18, 1, 1], [$data['totals']['orders'], $data['totals']['invoiced'], $data['totals']['credit_notes']]);
        $this->assertSame([655, 25, 56080], [$data['totals']['fees'], $data['totals']['fees_refunds'], $data['totals']['proceeds']]);
        $this->assertSame([['1301', 56735, 0], ['8200', 0, 46888], ['btw-code 7', 0, 9847]],
            array_map(fn ($line) => [$line['account'], $line['debit'], $line['credit']], $data['booking']['lines']));
        $this->assertSame('PMP-2026-10', $data['booking_reference']);
        $this->assertSame('2026-10-31', $data['booking_date']);
        $this->assertSame('Omzet PrintMijnPDF – oktober 2026', $data['description']);
    }

    public function test_een_cent_afronding_wordt_getoond_en_niet_aangepast(): void
    {
        $this->october();
        $preview = $this->preview();
        $rounding = $this->check($preview['checks'], 'rounding');

        $this->assertSame('warn', $rounding['level']);
        $this->assertStringContainsString('98,46; geregistreerd is € 98,47', $rounding['items'][0]);
        $this->assertSame(9847, $preview['data']['totals']['net']['vat']);
    }

    public function test_lege_maand_geeft_een_pdf_van_een_pagina_en_niets_te_boeken(): void
    {
        $preview = $this->preview();
        $pdf = $this->render($preview);

        $this->assertSame([], $preview['data']['booking']['lines']);
        $this->assertSame('block', $this->check($preview['checks'], 'nothing_to_book')['level']);
        $this->assertStringNotContainsString('(BESTELLINGEN) Tj', explode('FINANCI', $this->pdfText($pdf))[1]);
    }

    public function test_een_bestelling(): void
    {
        $this->bookedOrder('PMP-1', 1975, '2026-10-05 09:00:00');

        $this->assertSame(['excl' => 1632, 'vat' => 343, 'incl' => 1975], $this->preview()['data']['totals']['net']);
    }

    public function test_duizenden_bestellingen_met_herhaalde_kolomkoppen(): void
    {
        $this->bookedOrder('PMP-0', 1975, '2026-10-01 00:00:00');
        $row = collect(Order::first()->getAttributes())->except('id')->all();
        foreach (array_chunk(range(1, 2999), 100) as $chunk) {
            Order::insert(array_map(fn ($i) => array_merge($row, ['order_number' => "PMP-{$i}", 'mollie_payment_id' => "tr_{$i}"]), $chunk));
        }

        $preview = $this->preview();
        $text = $this->pdfText($this->render($preview));

        $this->assertSame(3000 * 1975, $preview['data']['totals']['net']['incl']);
        $this->assertSame(3000 * 1632, $preview['data']['totals']['net']['excl']);
        $pages = substr_count($text, '(Mollie-referentie) Tj');
        $this->assertGreaterThan(80, $pages);
        $this->assertStringContainsString('(3000 bestellingen) Tj', $text);
        $this->assertStringContainsString('(PMP-2999) Tj', $text);
    }

    public function test_volledige_gedeeltelijke_en_meerdere_terugbetalingen(): void
    {
        $this->bookedOrder('PMP-1', 2000, '2026-10-05 09:00:00');
        $this->bookedOrder('PMP-2', 3000, '2026-10-06 09:00:00');
        $this->credit('PMP-1', 'C-1', 2000, '2026-10-07');
        $this->credit('PMP-2', 'C-2', 500, '2026-10-08');
        $this->credit('PMP-2', 'C-3', 700, '2026-10-09');
        $data = $this->preview()['data'];

        $this->assertSame([3, 1, 2], [$data['totals']['credit_notes'], $data['totals']['full_refunds'], $data['totals']['partial_refunds']]);
        $this->assertSame(1800, $data['totals']['net']['incl']);
        $this->assertSame('Deels terugbetaald', $data['sales'][1]['payment_label']);
    }

    public function test_terugbetaling_uit_eerdere_maand_en_boekjaar_geeft_een_negatieve_maand(): void
    {
        $this->bookedOrder('PMP-1', 2420, '2025-12-30 09:00:00');
        $this->credit('PMP-1', 'C-1', 2420, '2026-10-02');
        $preview = $this->preview();
        $booking = $preview['data']['booking'];

        $this->assertSame(-2420, $preview['data']['totals']['net']['incl']);
        $this->assertTrue($preview['data']['credits'][0]['earlier_period']);
        // De kanten draaien om: omzet en btw debet, Mollie credit
        $this->assertSame([['1301', 0, 2420], ['8200', 2000, 0], ['btw-code 7', 420, 0]], array_map(fn ($l) => [$l['account'], $l['debit'], $l['credit']], $booking['lines']));
        $this->assertSame($booking['debit'], $booking['credit']);
        $this->assertStringContainsString("(\x80 -24,20) Tj", $this->pdfText($this->render($preview)));
        // De verkoop zelf hoort in het vorige boekjaar
        $this->assertSame(2420, $this->preview(Period::parse('2025-12'))['data']['totals']['net']['incl']);
    }

    public function test_maandgrens_loopt_op_nederlandse_tijd(): void
    {
        $this->bookedOrder('PMP-1', 1000, '2026-10-31 23:59:59');
        $this->bookedOrder('PMP-2', 1000, '2026-11-01 00:00:00');

        $this->assertSame(['PMP-1'], array_column($this->preview()['data']['sales'], 'number'));
    }

    public function test_wat_wel_en_niet_meetelt(): void
    {
        $this->bookedOrder('PMP-BETAALD', 1000, '2026-10-05 09:00:00');
        $this->bookedOrder('PMP-ANNULERING', 2000, '2026-10-05 09:00:00', ['status' => 'cancelled']);
        $this->bookedOrder('PMP-MISLUKT', 3000, '2026-10-05 09:00:00', ['status' => 'cancelled', 'paid_at' => null]);
        $this->bookedOrder('PMP-OPEN', 4000, '2026-10-05 09:00:00', ['status' => 'pending', 'paid_at' => null]);
        $this->bookedOrder('PMP-TEST', 5000, '2026-10-05 09:00:00', ['payment_mode' => 'test']);
        $preview = $this->preview();

        $this->assertEqualsCanonicalizing(['PMP-BETAALD', 'PMP-ANNULERING'], array_column($preview['data']['sales'], 'number'));
        $this->assertSame(1, $preview['data']['excluded_tests']);
        $this->assertSame(['PMP-ANNULERING'], $this->check($preview['checks'], 'cancelled_paid')['items']);
    }

    public function test_los_geboekte_factuur_alleen_uitgesloten_na_registratie(): void
    {
        $this->october();
        $this->owner()->post('/admin/financieel/maandrapportage/los-geboekt', ['order_number' => 'PMP-261027-VB16', 'exact_reference' => '26800099'])->assertSessionHas('success');
        $data = $this->preview()['data'];

        $this->assertSame(56735 - 1815, $data['totals']['net']['incl']);
        $this->assertSame(61185, $data['totals']['received']); // de ontvangst blijft bij Mollie
        $this->assertSame(17, $data['totals']['orders']);

        $this->owner()->post('/admin/financieel/maandrapportage/los-geboekt', ['order_number' => 'PMP-BESTAAT-NIET', 'exact_reference' => 'x'])->assertSessionHas('error');
        $this->owner()->delete('/admin/financieel/maandrapportage/los-geboekt/'.SeparateBooking::first()->id)->assertSessionHas('success');
        $this->assertSame(56735, $this->preview()['data']['totals']['net']['incl']);
    }

    // ------------------------------------------------------------ Mollie

    public function test_aansluiting_met_mollie_en_uitbetaling_in_de_volgende_maand(): void
    {
        $this->october();
        $rows = $this->matchingTransactions();
        $rows[] = $this->transaction('baltr_p1', 'outgoing-transfer', '2026-10-30T09:00:00+01:00', -20000, 0, ['settlementId' => 'stl_1']);
        $rows[] = $this->transaction('baltr_p2', 'outgoing-transfer', '2026-11-03T09:00:00+01:00', -25000, 0, ['settlementId' => 'stl_2']);
        $this->mollie($rows, 1000, 1000 + 56080 - 20000);

        $report = ReportManager::refresh($this->period, 'eigenaar', true);
        $mollie = $report->data['mollie'];

        $this->assertSame([61185, -4450, -655, -20000], [$mollie['payments'], $mollie['refunds'], $mollie['fees'], $mollie['payouts']]);
        $this->assertSame(0, $mollie['difference']);
        $this->assertCount(1, $mollie['payout_lines']); // die van november hoort niet in oktober
        $this->assertSame(FinancialReport::CHECKED, $report->status);
        $this->assertSame('ok', $this->check($report->checks, 'mollie_balance')['level']);

        // Nog een keer ophalen telt niets dubbel
        $this->assertSame(61185, ReportManager::refresh($this->period, 'eigenaar', true)->data['mollie']['payments']);
    }

    public function test_ontbrekende_mollie_gegevens_worden_nooit_nul(): void
    {
        $this->october();
        $this->mollie($this->matchingTransactions());
        $mollie = ReportManager::refresh($this->period, 'eigenaar', true)->data['mollie'];

        $this->assertNull($mollie['opening']);
        $this->assertNull($mollie['difference']);
        $this->assertStringContainsString('geen recht', $mollie['errors']['balance']);

        $this->bookedOrder('PMP-SEP', 1000, '2026-09-05 09:00:00', ['mollie_fee' => null]);
        $this->assertNull($this->preview(Period::parse('2026-09'))['data']['totals']['fees']);
        $this->assertStringContainsString('(niet beschikbaar) Tj', $this->pdfText($this->render($this->preview(Period::parse('2026-09')))));
    }

    public function test_dubbele_transactie_ontbrekende_creditnota_en_chargeback(): void
    {
        $order = $this->bookedOrder('PMP-1', 2000, '2026-10-05 09:00:00');
        $refunded = $this->bookedOrder('PMP-2', 3000, '2026-10-06 09:00:00');
        $rows = $this->matchingTransactions();
        $rows[] = $this->transaction('baltr_dubbel', 'payment', '2026-10-05T10:00:00+02:00', 2000, -39, ['paymentId' => $order->mollie_payment_id]);
        $rows[] = $this->transaction('baltr_cb', 'chargeback', '2026-10-20T10:00:00+02:00', -2000, 0, ['paymentId' => $order->mollie_payment_id, 'chargebackId' => 'chb_1']);
        $rows[] = $this->transaction('baltr_re', 'refund', '2026-10-21T10:00:00+02:00', -3000, -31, ['paymentId' => $refunded->mollie_payment_id, 'refundId' => 're_zonder']);
        $this->mollie($rows);
        $report = ReportManager::refresh($this->period, 'eigenaar', true);

        $this->assertSame(FinancialReport::CONCEPT, $report->status);
        $this->assertSame('block', $this->check($report->checks, 'duplicate_transactions')['level']);
        $this->assertSame('block', $this->check($report->checks, 'missing_credits')['level']);
        $this->assertSame('warn', $this->check($report->checks, 'chargebacks')['level']);
        $this->assertSame(-2000, $report->data['mollie']['chargebacks']);
        $this->assertSame(5000, $report->data['totals']['net']['incl']); // een chargeback verlaagt de omzet niet
    }

    public function test_een_mollie_betaling_bij_twee_bestellingen_blokkeert(): void
    {
        $this->bookedOrder('PMP-1', 2000, '2026-10-05 09:00:00', ['mollie_payment_id' => 'tr_zelfde']);
        $this->bookedOrder('PMP-2', 2000, '2026-10-05 09:00:00', ['mollie_payment_id' => 'tr_zelfde']);

        $this->assertSame('block', $this->check($this->preview()['checks'], 'duplicate_payments')['level']);
    }

    // ------------------------------------------------------------ versies

    public function test_lopende_maand_kan_niet_definitief(): void
    {
        $report = ReportManager::refresh(Period::parse('2026-11'), 'eigenaar', true);

        $this->assertSame(FinancialReport::CONCEPT, $report->status);
        $this->expectException(ReportException::class);
        ReportManager::finalize($report, 'eigenaar');
    }

    public function test_definitief_blijft_byte_voor_byte_gelijk_en_is_niet_te_wijzigen(): void
    {
        $this->october();
        $report = $this->finalized();
        $first = ReportManager::pdf($report, 'eigenaar');
        Carbon::setTestNow('2026-11-20 10:00:00');
        AccountingSetting::create(['effective_from' => '2024-01-01', 'data' => ['account_revenue' => '8999'], 'created_by' => 'eigenaar']);

        $this->assertSame($first, ReportManager::pdf($report->fresh(), 'eigenaar'));
        $this->assertSame('8200', $report->fresh()->settings['account_revenue']);
        try {
            $report->update(['data' => []]);
            $this->fail('Een definitieve rapportage mag niet te wijzigen zijn.');
        } catch (\LogicException) {
        }
        $this->expectException(\LogicException::class);
        $report->fresh()->delete();
    }

    public function test_wijziging_na_de_controle_houdt_definitief_maken_tegen(): void
    {
        $this->october();
        $report = ReportManager::refresh($this->period, 'eigenaar', true);
        $this->bookedOrder('PMP-LAAT', 1000, '2026-10-30 09:00:00');

        try {
            ReportManager::finalize($report, 'eigenaar');
            $this->fail('Had geweigerd moeten worden.');
        } catch (ReportException $e) {
            $this->assertStringContainsString('veranderd sinds de controle', $e->getMessage());
        }
        $this->assertSame(FinancialReport::CONCEPT, $report->fresh()->status);
    }

    public function test_correctie_bevat_alleen_het_verschil(): void
    {
        $this->october();
        $first = $this->finalized();
        $this->artisan('finance:detect-corrections')->expectsOutput('Geen correcties nodig.');

        $this->credit('PMP-261031-VB20', 'C-LAAT', 1000, '2026-10-31');
        $this->artisan('finance:detect-corrections')->expectsOutputToContain('oktober 2026');
        $this->assertSame('Correctie noodzakelijk', $first->fresh()->status_label);

        $correction = $this->finalized();
        $this->assertSame('PMP-2026-10-C1', $correction->booking_reference);
        $this->assertSame('PMP_Maandoverzicht_2026-10_correctie1.pdf', $correction->filename('pdf'));
        $this->assertSame(-1000, $correction->data['totals']['net']['incl']);
        $this->assertSame([], $correction->data['sales']);
        $this->assertSame('Gecorrigeerd', $first->fresh()->status_label);
        $this->assertSame(56735, $first->fresh()->data['totals']['net']['incl']);

        // Samen zijn ze gelijk aan de werkelijkheid, dus is er niets meer te corrigeren
        $this->expectExceptionMessage('Een correctie is niet nodig');
        ReportManager::refresh($this->period, 'eigenaar', true);
    }

    public function test_los_boeken_na_definitief_haalt_de_omzet_er_een_keer_uit(): void
    {
        $this->october();
        $this->finalized();
        SeparateBooking::create(['order_number' => 'PMP-261027-VB16', 'exact_reference' => 'x']);

        $this->assertSame(-1815, $this->finalized()->data['totals']['net']['incl']);
        $this->assertFalse(ReportManager::hasDifference($this->period));
    }

    public function test_verdwenen_bestelling_is_geen_terugbetaling(): void
    {
        $this->october();
        $this->finalized();
        Order::where('order_number', 'PMP-261002-VB01')->delete();

        $this->assertSame(['PMP-261002-VB01'], $this->preview()['data']['missing_orders']);
        $this->expectExceptionMessage('uit de database verdwenen: PMP-261002-VB01');
        ReportManager::refresh($this->period, 'eigenaar', true);
    }

    public function test_bestelling_in_definitieve_rapportage_is_niet_te_verwijderen(): void
    {
        $this->october();
        $this->finalized();
        $this->bookedOrder('PMP-NOV', 1000, '2026-11-02 09:00:00');

        $this->owner()->delete('/admin/orders/PMP-261002-VB01')->assertSessionHas('error');
        $this->owner()->post('/admin/orders/bulk-delete', ['order_numbers' => ['PMP-NOV', 'PMP-261002-VB01']])->assertSessionHas('error');
        $this->assertSame(19, Order::count());
        $this->owner()->delete('/admin/orders/PMP-NOV')->assertSessionHas('success');
        $this->assertSame(18, Order::count());
    }

    public function test_nieuw_boekjaar_begint_met_een_eigen_referentie(): void
    {
        Carbon::setTestNow('2027-02-01 06:00:00');
        $this->bookedOrder('PMP-DEC', 1000, '2026-12-31 23:00:00');
        $this->bookedOrder('PMP-JAN', 2000, '2027-01-01 01:00:00');
        $this->artisan('finance:monthly-draft')->assertSuccessful();

        $report = FinancialReport::sole();
        $this->assertSame(['PMP-2027-01', FinancialReport::CONCEPT, '2027-01-31'], [$report->booking_reference, $report->status, $report->booking_date->toDateString()]);
        $this->assertSame(2000, $report->data['totals']['net']['incl']);
        // Een tweede keer verandert niets
        $this->artisan('finance:monthly-draft')->assertSuccessful();
        $this->assertSame(1, FinancialReport::count());
    }

    // ------------------------------------------------------------ XML

    public function test_xml_is_geblokkeerd_zolang_gegevens_ontbreken_en_de_pdf_werkt_gewoon(): void
    {
        $this->october();
        $report = $this->finalized();
        $this->assertStringStartsWith('%PDF', ReportManager::pdf($report, 'eigenaar'));

        $this->expectExceptionMessage('Exact-instellingen');
        ReportManager::exportXml($report, 'eigenaar');
    }

    public function test_ontbrekende_rekening_en_btw_code_blokkeren(): void
    {
        $this->october();
        $this->exactReady(overrides: ['account_revenue' => '', 'vat_rates' => [['rate' => '21.00', 'code' => '', 'account' => '']]]);
        $checks = $this->preview()['checks'];

        $this->assertSame('block', $this->check($checks, 'vat_code')['level']);
        $this->assertContains('Grootboekrekening omzet', $this->check($checks, 'settings')['items']);
        $this->assertSame('ok', $this->check($checks, 'balance')['level']);
    }

    public function test_zonder_proefimport_alleen_een_proefbestand(): void
    {
        $this->october();
        $this->exactReady(trial: false);
        $report = $this->finalized();

        $this->owner()->post("/admin/financieel/maandrapportage/rapport/{$report->id}/xml")->assertRedirect()->assertSessionHas('error');
        $this->owner()->post('/admin/financieel/maandrapportage/2026-10/proefbestand')->assertOk()->assertDownload('PMP_Exact_2026-10_PROEF.xml');
        $this->assertNull($report->fresh()->xml_path);
    }

    public function test_xml_bevat_een_verkoopboeking_en_blijft_bij_herhaling_gelijk(): void
    {
        $this->october();
        $this->exactReady();
        $report = $this->finalized();
        $xml = ReportManager::exportXml($report, 'eigenaar');
        $entry = simplexml_load_string($xml)->GLEntries->GLEntry;

        $this->assertCount(1, $entry);
        $this->assertSame('567.35', (string) $entry->Amount->Value);
        $this->assertSame(['8200', '468.88', '7', '98.47'], [(string) $entry->FinEntryLine->GLAccount['code'], (string) $entry->FinEntryLine->Amount->Credit,
            (string) $entry->FinEntryLine->Amount->VAT['code'], (string) $entry->FinEntryLine->VATTransaction->VATAmount]);
        $this->assertSame('81', (string) $entry->Journal['code']);
        $this->assertSame('PMP-2026-10', (string) $entry->FinEntryLine->FinReferences->YourRef);
        $this->assertStringNotContainsString('Voorbeeldklant', $xml);
        $this->assertStringNotContainsString('4441', $xml); // Mollie-kosten horen niet in de boeking
        $this->assertStringNotContainsString('PMP-2610', $xml); // geen losse bestellingen

        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->assertSame($xml, ReportManager::exportXml($report->fresh(), 'eigenaar'));
        $this->assertSame('Geëxporteerd', $report->fresh()->status_label);

        $zip = ReportManager::zip($report->fresh(), 'eigenaar');
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->assertSame($zip, ReportManager::zip($report->fresh(), 'eigenaar'));
        $this->assertStringContainsString('PMP_Exact_2026-10.xml', $zip);
        $this->assertStringContainsString('PMP_Maandoverzicht_2026-10.pdf', $zip);
    }

    public function test_exact_online_volgt_de_opbouw_van_een_geexporteerde_boeking(): void
    {
        $this->october();
        $settings = $this->exactReady(overrides: ['xml_format' => 'exact_online_gltransactions']);
        $xml = ExactXml::format($settings)->build(ReportChecks::xmlInput($this->preview()['data']), $settings);
        $entry = simplexml_load_string($xml)->GLTransactions->GLTransaction;

        $this->assertCount(1, $entry);
        $this->assertSame(['20', '81'], [(string) $entry->TransactionType['number'], (string) $entry->Journal['code']]);
        $lines = [];
        $total = 0;
        foreach ($entry->GLTransactionLine as $line) {
            $lines[] = [(string) $line['line'], (string) $line->VATType, (string) $line->GLAccount['code'], (string) $line->Amount->Value, (string) $line->Amount->VAT['code']];
            $total += Money::fromDecimal((string) $line->Amount->Value);
            $this->assertSame(['2026', '10', '99999'], [(string) $line->FinYear['number'], (string) $line->FinPeriod['number'], (string) $line->Account['code']]);
        }
        $this->assertSame([['0', 'S', '1301', '567.35', ''], ['1', 'V', '8200', '-468.88', '7'], ['9999', 'A', '1821', '-98.47', '7']], $lines);
        $this->assertSame(0, $total);
        $this->assertSame(['0.2100', '-98.47'], [(string) $entry->GLTransactionLine[1]->ForeignAmount->VATPercentage, (string) $entry->GLTransactionLine[1]->ForeignAmount->VATAmount]);
        $this->assertStringNotContainsString('Voorbeeldklant', $xml);
    }

    public function test_exact_online_blokkeert_een_negatieve_maand_en_een_ontbrekende_btw_rekening(): void
    {
        $this->bookedOrder('PMP-1', 2420, '2026-09-30 09:00:00');
        $this->credit('PMP-1', 'C-1', 2420, '2026-10-02');
        $this->exactReady(overrides: ['xml_format' => 'exact_online_gltransactions']);
        $this->assertStringContainsString('met de hand', $this->check($this->preview()['checks'], 'format')['message']);

        $this->exactReady(overrides: ['xml_format' => 'exact_online_gltransactions', 'vat_rates' => [['rate' => '21.00', 'code' => '7', 'account' => '']]]);
        $this->assertStringContainsString('btw-rekening', $this->check($this->preview(Period::parse('2026-09'))['checks'], 'format')['message']);
    }

    public function test_gewijzigde_rekening_na_definitief_blokkeert_de_xml(): void
    {
        $this->october();
        $settings = $this->exactReady();
        $report = $this->finalized();
        AccountingSetting::create(['effective_from' => '2024-01-01', 'data' => ['account_revenue' => '8201'] + $settings]);

        $this->expectExceptionMessage('zou niet meer bij de PDF passen');
        ReportManager::exportXml($report, 'eigenaar');
    }

    public function test_te_vroeg_als_verwerkt_gemarkeerd_is_terug_te_draaien_zolang_er_geen_xml_is(): void
    {
        $this->october();
        $this->exactReady();
        $report = $this->finalized();
        $url = "/admin/financieel/maandrapportage/rapport/{$report->id}";
        $page = '/admin/financieel/maandrapportage?jaar=2026&maand=10';
        ReportManager::markProcessed($report, 'eigenaar');
        $data = $report->fresh()->data;

        $this->delete("{$url}/verwerkt")->assertRedirect(); // zonder inloggen gebeurt er niets
        $this->assertNotNull($report->fresh()->processed_at);

        $this->owner()->get($page)->assertSee('Staat toch nog niet in Exact');
        $this->owner()->delete("{$url}/verwerkt")->assertSessionHas('success');
        $this->assertSame([FinancialReport::FINAL, null, $data], [$report->fresh()->status, $report->fresh()->processed_at, $report->fresh()->data]);
        $this->assertDatabaseHas('financial_report_events', ['event' => 'verwerkt teruggedraaid']);

        $this->owner()->post("{$url}/xml")->assertOk()->assertDownload('PMP_Exact_2026-10.xml');
        $this->owner()->post("{$url}/verwerkt")->assertSessionHas('success');
        $this->owner()->get($page)->assertDontSee('Staat toch nog niet in Exact');
        $this->owner()->delete("{$url}/verwerkt")->assertSessionHas('error');
        $this->assertNotNull($report->fresh()->processed_at);
    }

    public function test_met_de_hand_verwerkt_blokkeert_een_latere_xml(): void
    {
        $this->october();
        $this->exactReady();
        $report = $this->finalized();
        ReportManager::markProcessed($report, 'eigenaar');

        $this->assertSame('Verwerkt in Exact', $report->fresh()->status_label);
        $this->expectExceptionMessage('dubbele boeking');
        ReportManager::exportXml($report, 'eigenaar');
    }

    public function test_ongeldige_xml_en_onveilig_schema_worden_geweigerd(): void
    {
        $settings = $this->exactReady();

        $this->assertNotSame([], ExactXml::validate('<eExact><Fout/></eExact>', $settings));
        $this->assertNotSame([], ExactXml::validate('<eExact>', $settings));
        $this->assertNotSame([], ExactXml::validate('<eExact/>', ['xsd_hash' => 'anders'] + $settings));
        $this->assertNotSame([], ExactXml::inspectSchema('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>'));
        $this->assertNotSame([], ExactXml::inspectSchema('<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:include schemaLocation="http://example.com/x.xsd"/></xs:schema>'));
        $this->assertSame([], ExactXml::inspectSchema(self::XSD));
    }

    public function test_beschadigd_archiefbestand_gaat_niet_de_deur_uit(): void
    {
        $this->october();
        $report = $this->finalized();
        Storage::disk('local')->put($report->pdf_path, 'iets anders');

        $this->expectExceptionMessage('ontbreekt of is gewijzigd');
        ReportManager::pdf($report, 'eigenaar');
    }

    // ------------------------------------------------------------ pagina's en toegang

    public function test_alleen_de_eigenaar_komt_erbij(): void
    {
        $this->october();
        $report = $this->finalized();
        $booking = SeparateBooking::create(['order_number' => 'PMP-1', 'exact_reference' => 'x']);
        $base = '/admin/financieel/maandrapportage';
        $requests = [
            ['get', $base], ['get', "{$base}/2026-10/pdf"], ['post', "{$base}/2026-10/controleren"], ['post', "{$base}/2026-10/proefbestand"],
            ['get', "{$base}/rapport/{$report->id}/pdf"], ['post', "{$base}/rapport/{$report->id}/xml"], ['post', "{$base}/rapport/{$report->id}/zip"],
            ['post', "{$base}/rapport/{$report->id}/definitief"], ['post', "{$base}/rapport/{$report->id}/verwerkt"], ['delete', "{$base}/rapport/{$report->id}/verwerkt"], ['post', "{$base}/los-geboekt"],
            ['delete', "{$base}/los-geboekt/{$booking->id}"], ['get', '/admin/financieel/boekhoudinstellingen'], ['post', '/admin/financieel/boekhoudinstellingen'],
            ['post', '/admin/financieel/boekhoudinstellingen/proefimport'],
        ];
        foreach ($requests as [$method, $url]) {
            $this->flushSession();
            $this->{$method}($url)->assertRedirect('/admin/login');
            $this->withSession(['admin_authenticated' => true, 'admin_role' => 'staff', 'admin_last_activity' => now()->getTimestamp()])
                ->{$method}($url)->assertRedirect('/admin/orders');
        }
        $this->assertNull($report->fresh()->processed_at);
        $this->assertModelExists($booking);
    }

    public function test_de_hele_weg_via_de_pagina(): void
    {
        $this->october();
        $base = '/admin/financieel/maandrapportage';

        $this->owner()->get($base)->assertOk()->assertSee('€ 567,35')->assertSee('Nog niet gemaakt'); // standaard de vorige maand
        $this->assertSame(0, FinancialReport::count()); // bekijken legt niets vast
        $this->owner()->get("{$base}/2026-10/pdf")->assertOk()->assertDownload('PMP_Maandoverzicht_2026-10.pdf');

        $this->owner()->post("{$base}/2026-10/controleren")->assertSessionHas('success');
        $report = FinancialReport::sole();
        $this->owner()->post("{$base}/rapport/{$report->id}/definitief")->assertSessionHas('success');
        $this->owner()->get("{$base}?jaar=2026&maand=10")->assertOk()->assertSee('Definitief sinds');
        $response = $this->owner()->post("{$base}/rapport/{$report->id}/zip")->assertOk()->assertDownload('PMP_Administratie_2026-10.zip');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('XML_ONTBREEKT.txt', $response->getContent());
        $this->owner()->post("{$base}/rapport/{$report->id}/verwerkt")->assertSessionHas('success');
        $this->owner()->get("{$base}?jaar=2026&maand=10")->assertOk()->assertSee('Verwerkt in Exact');
        $this->owner()->get("{$base}?jaar=2026&maand=9")->assertOk()->assertSee('Niets te boeken');
        $this->owner()->get("{$base}?jaar=1999&maand=77")->assertOk();
        $this->owner()->get("{$base}/2026-13/pdf")->assertNotFound();
    }

    public function test_correctie_via_de_pagina_met_boeking_in_de_huidige_maand(): void
    {
        $this->october();
        $this->finalized();
        $this->bookedOrder('PMP-LAAT', 1000, '2026-10-30 09:00:00');

        $this->owner()->get('/admin/financieel/maandrapportage')->assertOk()->assertSee('Correctie noodzakelijk');
        $this->owner()->post('/admin/financieel/maandrapportage/2026-10/controleren', ['boekingsdatum' => 'huidig'])->assertSessionHas('success');
        $draft = FinancialReport::where('version', 2)->sole();
        $this->assertSame('2026-11-30', $draft->booking_date->toDateString());
        $this->owner()->get('/admin/financieel/maandrapportage')->assertOk()->assertSee('PMP-2026-10-C1')->assertSee('€ 10,00');
        $this->assertStringContainsString('VERSCHIL IN BESTELLINGEN', $this->pdfText(ReportManager::pdf($draft, 'eigenaar')));
    }

    public function test_instellingen_opslaan_bewaart_elke_versie(): void
    {
        $url = '/admin/financieel/boekhoudinstellingen';
        $this->owner()->get($url)->assertOk()->assertSee('68331177')->assertSee('Nog geen schema');
        $form = array_merge(collect(config('accounting.defaults'))->except(['xsd_path', 'xsd_hash', 'xsd_name'])->all(), [
            'effective_from' => '2026-10-01', 'exact_product' => 'Test', 'debtor_code' => '99999', 'xml_format' => 'exact_globe_glentries',
            'vat_rates' => [['rate' => '21', 'code' => '7', 'account' => ''], ['rate' => '9,00', 'code' => '', 'account' => ''], ['rate' => '', 'code' => '', 'account' => '']],
            'xsd' => UploadedFile::fake()->createWithContent('schema.xsd', self::XSD),
        ]);
        $this->owner()->post($url, $form)->assertSessionHas('success');

        $october = AccountingSetting::forDate(Carbon::parse('2026-10-31'));
        $this->assertSame(['21.00', '9.00'], array_column($october['vat_rates'], 'rate'));
        $this->assertSame('schema.xsd', $october['xsd_name']);
        $this->assertSame('', AccountingSetting::forDate(Carbon::parse('2026-09-30'))['debtor_code']); // geldt nog niet

        $this->owner()->post($url, ['xsd' => UploadedFile::fake()->createWithContent('x.xsd', '<!DOCTYPE a><a/>')] + $form)->assertSessionHas('error');
        $this->owner()->post($url, ['account_revenue' => '<b>8200</b>'] + $form)->assertSessionHasErrors('account_revenue');
        $this->assertSame(1, AccountingSetting::count());

        // De proefimport geldt alleen met alle vinkjes, en alleen voor precies deze instellingen
        $this->owner()->post("{$url}/proefimport", ['omzet' => 1])->assertSessionHasErrors();
        $this->owner()->post("{$url}/proefimport", ['omzet' => 1, 'btw' => 1, 'mollie' => 1, 'posten' => 1])->assertSessionHas('success');
        $this->assertNotNull(ExactTrialImport::latestFor($october));
        $this->assertNull(ExactTrialImport::latestFor(['debtor_code' => 'anders'] + $october));
        $this->owner()->get($url)->assertOk()->assertSee('Bevestigd op');
    }

    public function test_geldrekenen_zonder_kommagetallen(): void
    {
        $this->assertSame([3678, 772], Money::splitInclusive(4450, '21.00'));
        for ($incl = 1; $incl <= 5000; $incl++) {
            $excl = (int) round($incl / 1.21);
            $this->assertSame([$excl, $incl - $excl], Money::splitInclusive($incl, '21.00')); // gelijk aan de facturen
        }
        $this->assertSame('-0.29', Money::toDecimal(-29));
        $this->assertSame(-29, Money::fromDecimal('-0.29'));
        $this->assertSame('− € 1.234,56', Money::euro(-123456));
        $this->assertSame('niet beschikbaar', Money::euro(null));
        $this->assertSame('ok', ReportChecks::result([]));
    }
}
