<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\FinanceSummaryService as F;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OctoberBooks;
use Tests\TestCase;

/** Financieel: een maand kiezen en de bestellingen van die maand zien */
class AdminFinanceMonthTest extends TestCase
{
    use OctoberBooks, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
    }

    private function pagina(array $vraag = []): TestResponse
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_username' => 'eigenaar', 'admin_last_activity' => now()->getTimestamp()])
            ->get(route('admin.finance', $vraag))->assertOk();
    }

    public function test_de_regels_van_een_maand_tellen_op_tot_het_maandtotaal(): void
    {
        $this->october();
        $this->bookedOrder('PMP-TEST', 9900, '2026-10-12 12:00:00', ['payment_mode' => 'test']);                                // telt nergens mee
        $this->bookedOrder('PMP-WEG', 9900, '2026-10-12 12:00:00', ['status' => 'cancelled', 'mollie_payment_id' => null]);       // nooit betaald
        $this->bookedOrder('PMP-TERUG', 2000, '2026-10-12 12:00:00', ['status' => 'cancelled']);                                  // wel betaald
        $this->bookedOrder('PMP-GRENS1', 1000, '2026-10-01 00:00:00');
        $this->bookedOrder('PMP-GRENS2', 1000, '2026-10-31 23:59:59');
        $this->bookedOrder('PMP-NOV', 1000, '2026-11-01 00:00:00');
        $this->credit('PMP-NOV', 'C-NOV', 500, '2026-10-31');                                                                     // telt op datum van de creditnota

        foreach (F::months(2026) as $m => $maand) {
            $pagina = $this->pagina(['jaar' => 2026, 'maand' => $m]);
            $this->assertSame($maand['orders'], $pagina->viewData('sales')->count(), "maand {$m}");
            $this->assertSame($maand['gross'], (int) $pagina->viewData('sales')->sum('price_total'), "maand {$m}");
            $this->assertSame($maand['credits'], (int) $pagina->viewData('credits')->sum('amount_incl_btw'), "maand {$m}");
        }

        $oktober = $this->pagina(['jaar' => 2026, 'maand' => 10]);
        $oktober->assertSee('Omzet oktober 2026')->assertSee('Bestellingen in oktober')->assertSee('Toon alle 21')->assertSee('Totaal van 21 bestellingen')
            ->assertSee('PMP-GRENS1')->assertSee('PMP-GRENS2')->assertSee('PMP-TERUG')->assertSee('geannuleerd')
            ->assertSee(route('admin.credit-note.download', 'C-NOV'))
            ->assertDontSee('PMP-TEST')->assertDontSee('PMP-WEG');
        $this->assertSame(21, substr_count($oktober->getContent(), '>Pakbon</a>'));
        $this->assertSame(1, substr_count($oktober->getContent(), '>Factuur</a>'));
    }

    #[DataProvider('keuzes')]
    public function test_welke_maand_er_open_staat(array $vraag, int $jaar, int $maand): void
    {
        $pagina = $this->pagina($vraag);
        $this->assertSame([$jaar, $maand], [$pagina->viewData('year'), $pagina->viewData('focusMonth')]);
    }

    public static function keuzes(): array
    {
        return [
            'niets gekozen' => [[], 2026, 12],
            'gekozen maand' => [['jaar' => 2026, 'maand' => 3], 2026, 3],
            'maand zonder jaar' => [['maand' => 3], 2026, 3],
            'afgesloten jaar' => [['jaar' => 2025], 2025, 12],
            'afgesloten jaar met maand' => [['jaar' => 2025, 'maand' => 1], 2025, 1],
            'maand nul' => [['maand' => 0], 2026, 12],
            'maand dertien' => [['maand' => 13], 2026, 12],
            'negatief' => [['maand' => -1], 2026, 12],
            'geen getal' => [['maand' => 'okt'], 2026, 12],
            'half getal' => [['maand' => '3x'], 2026, 12],
            'lijst' => [['maand' => ['3']], 2026, 12],
            'jaar in de toekomst' => [['jaar' => 2027, 'maand' => 2], 2026, 2],
            'jaar te vroeg' => [['jaar' => 1999], 2026, 12],
        ];
    }

    public function test_toekomstige_maand_is_niet_te_kiezen(): void
    {
        $this->travelTo('2026-04-20 12:00:00');
        $this->pagina(['jaar' => 2026, 'maand' => 5])
            ->assertSee('Omzet april 2026')
            ->assertSee('maand=4', false)
            ->assertDontSee('maand=5', false)
            ->assertDontSee('Volgende maand"', false);
    }

    public function test_vorige_en_volgende_maand_gaan_over_de_jaarwisseling(): void
    {
        $januari = $this->pagina(['jaar' => 2026, 'maand' => 1]);
        $this->assertSame([[2025, 12], [2026, 2]], [$januari->viewData('previous'), $januari->viewData('next')]);
        $januari->assertSee(route('admin.finance', ['jaar' => 2025, 'maand' => 12]));

        $december = $this->pagina(['jaar' => 2025, 'maand' => 12]);
        $this->assertSame([[2025, 11], [2026, 1]], [$december->viewData('previous'), $december->viewData('next')]);

        $this->assertNull($this->pagina(['jaar' => 2024, 'maand' => 1])->viewData('previous'));
        $this->assertNull($this->pagina()->viewData('next'));
    }

    public function test_knoppen_openen_de_gekozen_maand(): void
    {
        $this->pagina(['jaar' => 2026, 'maand' => 10])
            ->assertSee(route('admin.reports', ['jaar' => 2026, 'maand' => 10]))
            ->assertSee(route('admin.invoices.monthly', ['month' => 10, 'year' => 2026]))
            ->assertSee('Facturen van oktober');
    }

    public function test_lege_maand_en_ontbrekende_kosten(): void
    {
        $this->pagina(['jaar' => 2026, 'maand' => 2])->assertSee('In februari 2026 zijn er geen betaalde bestellingen.')->assertDontSee('Toon alle');

        $this->bookedOrder('PMP-1', 1000, '2026-02-03 12:00:00', ['mollie_fee' => null]);
        $this->pagina(['jaar' => 2026, 'maand' => 2])->assertSee('Van 1 betaling zijn de Mollie-kosten nog niet bekend.');
    }

    /** Lijst van een drukke maand: het aantal databasevragen groeit niet mee met het aantal bestellingen */
    public function test_geen_extra_databasevragen_per_bestelling(): void
    {
        $tel = function (): int {
            \DB::enableQueryLog();
            \DB::flushQueryLog();
            $this->pagina(['jaar' => 2026, 'maand' => 10]);

            return count(\DB::getQueryLog());
        };
        $this->bookedOrder('PMP-A', 1000, '2026-10-03 12:00:00');
        $this->credit('PMP-A', 'C-A', 100, '2026-10-04');
        $weinig = $tel();
        for ($i = 0; $i < 15; $i++) {
            $this->bookedOrder("PMP-B{$i}", 1000, '2026-10-03 12:00:00');
            $this->credit("PMP-B{$i}", "C-B{$i}", 100, '2026-10-04');
        }
        $this->assertSame(16, Order::count());
        $this->assertSame($weinig, $tel());
    }

    public function test_medewerker_komt_er_niet_bij(): void
    {
        $this->withSession(['admin_authenticated' => true, 'admin_role' => 'staff', 'admin_last_activity' => now()->getTimestamp()])
            ->get('/admin/financieel?jaar=2026&maand=10')->assertRedirect('/admin/orders');
    }
}
