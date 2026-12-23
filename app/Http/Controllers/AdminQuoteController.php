<?php

namespace App\Http\Controllers;

use App\Mail\QuoteProposal;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Rules\SafeEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
            ->orderByRaw("CASE WHEN status IN ('new', 'checking') THEN 0 WHEN status IN ('quoted', 'awaiting_pdf') THEN 1 ELSE 2 END")
            ->orderBy('created_at', 'desc')
            ->paginate(30)
            ->withPath(route('admin.quotes'))
            ->appends($archief ? ['archief' => 1] : []);

        return [
            'quotes' => $quotes,
            'newCount' => QuoteRequest::toDo()->count(),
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
            // Bij vrijgeven een leeg bericht: het oude ging over het uploaden of over een PDF die niet goed was
            'admin_message' => $quote->isChecking() ? '' : ($quote->admin_message ?? ''),
        ];

        $pdfExists = $quote->hasPdf();
        $orders = $quote->orders()->orderBy('created_at', 'desc')->get();

        return view('admin.quotes.index', $this->lijst($quote->isArchived()) + compact('quote', 'defaults', 'pdfExists', 'orders'));
    }

    public function pdf(QuoteRequest $quote)
    {
        if (! $quote->hasPdf()) {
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

        // Tussen het openen van de pagina en het versturen kan de klant een PDF hebben geüpload
        if ($quote->isChecking() && ! $request->boolean('pdf_bekeken')) {
            return redirect()->route('admin.quotes.show', $quote)
                ->with('error', 'De klant heeft intussen een PDF geüpload. Er is niets verstuurd; bekijk eerst de PDF.');
        }
        if ($quote->isChecking() && ! $quote->hasPdf()) {
            return back()->with('error', 'De PDF is er niet meer. Vraag de klant om een nieuwe PDF.');
        }

        $vrijgeven = $quote->isChecking();
        $quote->fill($this->validateProposal($request));
        // Zonder PDF valt er nog niets te betalen: dan blijft de klant bij het uploaden
        $quote->status = $quote->isAwaitingPdf() ? QuoteRequest::STATUS_AWAITING_PDF : QuoteRequest::STATUS_QUOTED;

        // Eerst mailen, dan pas opslaan: zo staat er nooit "verstuurd" bij een mail die niet weg is
        try {
            Mail::to($quote->customer_email, $quote->customer_name)->send(new QuoteProposal($quote, $vrijgeven ? QuoteProposal::PDF_GOEDGEKEURD : QuoteProposal::VOORSTEL));
        } catch (\Throwable $e) {
            Log::error("Prijsvoorstel {$quote->reference} niet verstuurd: " . $e->getMessage());

            return back()->withInput()->with('error', 'De mail kon niet worden verstuurd. Er is niets opgeslagen; probeer het opnieuw.');
        }

        $quote->save();

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', $vrijgeven
                ? "PDF vrijgegeven. {$quote->customer_email} heeft een mail gekregen om te betalen."
                : "Prijsvoorstel verstuurd naar {$quote->customer_email}.");
    }

    /** Leeg formulier voor een aanvraag die telefonisch binnenkomt */
    public function create()
    {
        return view('admin.quotes.index', $this->lijst(false) + ['quote' => null, 'nieuw' => true, 'defaults' => [
            'description' => '',
            'pages' => '',
            'quantity' => 1,
            'binding_type' => 'loose',
            'print_side' => 'double',
            'price_print' => '',
            'price_shipping' => self::toEuroInput(Order::shippingCost(1)),
            'admin_message' => '',
        ]]);
    }

    /** Telefonische aanvraag vastleggen en het voorstel mailen, met een link om de PDF te uploaden */
    public function store(Request $request)
    {
        $klant = $request->validate([
            'customer_name' => 'required|string|max:100',
            'customer_email' => ['required', 'email', 'max:255', new SafeEmail],
            'customer_phone' => 'nullable|string|max:20',
        ], [
            'customer_name.required' => 'Vul de naam van de klant in.',
            'customer_email.required' => 'Vul het e-mailadres van de klant in; daar gaat het voorstel naartoe.',
            'customer_email.email' => 'Vul een geldig e-mailadres in.',
            'customer_phone.max' => 'Het telefoonnummer is te lang (max 20 tekens).',
        ]);
        $voorstel = $this->validateProposal($request);

        $quote = QuoteRequest::create($klant + $voorstel + [
            'status' => QuoteRequest::STATUS_AWAITING_PDF,
            'requested_quantity' => $voorstel['quantity'],
            'rejection_reason' => 'Niet van toepassing: telefonische aanvraag, zelf ingevoerd.',
            'pdf_original_name' => '',
            'pdf_path' => '',
        ]);

        try {
            Mail::to($quote->customer_email, $quote->customer_name)->send(new QuoteProposal($quote));
        } catch (\Throwable $e) {
            Log::error("Prijsvoorstel {$quote->reference} niet verstuurd: " . $e->getMessage());
            $quote->delete();

            return back()->withInput()->with('error', 'De mail kon niet worden verstuurd. Er is niets opgeslagen; probeer het opnieuw.');
        }

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', "Prijsvoorstel verstuurd naar {$quote->customer_email}. Je krijgt een mail zodra de PDF binnen is.");
    }

    /** De geüploade PDF is niet goed: de klant krijgt uitleg en kan opnieuw uploaden */
    public function requestNewPdf(Request $request, QuoteRequest $quote)
    {
        if (! $quote->isChecking() || $quote->isArchived()) {
            return back()->with('error', 'Een nieuwe PDF vragen kan alleen als er een PDF klaarstaat om te controleren.');
        }

        $validated = $request->validate(['pdf_uitleg' => 'required|string|max:2000'], [
            'pdf_uitleg.required' => 'Leg uit wat er aan de PDF moet veranderen; dit komt in de mail aan de klant.',
            'pdf_uitleg.max' => 'De uitleg is te lang (max 2000 tekens).',
        ]);

        $oudePdf = $quote->pdf_path;
        $quote->fill([
            'status' => QuoteRequest::STATUS_AWAITING_PDF,
            'admin_message' => trim($validated['pdf_uitleg']),
            'pdf_original_name' => '',
            'pdf_path' => '',
            'page_count' => null,
            'detected_width_mm' => null,
            'detected_height_mm' => null,
            'quoted_at' => now(),
            'expires_at' => now()->addDays(QuoteRequest::VALID_DAYS)->endOfDay(),
        ]);

        try {
            Mail::to($quote->customer_email, $quote->customer_name)->send(new QuoteProposal($quote, QuoteProposal::NIEUWE_PDF));
        } catch (\Throwable $e) {
            Log::error("Vraag om nieuwe PDF {$quote->reference} niet verstuurd: " . $e->getMessage());

            return back()->withInput()->with('error', 'De mail kon niet worden verstuurd. Er is niets veranderd; probeer het opnieuw.');
        }

        $quote->save();
        if (filled($oudePdf)) {
            Storage::disk('local')->delete($oudePdf);
        }

        return redirect()->route('admin.quotes.show', $quote)
            ->with('success', "{$quote->customer_email} heeft een mail gekregen om een nieuwe PDF te uploaden.");
    }

    /** Controleert het voorstelformulier en geeft de velden zoals ze in de database horen */
    private function validateProposal(Request $request): array
    {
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
            throw ValidationException::withMessages(['price_print' => 'De prijs voor het drukwerk moet minstens € 1,00 zijn.']);
        }

        return [
            'description' => trim($validated['description']),
            'quoted_pages' => (int) $validated['pages'],
            'quantity' => (int) $validated['quantity'],
            'binding_type' => $validated['binding_type'],
            // Een geniet boekje is altijd dubbelzijdig
            'print_side' => $validated['binding_type'] === 'booklet' ? 'double' : $validated['print_side'],
            'price_print' => $pricePrint,
            'price_shipping' => self::toCents($validated['price_shipping']),
            'admin_message' => filled($validated['admin_message'] ?? null) ? trim($validated['admin_message']) : null,
            'quoted_at' => now(),
            'expires_at' => now()->addDays(QuoteRequest::VALID_DAYS)->endOfDay(),
        ];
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
