<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * De planner zelf was nergens gedekt. Een commando dat hernoemd wordt of uit
 * de planner valt, meldt zich niet: de taak draait dan gewoon nooit meer en
 * dat merk je pas als de cijfers niet kloppen.
 */
class PlannerTest extends TestCase
{
    /**
     * @return array<string, string> commando => cron-expressie
     */
    private function geplandeTaken(): array
    {
        $taken = [];
        foreach (app(Schedule::class)->events() as $event) {
            if (preg_match('/artisan[\'"]? (.+)$/', $event->command ?? '', $m)) {
                $taken[trim($m[1], '\'"')] = $event->expression;
            }
        }

        return $taken;
    }

    public function test_de_mollie_taken_staan_in_de_planner(): void
    {
        $taken = $this->geplandeTaken();

        $this->assertArrayHasKey('mollie:sync-refunds --days=120', $taken);
        $this->assertArrayHasKey('mollie:sync-fees --days=14', $taken);
    }

    public function test_terugbetalingen_draaien_voor_de_kosten(): void
    {
        $taken = $this->geplandeTaken();

        // sync-fees zet de kosten van een terugstorting op de creditnota en kan
        // dat alleen als die er al is. Draait fees eerst, dan blijven de kosten
        // van elke terugbetaling een dag langer leeg.
        $minuut = fn (string $expressie) => (int) explode(' ', $expressie)[1] * 60 + (int) explode(' ', $expressie)[0];

        $this->assertLessThan(
            $minuut($taken['mollie:sync-fees --days=14']),
            $minuut($taken['mollie:sync-refunds --days=120']),
            'sync-refunds hoort vóór sync-fees te draaien',
        );
    }

    public function test_de_geplande_commandos_bestaan_echt(): void
    {
        $bekend = array_keys(Artisan::all());

        foreach (array_keys($this->geplandeTaken()) as $taak) {
            $naam = explode(' ', $taak)[0];
            $this->assertContains($naam, $bekend, "gepland commando {$naam} bestaat niet");
        }
    }
}
