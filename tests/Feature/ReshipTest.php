<?php

namespace Tests\Feature;

use App\Mail\OrderReadyForPickup;
use App\Mail\OrderShipped;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Services\PakbonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Herdruk, vervanging of nalevering: extra zending met eigen label, mail en pakbon */
class ReshipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['postnl.api_key' => 'test-sleutel', 'postnl.sandbox' => true]);
    }

    private function order(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'PMP-'.strtoupper(uniqid()),
            'status' => 'paid',
            'pdf_original_name' => 'document.pdf',
            'pdf_stored_name' => 'stored.pdf',
            'pdf_path' => 'pdfs/stored.pdf',
            'page_count' => 8,
            'format' => 'A4',
            'binding_type' => 'booklet',
            'print_side' => 'double',
            'quantity' => 1,
            'price_startup' => 1000,
            'price_pages' => 80,
            'price_binding' => 0,
            'price_shipping' => 750,
            'price_total' => 1830,
            'customer_name' => 'Roxanne Planken',
            'customer_email' => 'roxanne@example.com',
            'address_street' => 'Dorpsstraat',
            'address_number' => '12',
            'address_postcode' => '1234 ab',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ], $overrides));
    }

    private function admin()
    {
        return $this->withSession(['admin_authenticated' => true]);
    }

    private function shipped(array $overrides = []): Order
    {
        Mail::fake();
        $order = $this->order($overrides);
        $this->admin()->post("/admin/orders/{$order->order_number}/ship", array_filter([
            'status' => 'shipped',
            'track_trace' => ($overrides['delivery_type'] ?? 'shipping') === 'pickup' ? null : '3SEERSTE1',
            'pickup' => ($overrides['delivery_type'] ?? 'shipping') === 'pickup' ? 1 : null,
        ]));

        return $order->fresh();
    }

    private function fakePostNL(string $barcode): void
    {
        Http::fake(['https://api-sandbox.postnl.nl/shipment/v2_2/label*' => Http::response([
            'ResponseShipments' => [[
                'Barcode' => $barcode,
                'Labels' => [['Labeltype' => 'Label', 'Content' => base64_encode('%PDF-1.4 label '.$barcode)]],
            ]],
        ])]);
    }

    /** Label gemaakt maar niet bevestigd: de rij waarschuwt tot de verzending bevestigd is */
    public function test_label_zonder_bevestiging_geeft_melding_in_de_rij(): void
    {
        Mail::fake();
        $order = $this->order();
        $this->fakePostNL('3SNIETBEVESTIGD');

        $this->admin()->postJson("/admin/orders/{$order->order_number}/label", ['product' => 'pakket'])->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        Mail::assertNothingSent();
        $this->admin()->get('/admin/orders')->assertSee('Label gemaakt, niet bevestigd');

        $this->admin()->post("/admin/orders/{$order->order_number}/ship", ['status' => 'shipped']);

        $this->assertSame('3SNIETBEVESTIGD', $order->fresh()->track_trace);
        $this->admin()->get('/admin/orders')->assertDontSee('Label gemaakt, niet bevestigd');
    }

    public function test_herdruklabel_zonder_bevestiging_geeft_melding_in_de_rij(): void
    {
        $order = $this->shipped();
        $this->admin()->get('/admin/orders')->assertDontSee('Label gemaakt, niet bevestigd');
        $this->fakePostNL('3SHERDRUKOPEN');

        $this->admin()->postJson("/admin/orders/{$order->order_number}/reship/label", ['product' => 'pakket'])->assertOk();
        $this->admin()->get('/admin/orders')->assertSee('Label gemaakt, niet bevestigd');

        $this->admin()->post("/admin/orders/{$order->order_number}/reship", ['reason' => 'herdruk']);
        $this->admin()->get('/admin/orders')->assertDontSee('Label gemaakt, niet bevestigd');
    }

    public function test_eerste_verzending_legt_zending_1_vast(): void
    {
        $order = $this->shipped();

        $shipment = $order->shipments()->sole();
        $this->assertSame(1, $shipment->sequence);
        $this->assertSame('3SEERSTE1', $shipment->track_trace);
        $this->assertNotNull($shipment->shipped_at);
    }

    public function test_herdruk_met_label_mailt_klant_met_bericht_en_nieuwe_code(): void
    {
        $order = $this->shipped();
        $this->fakePostNL('3SHERDRUK2');

        $this->admin()->postJson("/admin/orders/{$order->order_number}/reship/label", ['product' => 'pakket'])
            ->assertOk()
            ->assertJson(['barcode' => '3SHERDRUK2', 'label_url' => route('admin.order.shipment.label', [$order->order_number, 2])]);

        // Alleen de mail van de eerste levering: niets nieuws tot de verzending bevestigd is
        Mail::assertSentCount(1);

        $this->admin()->post("/admin/orders/{$order->order_number}/reship", [
            'reason' => 'herdruk',
            'customer_message' => "Sorry voor de vlekken.\nHierbij een nieuwe druk.",
        ])->assertSessionHas('success', "{$order->order_number}: zending 2 vastgelegd, Verzendmail verstuurd naar roxanne@example.com.");

        $shipment = $order->shipments()->where('sequence', 2)->sole();
        $this->assertSame('3SHERDRUK2', $shipment->track_trace);
        $this->assertSame('herdruk', $shipment->reason);
        $this->assertNotNull($shipment->shipped_at);
        Storage::disk('local')->assertExists($shipment->postnl_label_path);

        // De order zelf blijft van de eerste levering: omzet en tellers veranderen niet
        $fresh = $order->fresh();
        $this->assertSame('3SEERSTE1', $fresh->track_trace);
        $this->assertSame('shipped', $fresh->status);

        Mail::assertSent(OrderShipped::class, function (OrderShipped $mail) {
            $html = $mail->render();

            return $mail->hasTo('roxanne@example.com')
                && str_contains($mail->envelope()->subject, 'Tweede zending onderweg')
                && str_contains($html, 'Sorry voor de vlekken.<br />')
                && str_contains($html, '3SHERDRUK2')
                && str_contains($html, 'Herdruk (klacht)')
                && !str_contains($html, '3SEERSTE1');
        });
    }

    public function test_herdruk_geeft_geen_reviewverzoek_eerste_levering_wel(): void
    {
        $order = $this->shipped();
        $first = $order->shipments()->sole();
        $second = $order->shipments()->create([
            'sequence' => 2, 'delivery_type' => 'shipping', 'reason' => 'vervanging', 'shipped_at' => now(),
        ]);

        $withReview = (new OrderShipped($order))->render();
        $withoutReview = (new OrderShipped($order, $second))->render();

        $this->assertStringContainsString('Schrijf een review op Google', $withReview);
        $this->assertStringNotContainsString('Schrijf een review op Google', $withoutReview, 'De herdrukmail mag geen reviewblok hebben');
        $this->assertStringContainsString('Volg je pakket', (new OrderShipped($order, $first))->render());
    }

    public function test_zonder_code_geen_leeg_track_trace_blok(): void
    {
        $order = $this->order(['status' => 'shipped', 'shipped_at' => now()]);

        $html = (new OrderShipped($order))->render();

        $this->assertStringNotContainsString('Volg je pakket', $html);
        $this->assertStringNotContainsString('Track & Trace code</p>', $html);
    }

    public function test_derde_zending_na_tweede(): void
    {
        $order = $this->shipped();

        foreach (['nalevering', 'onderlevering'] as $reason) {
            $this->admin()->post("/admin/orders/{$order->order_number}/reship", ['reason' => $reason, 'track_trace' => '3SHAND'.$reason])
                ->assertSessionHas('success');
        }

        $this->assertSame([1, 2, 3], $order->shipments()->pluck('sequence')->all());
        $third = $order->shipments()->where('sequence', 3)->sole();
        $this->assertSame('Zending 3 – nalevering vanwege onderlevering', $third->title);
        $this->assertSame('3SHANDonderlevering', $third->track_trace);
        Mail::assertSent(OrderShipped::class, fn ($m) => str_contains($m->envelope()->subject, 'Derde zending'));
    }

    public function test_anders_vraagt_een_bericht(): void
    {
        $order = $this->shipped();

        $this->admin()->post("/admin/orders/{$order->order_number}/reship", ['reason' => 'anders', 'customer_message' => ''])
            ->assertSessionHasErrors('customer_message');

        $this->assertSame(1, $order->shipments()->count());
    }

    public function test_alleen_na_verzending(): void
    {
        Mail::fake();
        $order = $this->order();

        $this->admin()->post("/admin/orders/{$order->order_number}/reship", ['reason' => 'herdruk'])
            ->assertSessionHas('error');
        $this->admin()->postJson("/admin/orders/{$order->order_number}/reship/label", ['product' => 'pakket'])
            ->assertStatus(422);

        Mail::assertNothingSent();
        $this->assertSame(0, $order->shipments()->count());
    }

    public function test_afhalen_opnieuw_stuurt_afhaalmail_met_bericht(): void
    {
        $order = $this->shipped(['delivery_type' => 'pickup', 'price_shipping' => 0]);

        $this->admin()->post("/admin/orders/{$order->order_number}/reship", [
            'reason' => 'onderlevering',
            'customer_message' => 'De laatste 5 exemplaren liggen klaar.',
        ])->assertSessionHas('success', "{$order->order_number}: zending 2 vastgelegd, Afhaalmail verstuurd naar roxanne@example.com.");

        Mail::assertSent(OrderReadyForPickup::class, function (OrderReadyForPickup $mail) {
            return str_contains($mail->envelope()->subject, 'Tweede levering ligt klaar')
                && str_contains($mail->render(), 'De laatste 5 exemplaren liggen klaar.');
        });
        $this->assertNull($order->shipments()->where('sequence', 2)->sole()->track_trace);
    }

    public function test_eerder_verzonden_order_zonder_zending_krijgt_zending_2(): void
    {
        Mail::fake();
        $order = $this->order(['status' => 'shipped', 'shipped_at' => now()->subDays(3), 'track_trace' => '3SOUD']);

        $this->admin()->post("/admin/orders/{$order->order_number}/reship", ['reason' => 'herdruk'])
            ->assertSessionHas('success');

        $this->assertSame([1, 2], $order->shipments()->pluck('sequence')->all());
        $this->assertSame('3SOUD', $order->shipments()->where('sequence', 1)->sole()->track_trace);
    }

    public function test_pakbon_per_zending(): void
    {
        $order = $this->shipped();
        $order->shipments()->create([
            'sequence' => 2, 'delivery_type' => 'shipping', 'reason' => 'herdruk',
            'track_trace' => '3SHERDRUK2', 'shipped_at' => now(),
        ]);

        $this->admin()->get("/admin/orders/{$order->order_number}/pakbon?zending=2")
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="'.PakbonService::filename($order, $order->shipments()->where('sequence', 2)->sole()).'"');
        $this->assertStringContainsString('_zending2.pdf', PakbonService::filename($order, $order->shipments()->where('sequence', 2)->sole()));

        $this->admin()->get("/admin/orders/{$order->order_number}/pakbon?zending=9")->assertNotFound();
    }

    public function test_status_verzonden_linkt_naar_postnl_met_laatste_code(): void
    {
        $order = $this->shipped();
        $order->shipments()->create([
            'sequence' => 2, 'delivery_type' => 'shipping', 'reason' => 'herdruk',
            'track_trace' => '3SHERDRUK2', 'shipped_at' => now(),
        ]);

        $html = $this->admin()->get('/admin/orders')->assertOk()->getContent();

        $this->assertStringContainsString('href="https://postnl.nl/tracktrace/?B=3SHERDRUK2&amp;P=1234AB&amp;D=NL&amp;T=C"', $html);
        $this->assertStringContainsString('Zending 2 – herdruk', $html);
        $this->assertStringContainsString('Opnieuw verzenden', $html);
    }

    public function test_archiveren_verwijdert_labels_van_alle_zendingen(): void
    {
        $order = $this->shipped();
        $this->fakePostNL('3SHERDRUK2');
        $this->admin()->postJson("/admin/orders/{$order->order_number}/reship/label", ['product' => 'pakket'])->assertOk();
        $path = $order->shipments()->where('sequence', 2)->sole()->postnl_label_path;
        Storage::disk('local')->assertExists($path);

        $this->admin()->post('/admin/orders/bulk-archive', ['order_numbers' => [$order->order_number]]);

        Storage::disk('local')->assertMissing($path);
        $this->assertNull($order->shipments()->where('sequence', 2)->sole()->postnl_label_path);
    }

    public function test_opruimtaak_archiveert_de_bestelling(): void
    {
        $old = $this->shipped();
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $alreadyCleaned = $this->order(['status' => 'shipped', 'shipped_at' => now()->subDays(9), 'pdf_path' => null]);
        $alreadyCleaned->forceFill(['created_at' => now()->subDays(10)])->save();
        $recent = $this->shipped();
        $unshipped = $this->order();
        $unshipped->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->artisan('pdfs:cleanup', ['--days' => 7])->assertSuccessful();

        $this->assertNotNull($old->fresh()->archived_at);
        $this->assertNull($old->fresh()->pdf_path);
        $this->assertNotNull($alreadyCleaned->fresh()->archived_at);
        $this->assertNull($recent->fresh()->archived_at);
        $this->assertNull($unshipped->fresh()->archived_at, 'Nog niet verzonden: blijft in de werklijst');
    }

    public function test_redenen_hebben_onderlevering(): void
    {
        $this->assertArrayHasKey('onderlevering', OrderShipment::REASONS);
        $this->assertSame('Vanwege onderlevering', OrderShipment::REASONS['onderlevering']['label']);
    }
}
