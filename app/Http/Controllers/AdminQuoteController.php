<?php

namespace App\Http\Controllers;

use App\Mail\QuoteProposal;
use App\Models\Order;
use App\Models\QuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Aanvragen voor een afwijkend formaat in de admin: PDF bekijken, prijs
 * invullen en het prijsvoorstel naar de klant mailen.
 */
class AdminQuoteController extends Controller
{
    /** Bedrag in euro's zoals de admin het typt: 45, 45,5 of 45,50 (punt mag ook) */
    private const EURO = '/^\s*(?:€\s*)?\d{1,6}(?:[.,]\d{1,2})?\s*$/u';

    public function index(Request $request)
    {
        return view('admin.quotes.index', $this->lijst($request->boolean('archief')) + ['quote' => null]);
    }

    /** De lijst met aanvragen; op de pagina van een aanvraag staat die naast het paneel */
    private function lijst(bool $archief): array
    {
        $quotes = QuoteRequest::query()
            ->with('order')
            ->when($archief,
                fn ($q) => $q->whereNotNull('archived_at'),
                fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw("CASE status WHEN 'new' THEN 0 WHEN 'quoted' THEN 1 ELSE 2 END")
            ->orderBy('created_at', 'desc')
            ->paginate(30)
            ->withPath(route('admin.quotes'))
            ->appends($archief ? ['archief' => 1] : []);

        return [
            'quotes' => $quotes,
            'newCount' => QuoteRequest::notArchived()->where('status', QuoteRequest::STATUS_NEW)->count(),
            'archivedCount' => QuoteRequest::whereNotNull('archived_at')->count(),
            'archief' => $archief,
        ];
    }

    /**
     * Uit de werklijst halen. De aanvraag is daarna niet meer te betalen en de
     * ingestuurde PDF wordt verwijderd; die komt met herstellen niet terug.
     */
    public function archive(QuoteRequest $quote)
    {
        if (! $quote->isArchived()) {
            if ($quote->pdf_path && Storage::disk('local')->exists($quote->pdf_path)) {
                Storage::disk('local')->delete($quote->pdf_path);
            }

            $quote->update(['archived_at' => now()]);
        }

        return redirect()->route('admin.quotes')
            ->with('success', "Aanvraag {$quote->reference} is gearchiveerd.");
    }

    public function unarchive(QuoteRequest $quote)
    {
        $quote->update(['archived_at' => null]);

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', "Aanvraag {$quote->reference} staat weer in de lijst. Let op: de ingestuurde PDF is bij het archiveren verwijderd.");
    }

    public function show(QuoteRequest $quote)
    {
        $quantity = $quote->quantity ?? $quote->requested_quantity ?? 1;

        // Startwaarden voor het formulier: wat al eerder is voorgesteld, anders wat we weten
        $defaults = [
            'description' => $quote->description ?? '',
            'pages' => $quote->quoted_pages ?? $quote->page_count,
            'quantity' => $quantity,
            'binding_type' => $quote->binding_type ?? 'loose',
            'print_side' => $quote->print_side ?? 'double',
            'price_print' => $quote->price_print !== null ? self::toEuroInput($quote->price_print) : '',
            'price_shipping' => self::toEuroInput($quote->price_shipping ?? Order::shippingCost($quantity)),
            'admin_message' => $quote->admin_message ?? '',
        ];

        $pdfExists = Storage::disk('local')->exists($quote->pdf_path);
        $orders = $quote->orders()->orderBy('created_at', 'desc')->get();

        return view('admin.quotes.index', $this->lijst($quote->isArchived()) + compact('quote', 'defaults', 'pdfExists', 'orders'));
    }

    public function pdf(QuoteRequest $quote)
    {
        if (! Storage::disk('local')->exists($quote->pdf_path)) {
            abort(404, 'PDF niet gevonden');
        }

        // Inline openen, zodat de PDF in een nieuw tabblad te bekijken is
        return Storage::disk('local')->response($quote->pdf_path, $quote->reference . '_' . $quote->pdf_original_name, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function propose(Request $request, QuoteRequest $quote)
    {
        if ($quote->isPaid()) {
            return back()->with('error', 'Deze aanvraag is al betaald; het voorstel is niet meer te wijzigen.');
        }

        if ($quote->isArchived()) {
            return back()->with('error', 'Deze aanvraag is gearchiveerd. Haal hem eerst terug in de lijst.');
        }

        $validated = $request->validate([
            'description' => 'required|string|max:120',
            'pages' => 'required|integer|min:1|max:5000',
            'quantity' => 'required|integer|min:1|max:100000',
            'binding_type' => 'required|in:booklet,loose',
            'print_side' => 'required|in:single,double',
            'price_print' => ['required', 'regex:' . self::EURO],
            'price_shipping' => ['required', 'regex:' . self::EURO],
            'admin_message' => 'nullable|string|max:2000',
        ], [
            'description.required' => 'Vul een omschrijving in; die staat in de mail, op de factuur en op de pakbon.',
            'description.max' => 'Houd de omschrijving kort (max 120 tekens), anders past hij niet op de factuur.',
            'price_print.required' => 'Vul de prijs voor het drukwerk in.',
            'price_print.regex' => 'Vul een bedrag in, bijvoorbeeld 45,00.',
            'price_shipping.required' => 'Vul de verzendkosten in (0 mag).',
            'price_shipping.regex' => 'Vul een bedrag in, bijvoorbeeld 7,50.',
        ]);

        $pricePrint = self::toCents($validated['price_print']);
        if ($pricePrint < 100) {
            return back()->withInput()->withErrors(['price_print' => 'De prijs voor het drukwerk moet minstens € 1,00 zijn.']);
        }

        $quote->fill([
            'status' => QuoteRequest::STATUS_QUOTED,
            'description' => trim($validated['description']),
            'quoted_pages' => $validated['pages'],
            'quantity' => $validated['quantity'],
            'binding_type' => $validated['binding_type'],
            // Een geniet boekje is altijd dubbelzijdig
            'print_side' => $validated['binding_type'] === 'booklet' ? 'double' : $validated['print_side'],
            'price_print' => $pricePrint,
            'price_shipping' => self::toCents($validated['price_shipping']),
            'admin_message' => filled($validated['admin_message'] ?? null) ? trim($validated['admin_message']) : null,
            'quoted_at' => now(),
            'expires_at' => now()->addDays(QuoteRequest::VALID_DAYS)->endOfDay(),
        ]);

        // Eerst mailen, dan pas opslaan: zo staat er nooit "verstuurd" bij een mail die niet weg is
        try {
            Mail::to($quote->customer_email, $quote->customer_name)->send(new QuoteProposal($quote));
        } catch (\Throwable $e) {
            Log::error("Prijsvoorstel {$quote->reference} niet verstuurd: " . $e->getMessage());

            return back()->withInput()->with('error', 'De mail kon niet worden verstuurd. Er is niets opgeslagen; probeer het opnieuw.');
        }

        $quote->save();

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', "Prijsvoorstel verstuurd naar {$quote->customer_email}.");
    }

    public static function toCents(string $euro): int
    {
        $clean = str_replace(['€', ' ', ','], ['', '', '.'], $euro);

        return (int) round(((float) $clean) * 100);
    }

    private static function toEuroInput(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }
}
