<?php

namespace Tests\Feature;

use App\Mail\QuotePdfReceived;
use App\Mail\QuoteProposal;
use App\Models\Order;
use App\Models\QuoteRequest;
use FPDF;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Telefonische aanvraag: de admin voert hem in, de klant uploadt de PDF, de
 * admin geeft hem vrij en pas daarna kan de klant betalen.
 */
class PhoneQuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function admin(): static
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => 'staff', 'admin_last_activity' => now()->getTimestamp()]);
    }

    private function formulier(array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Elke Jansen', 'customer_email' => 'elke@example.com', 'customer_phone' => '0612345678',
            'description' => 'Boekje 21 × 21 cm, 24 pagina\'s, geniet', 'pages' => 24, 'quantity' => 10, 'binding_type' => 'booklet', 'print_side' => 'single',
            'price_print' => '85,00', 'price_shipping' => '7,50', 'admin_message' => 'Zoals net besproken.',
        ], $overrides);
    }

    private function pdf(int $pages = 24, array $format = [210, 210]): UploadedFile
    {
        $pdf = new FPDF('P', 'mm', $format);
        for ($i = 0; $i < $pages; $i++) {
            $pdf->AddPage();
        }

        return UploadedFile::fake()->createWithContent('boekje.pdf', $pdf->Output('S'));
    }

    private function wachtend(array $overrides = []): QuoteRequest
    {
        $this->admin()->post(route('admin.quotes.store'), $this->formulier())->assertSessionHasNoErrors();
        $quote = QuoteRequest::latest('id')->firstOrFail();
        $quote->update($overrides);

        return $quote;
    }

    private function geupload(?UploadedFile $pdf = null): QuoteRequest
    {
        $quote = $this->wachtend();
        $this->post(route('quote.upload', $quote->token), ['pdf' => $pdf ?? $this->pdf()])->assertRedirect(route('quote.show', $quote->token));

        return $quote->refresh();
    }

    private function betaal(QuoteRequest $quote)
    {
        return $this->post(route('quote.pay', $quote->token), ['delivery_type' => 'pickup', 'email' => 'elke@example.com', 'street' => 'Dorpsstraat', 'number' => '1', 'postcode' => '2611 AB', 'city' => 'Delft']);
    }

    public function test_alles_vraagt_om_inloggen(): void
    {
        $quote = $this->wachtend();
        $this->flushSession();
        $this->get(route('admin.quotes.create'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.quotes.store'), $this->formulier())->assertRedirect(route('admin.login'));
        $this->post(route('admin.quotes.new-pdf', $quote), ['pdf_uitleg' => 'x'])->assertRedirect(route('admin.login'));
        $this->assertSame(1, QuoteRequest::count());
    }

    public function test_admin_voert_aanvraag_in_en_klant_krijgt_uploadlink(): void
    {
        $this->admin()->get(route('admin.quotes'))->assertSee(route('admin.quotes.create'));
        $this->admin()->get(route('admin.quotes.create'))->assertOk()->assertSee('Verstuur voorstel naar de klant');

        $quote = $this->wachtend();
        $this->assertTrue($quote->isAwaitingPdf());
        $this->assertFalse($quote->hasPdf());
        $this->assertFalse($quote->isPayable());
        $this->assertSame([8500, 750, 'double', 24], [$quote->price_print, $quote->price_shipping, $quote->print_side, $quote->quoted_pages]);

        Mail::assertSent(QuoteProposal::class, function ($mail) use ($quote) {
            $html = $mail->render();

            return $mail->hasTo('elke@example.com') && str_contains($html, 'Upload je PDF') && str_contains($html, $quote->url())
                && str_contains($html, '€ 92,50') && ! str_contains($html, 'Bekijk en betaal') && ! str_contains($html, '>Bestand<');
        });

        $this->admin()->get(route('admin.quotes'))->assertSee('Wacht op PDF')->assertSee('Nog geen PDF')->assertDontSee('<span class="quote-count">', false);
        $this->admin()->get(route('admin.quotes.show', $quote))->assertOk()->assertSee('Uploadlink van de klant')->assertDontSee('PDF bekijken');
        $this->admin()->get(route('admin.quotes.pdf', $quote))->assertNotFound();
    }

    public function test_foute_invoer_bewaart_en_verstuurt_niets(): void
    {
        foreach (['customer_name' => '', 'customer_email' => 'geen-adres', 'description' => '', 'pages' => 0, 'price_print' => '0,50'] as $veld => $waarde) {
            $this->admin()->from(route('admin.quotes.create'))->post(route('admin.quotes.store'), $this->formulier([$veld => $waarde]))->assertSessionHasErrors($veld);
        }
        $this->assertSame(0, QuoteRequest::count());
        Mail::assertNothingSent();
    }

    public function test_mislukte_mail_laat_geen_aanvraag_achter(): void
    {
        Mail::shouldReceive('to->send')->andThrow(new \RuntimeException('smtp'));
        $this->admin()->post(route('admin.quotes.store'), $this->formulier())->assertSessionHas('error')->assertSessionHasInput('customer_name');
        $this->assertSame(0, QuoteRequest::count());
    }

    public function test_klant_ziet_uitleg_en_kan_nog_niet_betalen(): void
    {
        $quote = $this->wachtend();
        $this->get(route('quote.show', $quote->token))->assertOk()
            ->assertSee('Zo gaat het verder')->assertSee('PDF uploaden')->assertSee('Je betaalt nu nog niets')->assertSee('Zoals net besproken.')
            ->assertDontSee('Bestellen en betalen met iDEAL');
        $this->betaal($quote)->assertRedirect(route('quote.show', $quote->token));
        $this->assertSame(0, Order::count());
    }

    public function test_upload_wacht_op_controle_en_beide_kanten_krijgen_bericht(): void
    {
        $quote = $this->geupload();
        $this->assertTrue($quote->isChecking());
        $this->assertTrue($quote->hasPdf());
        $this->assertSame(['boekje.pdf', 24, 210.0], [$quote->pdf_original_name, $quote->page_count, $quote->detected_width_mm]);

        Mail::assertSent(QuotePdfReceived::class, 2);
        Mail::assertSent(QuotePdfReceived::class, fn ($m) => $m->hasTo('elke@example.com') && $m->isCustomerCopy && str_contains($m->render(), 'Wat gebeurt er nu?') && ! str_contains($m->render(), '/admin/'));
        Mail::assertSent(QuotePdfReceived::class, fn ($m) => $m->hasTo('info@printmijnpdf.nl') && ! $m->isCustomerCopy && str_contains($m->render(), route('admin.quotes.show', $quote)));

        $this->get(route('quote.show', $quote->token))->assertSee('Je PDF is ontvangen')->assertSee('Je hebt nog niets betaald')->assertDontSee('iDEAL</button>', false);
        $this->betaal($quote);
        $this->assertSame(0, Order::count());

        $this->admin()->get(route('admin.quotes'))->assertSee('PDF controleren')->assertSee('<span class="quote-count">1</span>', false);
        $this->admin()->get(route('admin.quotes.show', $quote))->assertSee('PDF bekijken')->assertSee('PDF is goed, mail betaallink')->assertDontSee('Let op:');

        // Een tweede upload verandert niets meer
        $this->post(route('quote.upload', $quote->token), ['pdf' => $this->pdf(3)]);
        $this->assertSame(24, $quote->refresh()->page_count);
        $this->assertCount(1, Storage::disk('local')->files('pdfs/custom-format'));
    }

    public function test_verkeerd_of_ontbrekend_bestand_wordt_geweigerd(): void
    {
        $quote = $this->wachtend();
        // Een echt bestand: bij een nagemaakt bestand kijkt Laravel alleen naar de naam
        $tekst = tempnam(sys_get_temp_dir(), 'pmp');
        file_put_contents($tekst, 'gewone tekst');
        foreach ([[], ['pdf' => new UploadedFile($tekst, 'boekje.pdf', 'application/pdf', null, true)], ['pdf' => UploadedFile::fake()->create('groot.pdf', 102401, 'application/pdf')]] as $invoer) {
            $this->post(route('quote.upload', $quote->token), $invoer)->assertRedirect(route('quote.show', $quote->token))->assertSessionHasErrors('pdf');
        }
        unlink($tekst);
        $this->assertTrue($quote->refresh()->isAwaitingPdf());
        $this->assertSame([], Storage::disk('local')->files('pdfs/custom-format'));
        Mail::assertNotSent(QuotePdfReceived::class);
    }

    public function test_verlopen_of_gearchiveerd_neemt_geen_pdf_aan(): void
    {
        foreach ([['expires_at' => now()->subDay()], ['archived_at' => now()]] as $toestand) {
            $quote = $this->wachtend($toestand);
            $this->get(route('quote.show', $quote->token))->assertOk()->assertDontSee('PDF uploaden');
            $this->post(route('quote.upload', $quote->token), ['pdf' => $this->pdf()]);
            $this->assertTrue($quote->refresh()->isAwaitingPdf());
        }
        $this->post(route('quote.upload', str_repeat('x', 48)), ['pdf' => $this->pdf()])->assertNotFound();
        $this->assertSame([], Storage::disk('local')->files('pdfs/custom-format'));
    }

    public function test_mislukte_mail_na_upload_hindert_de_klant_niet(): void
    {
        $quote = $this->wachtend();
        Mail::shouldReceive('to->send')->twice()->andThrow(new \RuntimeException('smtp'));
        $this->post(route('quote.upload', $quote->token), ['pdf' => $this->pdf()])->assertRedirect(route('quote.show', $quote->token));
        $this->assertTrue($quote->refresh()->isChecking());
    }

    public function test_controle_na_afloop_van_de_termijn_verloopt_niet(): void
    {
        $quote = $this->geupload();
        $this->travel(20)->days();
        $this->assertSame('PDF controleren', $quote->status_label);
        $this->get(route('quote.show', $quote->token))->assertSee('Je PDF is ontvangen');
    }

    public function test_vrijgeven_stuurt_betaallink_en_daarna_kan_de_klant_betalen(): void
    {
        $quote = $this->geupload();
        $this->admin()->post(route('admin.quotes.propose', $quote), $this->formulier(['pdf_bekeken' => 1, 'admin_message' => '']))->assertSessionHas('success');
        $this->assertTrue($quote->refresh()->isPayable());
        Mail::assertSent(QuoteProposal::class, fn ($m) => $m->soort === QuoteProposal::PDF_GOEDGEKEURD
            && str_contains($m->envelope()->subject, 'goedgekeurd') && str_contains($m->render(), 'Bekijk en betaal') && str_contains($m->render(), 'boekje.pdf'));

        Http::fake(['api.mollie.com/*' => Http::response(['resource' => 'payment', 'id' => 'tr_Telefoon1', 'mode' => 'test', 'status' => 'open', 'amount' => ['value' => '85.00', 'currency' => 'EUR'],
            '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/telefoon', 'type' => 'text/html']]], 201)]);
        $this->get(route('quote.show', $quote->token))->assertSee('Bestellen en betalen met iDEAL');
        $this->betaal($quote)->assertRedirect('https://www.mollie.com/checkout/telefoon');
        $order = Order::sole();
        $this->assertSame([8500, 24, 10, 'boekje.pdf'], [$order->price_total, $order->page_count, $order->quantity, $order->pdf_original_name]);
        Storage::disk('local')->assertExists($order->pdf_path);
    }

    public function test_vrijgeven_kan_niet_zonder_de_pdf_te_hebben_gezien(): void
    {
        // De admin had het voorstel nog open staan toen de klant uploadde
        $quote = $this->geupload();
        $this->admin()->post(route('admin.quotes.propose', $quote), $this->formulier())->assertSessionHas('error');
        $this->assertTrue($quote->refresh()->isChecking());

        Storage::disk('local')->delete($quote->pdf_path);
        $this->admin()->post(route('admin.quotes.propose', $quote), $this->formulier(['pdf_bekeken' => 1]))->assertSessionHas('error');
        $this->assertTrue($quote->refresh()->isChecking());
    }

    public function test_voorstel_aanpassen_voor_de_upload_blijft_wachten_op_de_pdf(): void
    {
        $quote = $this->wachtend(['expires_at' => now()->subDay()]);
        $this->admin()->post(route('admin.quotes.propose', $quote), $this->formulier(['price_print' => '90']))->assertSessionHas('success');
        $quote->refresh();
        $this->assertTrue($quote->canUpload());
        $this->assertSame(9000, $quote->price_print);
        $this->assertFalse($quote->isPayable());
    }

    public function test_admin_ziet_afwijkend_aantal_paginas_en_vraagt_nieuwe_pdf(): void
    {
        $quote = $this->geupload($this->pdf(20));
        $oud = $quote->pdf_path;
        $this->admin()->get(route('admin.quotes.show', $quote))->assertSee('de PDF heeft 20 pagina', false)->assertSee('in je voorstel staan er 24');

        $url = route('admin.quotes.new-pdf', $quote);
        $this->admin()->post($url, ['pdf_uitleg' => ' '])->assertSessionHasErrors('pdf_uitleg');
        $this->admin()->post($url, ['pdf_uitleg' => 'Er missen 4 pagina\'s.'])->assertSessionHas('success');
        $quote->refresh();
        $this->assertTrue($quote->canUpload());
        Storage::disk('local')->assertMissing($oud);
        Mail::assertSent(QuoteProposal::class, fn ($m) => $m->soort === QuoteProposal::NIEUWE_PDF && str_contains($m->render(), 'Er missen 4 pagina') && str_contains($m->render(), 'Upload je PDF'));
        $this->get(route('quote.show', $quote->token))->assertSee('Er missen 4 pagina')->assertSee('PDF uploaden');

        // De uitleg over de foute PDF mag niet meegaan in de mail met de betaallink
        $this->post(route('quote.upload', $quote->token), ['pdf' => $this->pdf()]);
        $this->admin()->get(route('admin.quotes.show', $quote))->assertDontSee('Er missen 4 pagina');
        $this->admin()->post($url, ['pdf_uitleg' => 'x'])->assertSessionHas('success');
        $this->admin()->post($url, ['pdf_uitleg' => 'x'])->assertSessionHas('error');
    }
}
