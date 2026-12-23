<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\QuoteRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** De bestellijst: filters, zoeken, bladeren en het zijpaneel */
class AdminOrdersTest extends TestCase
{
    use RefreshDatabase;

    private int $volgnummer = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
    }

    private function order(array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'order_number' => sprintf('PMP-261223-%04d', ++$this->volgnummer),
            'status' => 'paid',
            'pdf_original_name' => 'document.pdf',
            'pdf_stored_name' => 'document.pdf',
            'pdf_path' => 'pdfs/document.pdf',
            'page_count' => 8,
            'format' => 'A4',
            'binding_type' => 'loose',
            'print_side' => 'single',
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
            'address_postcode' => '1234AB',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ], $overrides));

        return $order;
    }

    private function lijst(array $vraag = [], string $rol = 'staff'): TestResponse
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => $rol, 'admin_last_activity' => now()->getTimestamp()])
            ->get('/admin/orders?'.http_build_query($vraag));
    }

    /** De bestelnummers in de tabel, over alle pagina's */
    private function nummers(array $vraag = []): array
    {
        $nummers = [];
        $pagina = 1;
        do {
            $html = $this->lijst($vraag + ['page' => $pagina])->assertOk()->getContent();
            preg_match_all('/data-rij="([^"]+)"/', $html, $treffers);
            array_push($nummers, ...$treffers[1]);
            $pagina++;
        } while (str_contains($html, 'rel="next"'));
        sort($nummers);

        return $nummers;
    }

    /** Elke situatie die in precies één of meer filters hoort */
    private function vulLijst(): void
    {
        foreach (range(1, 23) as $i) {
            $this->order(['delivery_type' => 'shipping']); // meer dan een pagina
        }
        $this->order(['delivery_type' => 'pickup']);
        $this->order(['delivery_type' => 'pickup']);
        $this->order(['status' => 'pending']);
        $this->order(['status' => 'processing']);
        $this->order(['status' => 'cancelled']);
        $this->order(['status' => 'shipped', 'shipped_at' => now()->startOfDay()]);
        $this->order(['status' => 'shipped', 'shipped_at' => now(), 'delivery_type' => 'pickup']);
        $this->order(['status' => 'shipped', 'shipped_at' => now()->subDay()]);
        $this->order(['status' => 'shipped', 'shipped_at' => now(), 'archived_at' => now()]);
        $this->order(['status' => 'paid', 'archived_at' => now()]);
    }

    public static function filters(): array
    {
        return [
            'alle' => ['alle', 31],
            'printen' => ['printen', 25],
            'afhalen' => ['afhalen', 2],
            'verzenden' => ['verzenden', 23],
            'vandaag' => ['vandaag', 2],
            'archief' => ['archief', 2],
        ];
    }

    #[DataProvider('filters')]
    public function test_teller_van_elk_filter_is_gelijk_aan_de_lijst(string $filter, int $aantal): void
    {
        $this->vulLijst();

        $this->lijst()->assertSee(AdminController::FILTERS[$filter]." ({$aantal})");
        $this->assertCount($aantal, $this->nummers(['filter' => $filter]));
    }

    public function test_elk_filter_in_de_balk_heeft_een_test(): void
    {
        $this->assertSame(array_keys(AdminController::FILTERS), array_keys(self::filters()));
    }

    public function test_onbekend_filter_toont_alle_actieve_en_de_oude_archieflink_werkt(): void
    {
        $actief = $this->order();
        $archief = $this->order(['archived_at' => now()]);

        foreach ([['filter' => 'onzin'], ['filter' => ['x']], ['filter' => ''], []] as $vraag) {
            $this->assertSame([$actief->order_number], $this->nummers($vraag));
        }
        $this->assertSame([$archief->order_number], $this->nummers(['archief' => 1]));
        $this->lijst(['archief' => 1])->assertSee('Terugzetten');
    }

    public function test_zoeken_op_naam_mail_bestand_en_bestelnummer(): void
    {
        $gezocht = $this->order(['customer_name' => 'Joris Hoekstra', 'customer_email' => 'post@voorbeeld.nl', 'pdf_original_name' => 'scriptie_100%.pdf']);
        $this->order();

        foreach (['hoekstra', 'post@voor', 'SCRIPTIE', $gezocht->order_number, '  Joris  ', '_100%', '%'] as $term) {
            $this->assertSame([$gezocht->order_number], $this->nummers(['zoek' => $term]), $term);
        }
        $this->assertCount(2, $this->nummers(['zoek' => '']));
        $this->assertCount(2, $this->nummers(['zoek' => ['x']]));
    }

    public function test_zoeken_blijft_binnen_het_filter_en_bij_het_bladeren(): void
    {
        foreach (range(1, 22) as $i) {
            $this->order(['customer_name' => 'Tekenclub & Co']);
        }
        $this->order(['customer_name' => 'Tekenclub & Co', 'delivery_type' => 'pickup']);
        $this->order(['customer_name' => 'Tekenclub & Co', 'archived_at' => now()]);
        $this->order();

        $vraag = ['filter' => 'verzenden', 'zoek' => 'club & co'];
        $this->lijst($vraag)
            ->assertSee('22 gevonden')
            ->assertSee('filter=verzenden&amp;zoek=club%20%26%20co&amp;page=2', false);
        $this->assertCount(22, $this->nummers($vraag));
        $this->assertCount(1, $this->nummers(['filter' => 'archief', 'zoek' => 'tekenclub']));
    }

    public function test_niets_gevonden_wijst_naar_alle_bestellingen(): void
    {
        $this->order();

        foreach ([['zoek' => 'bestaat niet'], ['filter' => 'vandaag']] as $vraag) {
            $this->lijst($vraag)->assertOk()
                ->assertSee('Niets gevonden')
                ->assertSee('<a href="'.route('admin.orders').'"><strong>Toon alle bestellingen</strong></a>', false);
        }
    }

    public function test_zoekterm_wordt_als_tekst_getoond(): void
    {
        $this->order(['customer_name' => '<script>x</script>']);

        $this->lijst(['zoek' => '<script>x'])->assertOk()->assertDontSee('<script>x', false);
    }

    public function test_lege_laatste_pagina_springt_terug_en_houdt_de_melding(): void
    {
        $this->order();

        $this->withSession(['admin_authenticated' => true])->withSession(['success' => 'Gelukt', '_flash' => ['new' => [], 'old' => ['success']]])
            ->get('/admin/orders?filter=printen&page=2')
            ->assertRedirect('/admin/orders?filter=printen&page=1')
            ->assertSessionHas('success', 'Gelukt');
    }

    public function test_paneel_laadt_facturen_vooraf(): void
    {
        $vragen = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->lijst(rol: 'owner')->assertOk();

            return count(DB::getQueryLog());
        };
        $maak = function (): void {
            $order = $this->order(['status' => 'shipped', 'shipped_at' => now(), 'mollie_payment_id' => uniqid('tr_'), 'mollie_fee' => 39]);
            $order->recordFirstShipment(false);
            Invoice::create([
                'order_id' => $order->id, 'invoice_number' => 'PMF-'.$order->order_number, 'invoice_date' => now(),
                'amount_excl_btw' => 1512, 'amount_btw' => 318, 'amount_incl_btw' => 1830, 'btw_percentage' => 21,
                'startup_excl_btw' => 826, 'pages_excl_btw' => 66, 'binding_excl_btw' => 0, 'shipping_excl_btw' => 620,
                'company_name' => 'PrintMijnPDF', 'company_address' => 'Exportweg 11', 'company_postcode' => '2645ED', 'company_city' => 'Delfgauw',
                'kvk_number' => '1', 'btw_id' => '1', 'customer_name' => 'Roxanne Planken', 'customer_email' => 'roxanne@example.com', 'customer_address' => 'Dorpsstraat 12',
            ]);
        };

        $maak();
        $een = $vragen();
        foreach (range(1, 9) as $i) {
            $maak();
        }
        $this->assertSame($een, $vragen(), 'Meer bestellingen mogen niet meer databasevragen geven');
        $this->lijst()->assertSee('Factuur mailen')->assertDontSee('Factuur aanmaken');
    }

    public function test_personeel_ziet_nergens_mollie_kosten(): void
    {
        $this->order(['mollie_payment_id' => 'tr_1', 'mollie_fee' => 39]);
        $this->order(['mollie_payment_id' => 'tr_2']);

        $this->assertStringNotContainsStringIgnoringCase('mollie', $this->lijst()->getContent());
        $this->lijst(rol: 'owner')->assertSee('Mollie − € 0,39')->assertSee('Mollie-kosten volgen');
    }

    public function test_knoppen_verschijnen_onder_dezelfde_voorwaarden(): void
    {
        $paneel = function (array $overrides): string {
            Order::query()->delete();
            $order = $this->order($overrides);
            $html = $this->lijst($order->archived_at ? ['filter' => 'archief'] : [])->assertOk()->getContent();
            $this->assertSame(1, preg_match('#<article data-paneel="'.$order->order_number.'".*?</article>#s', $html));

            return $html;
        };

        $betaald = $paneel([]);
        $this->assertStringContainsString('data-ship=', $betaald);
        $this->assertStringContainsString('/imposed', $betaald);
        $this->assertStringContainsString('Factuur aanmaken', $betaald);
        $this->assertStringNotContainsString('data-reship=', $betaald);

        $afhalen = $paneel(['delivery_type' => 'pickup']);
        $this->assertStringNotContainsString('data-ship=', $afhalen);
        $this->assertMatchesRegularExpression('#<form id="(afhaal-[^"]+)".*name="pickup" value="1".*form="\1"|form="(afhaal-[^"]+)".*<form id="\2".*name="pickup" value="1"#s', $afhalen);

        $wacht = $paneel(['status' => 'pending']);
        foreach (['/imposed', 'Factuur aanmaken', 'data-ship=', 'data-reship='] as $weg) {
            $this->assertStringNotContainsString($weg, $wacht);
        }

        $klaar = $paneel(['status' => 'shipped', 'shipped_at' => now(), 'delivery_type' => 'pickup']);
        $this->assertStringContainsString('class="status shipped">Klaar voor afhalen', $klaar);
        $this->assertStringContainsString('data-reship=', $klaar);

        $archief = $paneel(['archived_at' => now(), 'pdf_path' => null]);
        $this->assertStringNotContainsString('data-ship=', $archief);
        $this->assertStringNotContainsString('/pdf"', $archief);
        $this->assertStringContainsString('/admin/orders/bulk-unarchive', $archief);
    }

    public function test_terugbetaling_staat_in_de_lijst_en_bovenaan_het_paneel(): void
    {
        $gewoon = $this->order();
        $volledig = $this->order(['delivery_type' => 'pickup']);
        $deels = $this->order(['status' => 'shipped', 'shipped_at' => now()]);
        foreach ([[$volledig, 1830], [$deels, 500]] as [$order, $bedrag]) {
            CreditNote::create([
                'order_id' => $order->id,
                'credit_number' => 'C-'.$order->order_number,
                'mollie_refund_id' => 're_'.$order->id,
                'credit_date' => '2026-12-23',
                'amount_excl_btw' => $bedrag,
                'amount_btw' => 0,
                'amount_incl_btw' => $bedrag,
            ]);
        }

        // Ook personeel moet dit zien, zonder een bestelling te openen
        $html = $this->lijst()->assertOk()->getContent();
        $deel = function (string $patroon) use ($html): string {
            $this->assertSame(1, preg_match($patroon, $html, $treffer));

            return preg_replace('/\s+/', ' ', strip_tags($treffer[0]));
        };
        $rij = fn (Order $order) => $deel('#<tr data-rij="'.$order->order_number.'".*?</tr>#s');
        $paneel = fn (Order $order) => $deel('#<article data-paneel="'.$order->order_number.'".*?</article>#s');
        $vraag = 'Controleer eerst of deze bestelling nog gemaakt moet worden.';

        $this->assertStringContainsString('Volledig terugbetaald € 18,30', $rij($volledig));
        $this->assertStringContainsString('Deels terugbetaald € 5,00', $rij($deels));
        $this->assertStringNotContainsString('terugbetaald', $rij($gewoon));

        $this->assertStringContainsString('Volledig terugbetaald: € 18,30', $paneel($volledig));
        $this->assertStringContainsString($vraag, $paneel($volledig));
        $this->assertStringContainsString('Deels terugbetaald: € 5,00', $paneel($deels));
        $this->assertStringNotContainsString($vraag, $paneel($deels)); // al verzonden
        $this->assertStringNotContainsString('terugbetaald', $paneel($gewoon));
    }

    public function test_kop_heeft_logo_naar_bestellingen_teller_en_wie_er_is_ingelogd(): void
    {
        QuoteRequest::create(['customer_name' => 'Atelier', 'customer_email' => 'a@example.com', 'requested_quantity' => 1, 'pdf_original_name' => 'x.pdf', 'pdf_path' => 'x.pdf', 'page_count' => 1, 'status' => 'new']);

        foreach (['/admin/orders', '/admin/aanvragen', '/admin/back-up', '/admin/financieel'] as $pad) {
            $html = $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_username' => 'elco-test', 'admin_last_activity' => now()->getTimestamp()])
                ->get($pad)->assertOk()->getContent();
            $this->assertStringContainsString('<a class="merk" href="'.route('admin.orders').'"><img src="/PMP_beeldmerk.png"', $html, $pad);
            $this->assertStringContainsString('<span class="quote-count">1</span>', $html, $pad);
            $this->assertStringContainsString('Ingelogd als: elco-test', $html, $pad);
        }
    }
}
