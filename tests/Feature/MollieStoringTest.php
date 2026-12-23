<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Order;
use App\Services\CreditNoteService;
use App\Services\MollieFeeService;
use FPDF;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetPaginatedBalanceTransactionRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Types\RefundStatus;
use Mollie\Laravel\Facades\Mollie;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Twee breuken die de upgrade naar mollie-api-php v4 opleverde en die de rest
 * van de suite niet zag, omdat de webhooktests Mollie volledig wegmocken.
 *
 * 1. ApiException was vóór v4 de wortel van alle SDK-fouten. Sindsdien vallen
 *    een time-out en een storing bij Mollie erbuiten, dus ving de bestelstroom
 *    die niet meer op en kreeg de klant een kale 500.
 * 2. $refund->status is sinds v4 een enum. Een strikte vergelijking met
 *    strings matchte daardoor nooit meer, waardoor een terugbetaling geen
 *    creditnota opleverde en de omzet stil te hoog bleef.
 */
class MollieStoringTest extends TestCase
{
    use RefreshDatabase;

    private function pdf(int $pages = 4): UploadedFile
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        for ($i = 1; $i <= $pages; $i++) {
            $pdf->AddPage();
        }

        return UploadedFile::fake()->createWithContent('document.pdf', $pdf->Output('S'));
    }

    private function bestel()
    {
        return $this->postJson('/api/order', [
            'pdf' => $this->pdf(),
            'page_count' => 4,
            'format' => 'A4',
            'binding_type' => 'booklet',
            'print_side' => 'double',
            'quantity' => 1,
            'delivery_type' => 'shipping',
            'name' => 'Jan Jansen',
            'email' => 'jan@example.com',
            'street' => 'Dorpsstraat',
            'number' => '12',
            'postcode' => '1234AB',
            'city' => 'Delft',
            'no_bleed_accepted' => '1',
        ]);
    }

    private function order(string $nummer, string $paymentId): Order
    {
        return Order::create([
            'order_number' => $nummer,
            'mollie_payment_id' => $paymentId,
            'status' => 'paid',
            'pdf_original_name' => 'document.pdf',
            'pdf_stored_name' => 'stored.pdf',
            'pdf_path' => 'pdfs/stored.pdf',
            'page_count' => 20,
            'format' => 'A4',
            'binding_type' => 'loose',
            'print_side' => 'double',
            'quantity' => 1,
            'price_startup' => 1000,
            'price_pages' => 300,
            'price_binding' => 0,
            'price_shipping' => 675,
            'price_total' => 1975,
            'customer_name' => 'Jan Jansen',
            'customer_email' => 'jan@example.com',
            'address_street' => 'Dorpsstraat',
            'address_number' => '12',
            'address_postcode' => '1234AB',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ]);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function storingen(): array
    {
        return [
            'storing bij Mollie' => [503, 'Service Unavailable'],
            'time-out' => [408, 'Request Timeout'],
            'te veel verzoeken' => [429, 'Too Many Requests'],
            'onverwachte serverfout' => [500, 'Internal Server Error'],
        ];
    }

    #[DataProvider('storingen')]
    public function test_storing_bij_mollie_geeft_de_klant_een_nette_melding(int $code, string $titel): void
    {
        Storage::fake('local');

        // Een volledig Mollie-foutlichaam. Met alleen status en title struikelt
        // de SDK zelf over het ontbrekende detail-veld en komt er een
        // ErrorException uit in plaats van een SDK-fout; dan toetst deze test
        // de SDK en niet onze afhandeling.
        Http::fake([
            'api.mollie.com/*' => Http::response([
                'status' => $code,
                'title' => $titel,
                'detail' => 'Er ging iets mis bij Mollie',
                '_links' => ['documentation' => ['href' => 'https://docs.mollie.com/', 'type' => 'text/html']],
            ], $code),
        ]);

        $antwoord = $this->bestel();

        $antwoord->assertStatus(500);
        $antwoord->assertJson(['success' => false]);

        // Scherper dan "er staat een nette melding": het vangnet eronder vangt
        // elke Exception af en geeft ook een nette melding, dus op "Probeer het
        // opnieuw" alleen zou deze test ook slagen met de oude, te smalle
        // vangst. Deze melding hoort alleen bij de Mollie-tak.
        $this->assertStringContainsString(
            'Betaling kon niet worden gestart',
            $antwoord->json('message') ?? '',
            "bij HTTP {$code} viel de fout buiten de Mollie-vangst",
        );
    }

    public function test_terugbetaling_met_enum_status_levert_een_creditnota(): void
    {
        Storage::fake('local');

        $order = $this->order('PMP-REFUND01', 'tr_Refund01');

        Http::fake([
            'api.mollie.com/v2/payments/tr_Refund01/refunds*' => Http::response([
                'count' => 1,
                '_embedded' => [
                    'refunds' => [[
                        'resource' => 'refund',
                        'id' => 're_Refund01',
                        'amount' => ['value' => '5.00', 'currency' => 'EUR'],
                        'status' => 'refunded',
                        'createdAt' => '2026-12-23T10:00:00+00:00',
                        'description' => 'Deels terug',
                        'paymentId' => 'tr_Refund01',
                    ]],
                ],
                '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/payments/tr_Refund01/refunds', 'type' => 'application/hal+json']],
            ], 200),
            'api.mollie.com/*' => Http::response([
                'resource' => 'payment',
                'id' => 'tr_Refund01',
                'mode' => 'test',
                'createdAt' => '2026-12-23T09:00:00+00:00',
                'amount' => ['value' => '19.75', 'currency' => 'EUR'],
                'description' => 'PrintMijnPDF - PMP-REFUND01',
                'metadata' => ['order_id' => $order->id],
                'status' => 'paid',
                'paidAt' => '2026-12-23T09:05:00+00:00',
                'profileId' => 'pfl_test',
                'sequenceType' => 'oneoff',
                '_links' => [
                    'self' => ['href' => 'https://api.mollie.com/v2/payments/tr_Refund01', 'type' => 'application/hal+json'],
                    'refunds' => ['href' => 'https://api.mollie.com/v2/payments/tr_Refund01/refunds', 'type' => 'application/hal+json'],
                ],
            ], 200),
        ]);

        // Door de echte SDK-hydratie heen, dus met een RefundStatus-enum in
        // plaats van de string die de webhooktests mocken.
        $payment = Mollie::api()->payments->get('tr_Refund01');
        $refund = $payment->refunds()->first();

        $this->assertInstanceOf(
            RefundStatus::class,
            $refund->status,
            'als dit weer een string is, is de SDK teruggedraaid en mag de omzetting weg',
        );

        $gemaakt = CreditNoteService::syncRefunds($order, $payment);

        $this->assertCount(1, $gemaakt, 'een teruggestorte betaling hoort een creditnota op te leveren');
        $this->assertSame(500, CreditNote::where('mollie_refund_id', 're_Refund01')->value('amount_incl_btw'));
    }

    public function test_kosten_uit_een_echte_balance_transaction_komen_op_de_order(): void
    {
        Storage::fake('local');

        $order = $this->order('PMP-FEE01', 'tr_Fee01');

        // De bestaande kostentest mockt de hele client weg, net als de
        // webhooktests bij de terugbetalingen deden. Daar verborg dat een echte
        // breuk, dus deze gaat wel door de hydratie van de SDK heen.
        //
        // Http::fake() helpt hier niet: MollieFeeService::client() bouwt een
        // eigen MollieApiClient met het organisatietoken en gaat dus buiten
        // Laravels HTTP-client om. Zonder de fake van de SDK zelf zou deze test
        // het echte api.mollie.com bellen.
        $client = MollieApiClient::fake([
            GetPaginatedBalanceTransactionRequest::class => MockResponse::ok([
                'count' => 1,
                '_embedded' => [
                    'balance_transactions' => [[
                        'resource' => 'balance_transaction',
                        'id' => 'baltr_Fee01',
                        'type' => 'payment',
                        'resultAmount' => ['value' => '19.46', 'currency' => 'EUR'],
                        'initialAmount' => ['value' => '19.75', 'currency' => 'EUR'],
                        'deductions' => ['value' => '-0.29', 'currency' => 'EUR'],
                        'createdAt' => '2026-12-23T10:00:00+00:00',
                        'context' => ['paymentId' => 'tr_Fee01'],
                    ]],
                ],
                '_links' => ['self' => ['href' => 'https://api.mollie.com/v2/balances/primary/transactions', 'type' => 'application/hal+json']],
            ], 'balance_transactions'),
        ]);

        $transactie = $client->balanceTransactions->iteratorForPrimary(['limit' => 250])->first();

        $this->assertSame('payment', $transactie->type, 'op type draait de match tussen transactie en order');
        $this->assertSame('tr_Fee01', $transactie->context->paymentId ?? null);

        $this->assertTrue(MollieFeeService::apply($order, $transactie));

        $order->refresh();
        $this->assertSame(29, $order->mollie_fee, 'de ingehouden kosten horen 29 cent te zijn');
        $this->assertSame(1946, $order->mollie_net_received);
        $this->assertSame('baltr_Fee01', $order->mollie_balance_transaction_id);
    }

    public function test_geannuleerde_terugbetaling_levert_geen_creditnota(): void
    {
        Storage::fake('local');

        $payment = (object) ['status' => 'paid'];

        // Mollie kan een queued terugbetaling nog annuleren; die mag nooit
        // geboekt worden. Enum of string, de uitkomst hoort gelijk te zijn.
        foreach ([RefundStatus::Canceled, 'canceled'] as $status) {
            $payment = new class($status)
            {
                public function __construct(public $status) {}

                public function hasRefunds(): bool
                {
                    return true;
                }

                public function refunds(): array
                {
                    return [(object) [
                        'id' => 're_Canceled01',
                        'status' => $this->status,
                        'amount' => (object) ['value' => '5.00', 'currency' => 'EUR'],
                        'createdAt' => '2026-12-23T10:00:00+00:00',
                        'description' => null,
                    ]];
                }
            };

            $order = $this->order('PMP-CANCEL'.uniqid(), 'tr_Cancel01');

            $this->assertCount(0, CreditNoteService::syncRefunds($order, $payment));
        }
    }
}
