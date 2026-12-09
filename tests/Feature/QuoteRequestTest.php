<?php

namespace Tests\Feature;

use App\Mail\AdminOrderNotification;
use App\Mail\CustomFormatRequest;
use App\Mail\OrderConfirmation;
use App\Mail\PaymentFailed;
use App\Mail\QuoteProposal;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Services\BookletImpositionService;
use App\Services\InvoiceService;
use App\Services\PakbonService;
use FPDF;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Mollie\Api\MollieApiClient;
use Mollie\Laravel\Facades\Mollie;
use Tests\TestCase;

/**
 * Afwijkend formaat: aanvraag → prijsvoorstel in de admin → betalen via de link
 * → gewone order. Mollie wordt gefaket; er gaat geen verkeer naar buiten.
 */
class QuoteRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function pdf(int $pages, string|array $format): UploadedFile
    {
        $pdf = new FPDF('P', 'mm', $format);
        for ($i = 1; $i <= $pages; $i++) {
            $pdf->AddPage();
        }

        return UploadedFile::fake()->createWithContent('poster.pdf', $pdf->Output('S'));
    }

    private function aanvraag(array $overrides = [])
    {
        return $this->postJson('/api/contact/custom-format', array_merge([
            'name' => 'Elke Jansen',
            'email' => 'elke@example.com',
            'phone' => '0612345678',
            'pdf' => $this->pdf(3, [420, 594]), // A2: groter dan A3
            'quantity' => 5,
            'note' => "Graag op dik papier.\nDank!",
        ], $overrides));
    }

    /** Een nieuwe aanvraag, rechtstreeks in de database */
    private function aanvraagInDatabase(array $overrides = []): QuoteRequest
    {
        return $this->voorstel(array_merge([
            'status' => QuoteRequest::STATUS_NEW,
            'description' => null,
            'quoted_pages' => null,
            'quantity' => null,
            'binding_type' => null,
            'print_side' => null,
            'price_print' => null,
            'price_shipping' => null,
            'quoted_at' => null,
            'expires_at' => null,
        ], $overrides));
    }

    /** Een geldig ingevuld voorstelformulier voor de admin */
    private function voorstelFormulier(array $overrides = []): array
    {
        return array_merge([
            'description' => 'Poster A2, mat papier',
            'pages' => 3,
            'quantity' => 5,
            'binding_type' => 'loose',
            'print_side' => 'double',
            'price_print' => '45,50',
            'price_shipping' => '7,50',
        ], $overrides);
    }

    /** Een aanvraag waar al een prijsvoorstel op staat */
    private function voorstel(array $overrides = []): QuoteRequest
    {
        Storage::disk('local')->put('pdfs/custom-format/custom_test.pdf', $this->pdf(12, 'A4')->getContent());

        return QuoteRequest::create(array_merge([
            'status' => QuoteRequest::STATUS_QUOTED,
            'customer_name' => 'Elke Jansen',
            'customer_email' => 'elke@example.com',
            'customer_phone' => '0612345678',
            'pdf_original_name' => 'boekje.pdf',
            'pdf_path' => 'pdfs/custom-format/custom_test.pdf',
            'page_count' => 11,
            'detected_width_mm' => 210.3,
            'detected_height_mm' => 297.0,
            'description' => 'Boekje A4, 12 pagina\'s, geniet',
            'quoted_pages' => 12,
            'quantity' => 2,
            'binding_type' => 'booklet',
            'print_side' => 'double',
            'price_print' => 4550,
            'price_shipping' => 750,
            'quoted_at' => now(),
            'expires_at' => now()->addDays(14),
        ], $overrides));
    }

    private function fakeMollieCreate(): void
    {
        Http::fake(['api.mollie.com/*' => Http::response([
            'resource' => 'payment',
            'id' => 'tr_Maatwerk01',
            'mode' => 'test',
            'status' => 'open',
            'amount' => ['value' => '53.00', 'currency' => 'EUR'],
            '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/maatwerk', 'type' => 'text/html']],
        ], 201)]);
    }

    private function betaal(QuoteRequest $quote, array $overrides = [])
    {
        return $this->post(route('quote.pay', $quote->token), array_merge([
            'delivery_type' => 'shipping',
            'email' => 'elke@example.com',
            'street' => 'Dorpsstraat',
            'number' => '12',
            'postcode' => '2611 AB',
            'city' => 'Delft',
        ], $overrides));
    }

    // ---- Aanvraag ----

    public function test_aanvraag_wordt_vastgelegd_met_wat_de_site_zag(): void
    {
        $this->aanvraag()->assertOk()->assertJson(['success' => true]);

        $quote = QuoteRequest::sole();
        $this->assertSame(QuoteRequest::STATUS_NEW, $quote->status);
        $this->assertSame('elke@example.com', $quote->customer_email);
        $this->assertSame(5, $quote->requested_quantity);
        $this->assertSame("Graag op dik papier.\nDank!", $quote->customer_note);
        $this->assertSame(3, $quote->page_count);
        $this->assertEqualsWithDelta(420, $quote->detected_width_mm, 0.5);
        $this->assertEqualsWithDelta(594, $quote->detected_height_mm, 0.5);
        $this->assertStringContainsString('groter dan A3', $quote->rejection_reason);
        $this->assertMatchesRegularExpression('/^MW-\d{6}-[A-Z0-9]{4}$/', $quote->reference);
        $this->assertSame(48, strlen($quote->token));
        Storage::disk('local')->assertExists($quote->pdf_path);

        // Mail naar ons met de link naar de admin, kopie naar de klant
        Mail::assertSent(CustomFormatRequest::class, fn ($m) => ! $m->isCustomerCopy && $m->quote?->is($quote));
        Mail::assertSent(CustomFormatRequest::class, fn ($m) => $m->isCustomerCopy && $m->hasTo('elke@example.com'));
    }

    public function test_aanvraag_zonder_aantal_en_toelichting_werkt_ook(): void
    {
        $this->aanvraag(['quantity' => null, 'note' => null])->assertOk();

        $quote = QuoteRequest::sole();
        $this->assertNull($quote->requested_quantity);
        $this->assertNull($quote->customer_note);
    }

    public function test_ongeldig_aantal_wordt_geweigerd(): void
    {
        $this->aanvraag(['quantity' => 'veel'])->assertStatus(422)->assertJsonValidationErrors('quantity');
        $this->assertSame(0, QuoteRequest::count());
    }

    public function test_adminmail_toont_de_aanvraag_met_link(): void
    {
        $this->aanvraag()->assertOk();
        $quote = QuoteRequest::sole();

        $html = (new CustomFormatRequest('Elke Jansen', 'elke@example.com', '0612345678', quote: $quote))->render();

        $this->assertStringContainsString(route('admin.quotes.show', $quote), $html);
        $this->assertStringContainsString('Graag op dik papier.<br />', $html);
    }

    // ---- Admin ----

    public function test_admin_pagina_vraagt_om_inloggen(): void
    {
        $quote = $this->voorstel(['status' => QuoteRequest::STATUS_NEW]);

        $this->get(route('admin.quotes'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.quotes.show', $quote))->assertRedirect(route('admin.login'));
        $this->post(route('admin.quotes.propose', $quote))->assertRedirect(route('admin.login'));
        Mail::assertNothingSent();
    }

    public function test_admin_ziet_aanvragen_en_de_details(): void
    {
        $quote = $this->voorstel(['status' => QuoteRequest::STATUS_NEW, 'customer_note' => 'Op dik papier']);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.quotes'))
            ->assertOk()
            ->assertSee($quote->reference)
            ->assertSee('Prijs invullen');

        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.quotes.show', $quote))
            ->assertOk()
            ->assertSee('Op dik papier')
            ->assertSee('Verstuur prijsvoorstel');

        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.quotes.pdf', $quote))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_bestellingenoverzicht_telt_nieuwe_aanvragen(): void
    {
        $this->voorstel(['status' => QuoteRequest::STATUS_NEW]);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.orders'))
            ->assertOk()
            ->assertSee(route('admin.quotes'))
            ->assertSee('<span class="quote-count">1</span>', false);
    }

    public function test_admin_verstuurt_prijsvoorstel(): void
    {
        $quote = $this->voorstel(['status' => QuoteRequest::STATUS_NEW, 'price_print' => null, 'quoted_at' => null, 'expires_at' => null]);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.propose', $quote), [
                'description' => 'Poster A2, mat papier',
                'pages' => 3,
                'quantity' => 5,
                'binding_type' => 'booklet',
                'print_side' => 'single', // boekje wordt toch dubbelzijdig
                'price_print' => '€ 45,5',
                'price_shipping' => '7.50',
                'admin_message' => 'Tip: de witte rand valt weg bij het snijden.',
            ])
            ->assertRedirect(route('admin.quotes.show', $quote))
            ->assertSessionHas('success');

        $quote->refresh();
        $this->assertSame(QuoteRequest::STATUS_QUOTED, $quote->status);
        $this->assertSame(4550, $quote->price_print);
        $this->assertSame(750, $quote->price_shipping);
        $this->assertSame('double', $quote->print_side);
        $this->assertSame(5300, $quote->total('shipping'));
        $this->assertTrue($quote->expires_at->isSameDay(now()->addDays(14)));
        $this->assertTrue($quote->isPayable());

        Mail::assertSent(QuoteProposal::class, fn ($m) => $m->hasTo('elke@example.com') && $m->quote->is($quote));
    }

    public function test_prijsvoorstelmail_bevat_prijs_link_en_bericht(): void
    {
        $quote = $this->voorstel(['admin_message' => "Tip:\nde rand valt weg."]);

        $html = (new QuoteProposal($quote))->render();

        $this->assertStringContainsString($quote->url(), $html);
        $this->assertStringContainsString('€ 45,50', $html);
        $this->assertStringContainsString('€ 53,00', $html);
        $this->assertStringContainsString('Tip:<br />', $html);
        $this->assertStringContainsString(QuoteRequest::dutchDate($quote->expires_at), $html);
        $this->assertStringContainsString('Boekje A4, 12 pagina&#039;s, geniet', $html);
    }

    public function test_ongeldige_prijs_verstuurt_niets(): void
    {
        $quote = $this->voorstel(['status' => QuoteRequest::STATUS_NEW, 'price_print' => null]);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.propose', $quote), [
                'description' => 'Poster',
                'pages' => 1,
                'quantity' => 1,
                'binding_type' => 'loose',
                'print_side' => 'single',
                'price_print' => 'vijftig',
                'price_shipping' => '7,50',
            ])
            ->assertSessionHasErrors('price_print');

        $this->assertSame(QuoteRequest::STATUS_NEW, $quote->refresh()->status);
        Mail::assertNothingSent();
    }

    public function test_betaald_voorstel_is_niet_meer_te_wijzigen(): void
    {
        $quote = $this->voorstel(['status' => QuoteRequest::STATUS_PAID]);

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.propose', $quote), [
                'description' => 'Anders',
                'pages' => 1,
                'quantity' => 1,
                'binding_type' => 'loose',
                'print_side' => 'single',
                'price_print' => '1,00',
                'price_shipping' => '0',
            ])
            ->assertSessionHas('error');

        $this->assertSame(4550, $quote->refresh()->price_print);
        Mail::assertNothingSent();
    }

    // ---- Klant: betaalpagina ----

    public function test_klant_ziet_het_voorstel(): void
    {
        $quote = $this->voorstel();

        $this->get($quote->url())
            ->assertOk()
            ->assertSee('Boekje A4, 12 pagina&#039;s, geniet', false)
            ->assertSee('€ 45,50')
            ->assertSee('Bestellen en betalen met iDEAL')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_onbekende_of_korte_link_geeft_404(): void
    {
        $this->voorstel();

        $this->get('/maatwerk/' . str_repeat('a', 48))->assertNotFound();
        $this->get('/maatwerk/kort')->assertNotFound();
    }

    public function test_betalen_maakt_een_maatwerkorder_en_stuurt_naar_mollie(): void
    {
        $this->fakeMollieCreate();
        $quote = $this->voorstel();

        $this->betaal($quote)->assertRedirect('https://www.mollie.com/checkout/maatwerk');

        $order = Order::sole();
        $this->assertSame($quote->id, $order->quote_request_id);
        $this->assertTrue($order->isCustomQuote());
        $this->assertSame('pending', $order->status);
        $this->assertSame('tr_Maatwerk01', $order->mollie_payment_id);
        $this->assertSame("Boekje A4, 12 pagina's, geniet", $order->custom_description);
        $this->assertSame(12, $order->page_count);
        $this->assertSame(2, $order->quantity);
        $this->assertSame('booklet', $order->binding_type);
        $this->assertSame(0, $order->price_startup);
        $this->assertSame(4550, $order->price_pages);
        $this->assertSame(750, $order->price_shipping);
        $this->assertSame(5300, $order->price_total);
        $this->assertSame('2611AB', $order->address_postcode);
        $this->assertSame('A4', $order->format);
        $this->assertSame('210,3 × 297 mm (maatwerk)', $order->format_label);

        // Eigen kopie van de PDF, los van het bestand van de aanvraag
        $this->assertNotSame($quote->pdf_path, $order->pdf_path);
        Storage::disk('local')->assertExists($order->pdf_path);
        Storage::disk('local')->assertExists($quote->pdf_path);

        Http::assertSent(fn ($request) => $request['amount']['value'] === '53.00'
            && $request['metadata']['quote_reference'] === $quote->reference);

        // Het voorstel blijft open tot de betaling binnen is
        $this->assertSame(QuoteRequest::STATUS_QUOTED, $quote->refresh()->status);
    }

    public function test_afhalen_rekent_geen_verzendkosten(): void
    {
        $this->fakeMollieCreate();
        $quote = $this->voorstel();

        $this->betaal($quote, ['delivery_type' => 'pickup'])->assertRedirect();

        $order = Order::sole();
        $this->assertSame('pickup', $order->delivery_type);
        $this->assertSame(0, $order->price_shipping);
        $this->assertSame(4550, $order->price_total);
        Http::assertSent(fn ($request) => $request['amount']['value'] === '45.50');
    }

    public function test_adres_is_verplicht(): void
    {
        $quote = $this->voorstel();

        $this->betaal($quote, ['street' => '', 'postcode' => '12345'])
            ->assertSessionHasErrors(['street', 'postcode']);

        $this->assertSame(0, Order::count());
    }

    public function test_mislukte_start_bij_mollie_laat_geen_order_achter(): void
    {
        Http::fake(['api.mollie.com/*' => Http::response(['status' => 500, 'title' => 'Error', 'detail' => 'Stuk'], 500)]);
        $quote = $this->voorstel();

        $this->from($quote->url())->betaal($quote)
            ->assertRedirect($quote->url())
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(['pdfs/custom-format/custom_test.pdf'], Storage::disk('local')->allFiles('pdfs'));
    }

    public function test_verlopen_voorstel_kan_niet_meer_betaald_worden(): void
    {
        $quote = $this->voorstel(['expires_at' => now()->subDay()]);

        $this->get($quote->url())->assertOk()->assertSee('Dit voorstel is verlopen')->assertDontSee('Bestellen en betalen');
        $this->betaal($quote)->assertRedirect($quote->url());

        $this->assertSame(0, Order::count());
    }

    public function test_voorstel_dat_nog_niet_klaar_is_kan_niet_betaald_worden(): void
    {
        $quote = $this->voorstel(['status' => QuoteRequest::STATUS_NEW]);

        $this->get($quote->url())->assertOk()->assertSee('We zijn nog bezig');
        $this->betaal($quote)->assertRedirect($quote->url());

        $this->assertSame(0, Order::count());
    }

    // ---- Na betaling ----

    /** Mockt Mollie zodat payments->get() een betaling met deze status teruggeeft */
    private function mockMollie(int $orderId, string $status): void
    {
        $payment = Mockery::mock();
        $payment->metadata = (object) ['order_id' => $orderId];
        $payment->mode = 'test';
        $payment->shouldReceive('isPaid')->andReturn($status === 'paid');
        $payment->shouldReceive('isCanceled')->andReturn($status === 'canceled');
        $payment->shouldReceive('isExpired')->andReturn(false);
        $payment->shouldReceive('isFailed')->andReturn(false);
        $payment->shouldReceive('hasRefunds')->andReturn(false);
        $payment->shouldReceive('refunds')->andReturn([]);

        $endpoint = Mockery::mock();
        $endpoint->shouldReceive('get')->andReturn($payment);

        $api = Mockery::mock(MollieApiClient::class);
        $api->payments = $endpoint;

        Mollie::swap($api);
    }

    private function maatwerkOrder(QuoteRequest $quote, array $overrides = []): Order
    {
        Storage::disk('local')->put('pdfs/maatwerk.pdf', $this->pdf(12, 'A4')->getContent());

        return Order::create(array_merge([
            'order_number' => 'PMP-' . uniqid(),
            'quote_request_id' => $quote->id,
            'custom_description' => $quote->description,
            'mollie_payment_id' => 'tr_Maatwerk01',
            'status' => 'pending',
            'pdf_original_name' => 'boekje.pdf',
            'pdf_stored_name' => 'maatwerk.pdf',
            'pdf_path' => 'pdfs/maatwerk.pdf',
            'page_count' => 12,
            'blank_pages' => 0,
            'format' => 'A4',
            'trim_width_mm' => 210.3,
            'trim_height_mm' => 297.0,
            'binding_type' => 'booklet',
            'print_side' => 'double',
            'quantity' => 2,
            'price_startup' => 0,
            'price_pages' => 4550,
            'price_binding' => 0,
            'price_shipping' => 750,
            'price_discount' => 0,
            'price_total' => 5300,
            'customer_name' => 'Elke Jansen',
            'customer_email' => 'elke@example.com',
            'address_street' => 'Dorpsstraat',
            'address_number' => '12',
            'address_postcode' => '2611AB',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ], $overrides));
    }

    public function test_betaling_zet_voorstel_op_betaald_zonder_automatische_inslag(): void
    {
        $quote = $this->voorstel();
        $order = $this->maatwerkOrder($quote);
        $this->mockMollie($order->id, 'paid');

        $imposition = Mockery::mock(BookletImpositionService::class);
        $imposition->shouldNotReceive('createImposition');
        $this->app->instance(BookletImpositionService::class, $imposition);

        $this->post('/webhook/mollie', ['id' => 'tr_Maatwerk01'])->assertOk();

        $this->assertSame('paid', $order->refresh()->status);
        $quote->refresh();
        $this->assertTrue($quote->isPaid());
        $this->assertSame($order->id, $quote->order_id);
        $this->assertNotNull($quote->paid_at);

        Mail::assertSent(OrderConfirmation::class);
        Mail::assertSent(AdminOrderNotification::class);

        // Daarna is er niets meer te betalen
        $this->get($quote->url())->assertOk()->assertSee('Al betaald')->assertSee($order->order_number);
        $this->betaal($quote)->assertRedirect($quote->url());
        $this->assertSame(1, Order::count());
    }

    public function test_mails_factuur_en_pakbon_van_een_maatwerkorder(): void
    {
        $quote = $this->voorstel();
        $order = $this->maatwerkOrder($quote, ['status' => 'paid', 'paid_at' => now()]);

        $confirmation = (new OrderConfirmation($order))->render();
        $this->assertStringContainsString('210,3 × 297 mm (maatwerk)', $confirmation);
        $this->assertStringNotContainsString('Vóór 11:00', $confirmation);

        $admin = (new AdminOrderNotification($order))->render();
        $this->assertStringContainsString('Maatwerk: Boekje A4, 12 pagina&#039;s, geniet', $admin);
        $this->assertStringNotContainsString('Opstartkosten', $admin);

        $invoice = InvoiceService::createForOrder($order);
        $this->assertSame(5300, $invoice->amount_incl_btw);
        $this->assertSame(0, $invoice->startup_excl_btw);
        $this->assertSame(0, $invoice->binding_excl_btw);

        $this->assertNotEmpty(PakbonService::generate($order));
    }

    public function test_mislukte_betaling_wijst_terug_naar_het_voorstel(): void
    {
        $quote = $this->voorstel();
        $order = $this->maatwerkOrder($quote, ['status' => 'cancelled']);

        $mail = new PaymentFailed($order);
        $this->assertSame($quote->url(), $mail->retryUrl);
        $this->assertStringContainsString('terug bij je prijsvoorstel', $mail->render());

        $this->assertSame(QuoteRequest::STATUS_QUOTED, $quote->refresh()->status);
    }

    public function test_gewone_order_merkt_niets_van_maatwerk(): void
    {
        $quote = $this->voorstel();
        $order = $this->maatwerkOrder($quote, ['quote_request_id' => null, 'custom_description' => null, 'trim_width_mm' => null, 'trim_height_mm' => null]);

        $this->assertFalse($order->isCustomQuote());
        $this->assertSame('A4', $order->format_label);
        $this->assertSame(url('/'), (new PaymentFailed($order))->retryUrl);
    }
    // --- Archiveren ---------------------------------------------------------

    public function test_archiveren_haalt_de_aanvraag_uit_de_lijst(): void
    {
        $quote = $this->voorstel();

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.archive', $quote))
            ->assertRedirect(route('admin.quotes'));

        $this->assertNotNull($quote->fresh()->archived_at);

        // Niet op de referentie toetsen: die staat ook in de melding boven de lijst
        $lijst = $this->withSession(['admin_authenticated' => true])->get(route('admin.quotes'));
        $lijst->assertOk()->assertDontSee($quote->customer_email);

        $archief = $this->withSession(['admin_authenticated' => true])->get(route('admin.quotes', ['archief' => 1]));
        $archief->assertOk()->assertSee($quote->reference);

        // Op de detailpagina niets meer aanbieden wat niet meer kan
        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.quotes.show', $quote))
            ->assertOk()
            ->assertSee('Gearchiveerd')
            ->assertDontSee('Betaallink van de klant')
            ->assertDontSee('Geldig tot en met')
            ->assertDontSee('PDF bekijken')
            ->assertSee('Terug in de lijst zetten');
    }

    public function test_archiveren_verwijdert_de_ingestuurde_pdf(): void
    {
        $quote = $this->voorstel();
        $this->assertTrue(Storage::disk('local')->exists($quote->pdf_path));

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.archive', $quote));

        $this->assertFalse(Storage::disk('local')->exists($quote->pdf_path));
    }

    public function test_gearchiveerd_voorstel_kan_de_klant_niet_meer_betalen(): void
    {
        $quote = $this->voorstel();
        $this->withSession(['admin_authenticated' => true])->post(route('admin.quotes.archive', $quote));

        // Rechtstreeks op de regel toetsen: anders slaagt deze test ook als de
        // betaling alleen strandt doordat de PDF bij het archiveren verdween
        $this->assertFalse($quote->fresh()->isPayable());

        $this->get(route('quote.show', $quote->token))
            ->assertOk()
            ->assertSee('Dit voorstel is niet meer beschikbaar')
            ->assertDontSee('Bestellen en betalen met iDEAL');

        $this->betaal($quote->fresh())->assertRedirect(route('quote.show', $quote->token));

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_gearchiveerde_aanvraag_krijgt_geen_prijsvoorstel(): void
    {
        Mail::fake();
        $quote = $this->aanvraagInDatabase();
        $this->withSession(['admin_authenticated' => true])->post(route('admin.quotes.archive', $quote));

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.propose', $quote), $this->voorstelFormulier())
            ->assertSessionHas('error');

        Mail::assertNotSent(QuoteProposal::class);
        $this->assertSame(QuoteRequest::STATUS_NEW, $quote->fresh()->status);
    }

    public function test_terughalen_zet_de_aanvraag_weer_in_de_lijst(): void
    {
        $quote = $this->voorstel();
        $this->withSession(['admin_authenticated' => true])->post(route('admin.quotes.archive', $quote));

        $this->withSession(['admin_authenticated' => true])
            ->post(route('admin.quotes.unarchive', $quote))
            ->assertRedirect(route('admin.quotes.show', $quote));

        $this->assertNull($quote->fresh()->archived_at);

        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.quotes'))
            ->assertOk()
            ->assertSee($quote->reference);
    }

    public function test_archiveren_vraagt_om_inloggen(): void
    {
        $quote = $this->voorstel();

        $this->post(route('admin.quotes.archive', $quote))->assertRedirect(route('admin.login'));

        $this->assertNull($quote->fresh()->archived_at);
    }

    public function test_nieuwe_aanvragen_tellen_het_archief_niet_mee(): void
    {
        $een = $this->aanvraagInDatabase();
        $twee = $this->aanvraagInDatabase();

        $this->withSession(['admin_authenticated' => true])->post(route('admin.quotes.archive', $een));

        $this->withSession(['admin_authenticated' => true])
            ->get(route('admin.quotes'))
            ->assertOk()
            ->assertSee('1 nieuw');
    }
}
