<?php

namespace Tests\Support;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Voorbeeldmaand met 18 bestellingen, 1 factuur en 1 creditnota. Klanten, bestelnummers en bedragen zijn verzonnen: deze repo is
 * openbaar, hier horen geen gegevens van echte bestellingen.
 */
trait OctoberBooks
{
    private int $orderSequence = 0;

    protected function october(): void
    {
        $rows = [
            ['261002-VB01', 1855, 2], ['261003-VB02', 2730, 3], ['261005-VB03', 1960, 5], ['261006-VB04', 4320, 6], ['261006-VB05', 3670, 6],
            ['261008-VB06', 1800, 8], ['261009-VB07', 5730, 9], ['261012-VB08', 4395, 12], ['261013-VB09', 2130, 13], ['261015-VB10', 2640, 15],
            ['261016-VB11', 4725, 16], ['261019-VB12', 4710, 19], ['261020-VB13', 4480, 20], ['261027-VB16', 1815, 27], ['261028-VB17', 4450, 28],
            ['261028-VB18', 4495, 28], ['261030-VB19', 3530, 30], ['261031-VB20', 1750, 31],
        ];
        foreach ($rows as [$number, $total, $day]) {
            $this->bookedOrder("PMP-{$number}", $total, sprintf('2026-10-%02d 12:00:00', $day), ['mollie_fee' => 35]);
        }

        $this->invoice('PMP-261027-VB16', 'PMF-2026-0001');
        $this->credit('PMP-261028-VB17', 'C-PMP-261028-0001', 4450, '2026-10-28', ['mollie_fee' => 25]);
    }

    protected function bookedOrder(string $number, int $total, string $paidAt, array $overrides = []): Order
    {
        $n = ++$this->orderSequence;
        $order = new Order;
        $order->forceFill(array_merge([
            'order_number' => $number,
            'status' => 'delivered',
            'paid_at' => $paidAt,
            'created_at' => Carbon::parse($paidAt)->subMinutes(5),
            'mollie_payment_id' => 'tr_test'.str_pad((string) $n, 5, '0', STR_PAD_LEFT),
            'payment_mode' => 'live',
            'pdf_original_name' => 'document.pdf',
            'pdf_stored_name' => 'document.pdf',
            'pdf_path' => 'pdfs/document.pdf',
            'page_count' => 8,
            'format' => 'A4',
            'binding_type' => 'loose',
            'print_side' => 'single',
            'quantity' => 1,
            'price_startup' => 1000,
            'price_pages' => max(0, $total - 1000),
            'price_binding' => 0,
            'price_shipping' => 0,
            'price_total' => $total,
            'customer_name' => "Voorbeeldklant {$n}",
            'customer_email' => "klant{$n}@example.com",
            'address_street' => 'Voorbeeldstraat',
            'address_number' => (string) $n,
            'address_postcode' => '1234AB',
            'address_city' => 'Delft',
            'delivery_type' => 'shipping',
        ], $overrides))->save();

        return $order;
    }

    protected function invoice(string $orderNumber, string $invoiceNumber): Invoice
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $excl = (int) round($order->price_total / 1.21);

        return Invoice::forceCreate([
            'order_id' => $order->id,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => $order->paid_at->toDateString(),
            'amount_excl_btw' => $excl,
            'btw_percentage' => 21,
            'amount_btw' => $order->price_total - $excl,
            'amount_incl_btw' => $order->price_total,
            'startup_excl_btw' => $excl,
            'pages_excl_btw' => 0,
            'binding_excl_btw' => 0,
            'shipping_excl_btw' => 0,
            'company_name' => 'Testbedrijf',
            'company_address' => 'Teststraat 1',
            'company_postcode' => '1234 AB',
            'company_city' => 'Delft',
            'kvk_number' => '00000000',
            'btw_id' => 'NL000000000B00',
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_address' => 'Voorbeeldstraat 1',
        ]);
    }

    protected function credit(string $orderNumber, string $creditNumber, int $total, string $date, array $overrides = []): CreditNote
    {
        $excl = (int) round($total / 1.21);

        return CreditNote::forceCreate(array_merge([
            'order_id' => Order::where('order_number', $orderNumber)->firstOrFail()->id,
            'credit_number' => $creditNumber,
            'mollie_refund_id' => 're_'.substr(md5($creditNumber), 0, 10),
            'credit_date' => $date,
            'amount_excl_btw' => $excl,
            'btw_percentage' => 21,
            'amount_btw' => $total - $excl,
            'amount_incl_btw' => $total,
            'pdf_path' => "credit_notes/{$creditNumber}.pdf",
        ], $overrides));
    }
}
