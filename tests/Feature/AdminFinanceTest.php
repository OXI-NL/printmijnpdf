<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Omzet alleen voor de eigenaar; personeel en meekijkers zien geen totaalbedragen */
class AdminFinanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'admin.username' => 'personeel',
            'admin.password' => 'personeel-wachtwoord',
            'admin.owner_username' => 'eigenaar',
            'admin.owner_password' => 'eigenaar-wachtwoord',
            'admin.owner_idle_minutes' => 15,
        ]);
    }

    private function order(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'PMP-'.strtoupper(uniqid()),
            'status' => 'paid',
            'paid_at' => '2026-03-10 10:00:00',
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
            'price_total' => 10000,
            'customer_name' => 'Roxanne Planken',
            'customer_email' => 'roxanne@example.com',
            'address_street' => 'Dorpsstraat',
            'address_number' => '12',
            'address_postcode' => '1234AB',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ], $overrides));
    }

    private function owner(): static
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_last_activity' => now()->getTimestamp()]);
    }

    private function staff(): static
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => 'staff', 'admin_last_activity' => now()->getTimestamp()]);
    }

    public function test_personeel_logt_in_zonder_toegang_tot_financieel(): void
    {
        $this->post('/admin/login', ['username' => 'personeel', 'password' => 'personeel-wachtwoord'])
            ->assertRedirect('/admin/orders');
        $this->assertSame('staff', session('admin_role'));

        $this->get('/admin/financieel')
            ->assertRedirect('/admin/orders')
            ->assertSessionHas('error');
        $this->get('/admin/invoices/monthly?month=3&year=2026')
            ->assertRedirect('/admin/orders');
    }

    public function test_eigenaar_logt_in_en_ziet_financieel(): void
    {
        $this->post('/admin/login', ['username' => 'eigenaar', 'password' => 'eigenaar-wachtwoord'])
            ->assertRedirect('/admin/orders');
        $this->assertSame('owner', session('admin_role'));

        $this->get('/admin/orders')->assertSee('/admin/financieel');
        $this->get('/admin/financieel')->assertOk()->assertSee('Omzet sinds de start');
    }

    public function test_zonder_eigenaar_gegevens_bestaat_er_geen_eigenaar_login(): void
    {
        config(['admin.owner_username' => null, 'admin.owner_password' => null]);

        $this->post('/admin/login', ['username' => '', 'password' => ''])
            ->assertSessionHasErrors();
        $this->post('/admin/login', ['username' => 'eigenaar', 'password' => 'eigenaar-wachtwoord'])
            ->assertSessionHasErrors('login');
        $this->assertNull(session('admin_authenticated'));
    }

    public function test_verkeerd_wachtwoord_geeft_geen_toegang(): void
    {
        $this->post('/admin/login', ['username' => 'eigenaar', 'password' => 'personeel-wachtwoord'])
            ->assertSessionHasErrors('login');
        $this->assertNull(session('admin_authenticated'));
    }

    public function test_na_inloggen_terug_naar_de_gevraagde_pagina(): void
    {
        $this->get('/admin/financieel')->assertRedirect('/admin/login');

        $this->post('/admin/login', ['username' => 'eigenaar', 'password' => 'eigenaar-wachtwoord'])
            ->assertRedirect('/admin/financieel');
    }

    public function test_eigenaar_wordt_na_inactiviteit_uitgelogd(): void
    {
        $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_last_activity' => now()->subMinutes(16)->getTimestamp()])
            ->get('/admin/financieel')
            ->assertRedirect('/admin/login');

        $this->assertNull(session('admin_authenticated'));
        $this->get('/admin/orders')->assertRedirect('/admin/login');
    }

    public function test_activiteit_houdt_de_eigenaar_ingelogd(): void
    {
        $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_last_activity' => now()->subMinutes(14)->getTimestamp()])
            ->get('/admin/financieel')
            ->assertOk();
    }

    public function test_personeel_wordt_niet_uitgelogd_door_inactiviteit(): void
    {
        $this->withSession(['admin_authenticated' => true, 'admin_role' => 'staff', 'admin_last_activity' => now()->subHours(3)->getTimestamp()])
            ->get('/admin/orders')
            ->assertOk();
    }

    public function test_bestelpagina_toont_geen_omzet_en_geen_mollie_kosten_aan_personeel(): void
    {
        $this->order(['mollie_fee' => 39, 'mollie_payment_id' => 'tr_1']);

        $this->staff()->get('/admin/orders')
            ->assertOk()
            ->assertDontSee('Omzet')
            ->assertDontSee('Mollie −')
            ->assertDontSee('/admin/financieel')
            ->assertDontSee('Maandoverzicht facturen')
            ->assertSee('<span class="money">€ 100,00</span>', false)
            ->assertSee('Bedragen verbergen')
            ->assertSeeInOrder(['Te printen', '1']);
    }

    public function test_financieel_rekent_per_maand_zoals_het_maandoverzicht(): void
    {
        $this->travelTo('2026-04-20 12:00:00');

        $order = $this->order(['mollie_fee' => 50]);                      // maart: € 100,00
        $this->order(['status' => 'pending', 'paid_at' => null]);           // telt niet mee
        $this->order(['status' => 'cancelled', 'paid_at' => '2026-03-11']); // telt niet mee
        $this->order(['paid_at' => '2025-04-02 09:00:00', 'price_total' => 4000]); // vorig jaar
        CreditNote::create([
            'order_id' => $order->id,
            'credit_number' => 'C-TEST-0001',
            'mollie_refund_id' => 're_1',
            'credit_date' => '2026-04-02',                                   // april: − € 20,00
            'amount_excl_btw' => 1653,
            'amount_btw' => 347,
            'amount_incl_btw' => 2000,
            'btw_percentage' => 21,
            'mollie_fee' => 25,
        ]);

        $this->owner()->get('/admin/financieel')
            ->assertOk()
            ->assertSee('Omzet april 2026')
            ->assertSeeInOrder(['Omzet april 2026', '− € 20', 'april 2025: € 40'])
            ->assertSeeInOrder(['Omzet 2026 t/m april', '€ 80', '2025 t/m april: € 40'])
            ->assertSeeInOrder(['Maart', '1', '€ 100,00', '€ 100,00', '− € 0,50', '€ 99,50'])
            ->assertSeeInOrder(['April', '− € 20,00', '− € 20,00', '− € 0,25', '− € 20,25'])
            ->assertSeeInOrder(['Omzet sinds de start', '€ 120']);
    }

    public function test_financieel_toont_ander_jaar(): void
    {
        $this->travelTo('2026-04-20 12:00:00');
        $this->order(['paid_at' => '2025-11-02 09:00:00', 'price_total' => 4000]);

        $this->owner()->get('/admin/financieel?jaar=2025')
            ->assertOk()
            ->assertSee('Omzet december 2025')
            ->assertSeeInOrder(['November', '1', '€ 40,00']);
    }
}
