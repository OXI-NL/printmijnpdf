<?php

namespace App\Http\Controllers;

use App\Mail\QuotePdfReceived;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Rules\SafeEmail;
use App\Services\PdfFormatValidator;
use App\Services\PdfPageCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Mollie\Laravel\Facades\Mollie;

/**
 * Betaalpagina van een prijsvoorstel (afwijkend formaat). De klant komt hier via
 * de link in de mail, kiest verzenden of afhalen en betaalt via Mollie. Daarna
 * loopt het als een gewone order: zelfde webhook, mails, factuur en admin.
 */
class QuoteController extends Controller
{
    public function show(string $token)
    {
        $quote = $this->find($token);

        return view('quote.show', ['quote' => $quote]);
    }

    public function pay(Request $request, string $token)
    {
        $quote = $this->find($token);

        if (! $quote->isPayable()) {
            return redirect()->route('quote.show', $token);
        }

        $validated = $request->validate([
            'delivery_type' => 'required|in:shipping,pickup',
            'email' => ['required', 'email', 'max:255', new SafeEmail],
            'phone' => 'nullable|string|max:20',
            'street' => 'required|string|max:255',
            'number' => 'required|string|max:20',
            'addition' => 'nullable|string|max:20',
            'postcode' => 'required|string|regex:/^\d{4}\s?[A-Za-z]{2}$/',
            'city' => 'required|string|max:255',
        ], [
            'email.required' => 'Vul je e-mailadres in.',
            'email.email' => 'Vul een geldig e-mailadres in.',
            'street.required' => 'Vul je straat in.',
            'number.required' => 'Vul je huisnummer in.',
            'postcode.required' => 'Vul je postcode in.',
            'postcode.regex' => 'Vul een Nederlandse postcode in, bijvoorbeeld 2611 AB.',
            'city.required' => 'Vul je plaats in.',
        ]);

        $order = null;

        try {
            // Elke poging krijgt een eigen kopie van de PDF: een mislukte poging
            // wordt na 7 dagen opgeruimd en mag het bestand van de betaalde niet meenemen
            $storedName = time() . '_' . uniqid() . '.pdf';
            $path = 'pdfs/' . $storedName;
            if (! Storage::disk('local')->copy($quote->pdf_path, $path)) {
                throw new \RuntimeException('PDF kopiëren mislukt');
            }

            $deliveryType = $validated['delivery_type'];
            $shipping = $deliveryType === 'pickup' ? 0 : (int) $quote->price_shipping;

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'quote_request_id' => $quote->id,
                'custom_description' => $quote->description,
                'status' => 'pending',
                'pdf_original_name' => $quote->pdf_original_name,
                'pdf_stored_name' => $storedName,
                'pdf_path' => $path,
                'page_count' => (int) $quote->quoted_pages,
                'blank_pages' => 0,
                'format' => $quote->priceClass(),
                'trim_width_mm' => $quote->detected_width_mm,
                'trim_height_mm' => $quote->detected_height_mm,
                'has_bleed' => false,
                'bleed_mm' => 0,
                'bleed_added' => false,
                'binding_type' => $quote->binding_type,
                'print_side' => $quote->print_side,
                'quantity' => (int) $quote->quantity,
                'price_startup' => 0,
                'price_pages' => (int) $quote->price_print,
                'price_binding' => 0,
                'price_shipping' => $shipping,
                'price_discount' => 0,
                'price_total' => (int) $quote->price_print + $shipping,
                'customer_name' => $quote->customer_name,
                'customer_email' => $validated['email'],
                'customer_phone' => $validated['phone'] ?? $quote->customer_phone,
                'address_street' => $validated['street'],
                'address_number' => $validated['number'],
                'address_addition' => $validated['addition'] ?? null,
                'address_postcode' => strtoupper(str_replace(' ', '', $validated['postcode'])),
                'address_city' => $validated['city'],
                'delivery_type' => $deliveryType,
            ]);

            $payment = Mollie::api()->payments->create([
                'amount' => [
                    'currency' => 'EUR',
                    'value' => number_format($order->price_total / 100, 2, '.', ''),
                ],
                'description' => "PrintMijnPDF - {$order->order_number}",
                'redirectUrl' => route('order.complete', $order->order_number),
                'webhookUrl' => route('webhook.mollie'),
                'metadata' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'quote_reference' => $quote->reference,
                ],
                'method' => 'ideal',
            ]);

            $order->update(['mollie_payment_id' => $payment->id]);

            return redirect()->away($payment->getCheckoutUrl());
        } catch (\Throwable $e) {
            Log::error("Betaling prijsvoorstel {$quote->reference} niet gestart: " . $e->getMessage());

            // Een order zonder betaling heeft geen zin; opruimen zodat de admin geen spookorder ziet
            if ($order !== null && $order->mollie_payment_id === null) {
                Storage::disk('local')->delete($order->pdf_path);
                $order->delete();
            }

            return back()->withInput()->with('error', 'De betaling kon niet worden gestart. Probeer het opnieuw, of neem contact met ons op.');
        }
    }

    /**
     * Upload bij een telefonische aanvraag. Betalen kan daarna nog niet: eerst
     * bekijkt de admin de PDF, dan krijgt de klant een mail met de betaallink.
     */
    public function upload(Request $request, string $token)
    {
        $quote = $this->find($token);

        if (! $quote->canUpload()) {
            return redirect()->route('quote.show', $token);
        }

        $validator = Validator::make($request->all(), ['pdf' => 'required|file|mimes:pdf|max:102400'], [
            'pdf.required' => 'Kies eerst je PDF-bestand.',
            'pdf.file' => 'Het uploaden is niet gelukt. Probeer het opnieuw.',
            'pdf.uploaded' => 'Het uploaden is niet gelukt. Het bestand mag maximaal 100 MB zijn.',
            'pdf.mimes' => 'Dit is geen PDF. Sla je bestand eerst op als PDF.',
            'pdf.max' => 'Het bestand is te groot (max 100 MB).',
        ]);
        if ($validator->fails()) {
            return redirect()->route('quote.show', $token)->withErrors($validator);
        }

        $pdf = $request->file('pdf');
        $path = $pdf->storeAs('pdfs/custom-format', 'custom_' . time() . '_' . uniqid() . '.pdf', 'local');
        if ($path === false) {
            Log::error("PDF bij aanvraag {$quote->reference} niet opgeslagen");

            return redirect()->route('quote.show', $token)->with('error', 'Het uploaden is niet gelukt. Probeer het opnieuw, of neem contact met ons op.');
        }

        $fullPath = Storage::disk('local')->path($path);
        try {
            $pageCount = (new PdfPageCounter())->count($fullPath);
        } catch (\Throwable) {
            $pageCount = null;
        }
        $format = (new PdfFormatValidator())->validate($fullPath);

        // Twee keer tegelijk geklikt: alleen de eerste upload telt
        $opgeslagen = QuoteRequest::whereKey($quote->id)
            ->where('status', QuoteRequest::STATUS_AWAITING_PDF)
            ->whereNull('archived_at')
            ->update([
                'status' => QuoteRequest::STATUS_CHECKING,
                'pdf_original_name' => mb_substr($pdf->getClientOriginalName(), 0, 255),
                'pdf_path' => $path,
                'page_count' => $pageCount > 0 ? $pageCount : null,
                'detected_width_mm' => $format['detected_width_mm'],
                'detected_height_mm' => $format['detected_height_mm'],
            ]);
        if ($opgeslagen === 0) {
            Storage::disk('local')->delete($path);

            return redirect()->route('quote.show', $token);
        }
        $quote->refresh();

        // De PDF is binnen; een mail die niet lukt mag de klant geen foutmelding geven
        foreach ([['info@printmijnpdf.nl', false], [$quote->customer_email, true]] as [$adres, $klant]) {
            try {
                Mail::to($adres)->send(new QuotePdfReceived($quote, isCustomerCopy: $klant));
            } catch (\Throwable $e) {
                Log::error("Mail over ontvangen PDF {$quote->reference} niet verstuurd: " . $e->getMessage());
            }
        }

        return redirect()->route('quote.show', $token);
    }

    private function find(string $token): QuoteRequest
    {
        // Alleen een volledige token geeft toegang; korte of rare waarden direct weigeren
        abort_unless(preg_match('/^[A-Za-z0-9]{32,64}$/', $token) === 1, 404);

        return QuoteRequest::where('token', $token)->firstOrFail();
    }
}
