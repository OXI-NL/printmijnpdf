<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceMail;
use App\Mail\OrderReadyForPickup;
use App\Mail\OrderShipped;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\FinancialReport;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Services\BookletImpositionService;
use App\Services\InvoiceService;
use App\Services\MonthlyInvoiceSummaryService;
use App\Services\PakbonService;
use App\Services\PostNLService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use FPDF;

class AdminController extends Controller
{
    /** Filters boven de bestellijst, in de volgorde van de balk */
    public const FILTERS = [
        'alle' => 'Alle actieve',
        'printen' => 'Te printen',
        'afhalen' => 'Afhalen',
        'verzenden' => 'Verzenden',
        'vandaag' => 'Vandaag verzonden',
        'archief' => 'Archief',
    ];

    /**
     * Toon de bestellingen: ?filter= (zie FILTERS) en ?zoek= binnen dat filter
     */
    public function orders(Request $request)
    {
        $filter = $request->input('filter');
        if (!is_string($filter) || !isset(self::FILTERS[$filter])) {
            // De oude link ?archief=1 blijft werken; iets onbekends toont alle actieve
            $filter = $request->boolean('archief') ? 'archief' : 'alle';
        }
        $search = $request->input('zoek');
        $search = is_string($search) ? trim(mb_substr($search, 0, 100)) : '';

        $orders = self::searchOrders(self::filteredOrders($filter), $search)
            ->with(['creditNotes', 'shipments', 'invoice'])
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->appends(array_filter(['filter' => $filter, 'zoek' => $search], fn ($value) => $value !== ''));

        // Na archiveren of verzenden kan de laatste pagina leeg zijn geraakt
        if ($orders->isEmpty() && $orders->currentPage() > 1) {
            $request->session()->reflash();

            return redirect()->to($orders->url($orders->lastPage()));
        }

        // Dezelfde selectie als de lijst, dus het getal klopt altijd met wat je na klikken ziet
        $counts = array_map(fn ($key) => self::filteredOrders($key)->count(), array_combine(array_keys(self::FILTERS), array_keys(self::FILTERS)));

        return view('admin.orders', [
            'orders' => $orders,
            'filter' => $filter,
            'filters' => self::FILTERS,
            'counts' => $counts,
            'search' => $search,
            'archive' => $filter === 'archief',
            'postnlEnabled' => PostNLService::isConfigured(),
        ]);
    }

    /** De bestellingen van een filter, voor de teller en voor de lijst */
    private static function filteredOrders(string $filter): Builder
    {
        $query = Order::query();
        if ($filter === 'archief') {
            return $query->whereNotNull('archived_at');
        }
        $query->whereNull('archived_at');

        return match ($filter) {
            'printen' => $query->where('status', 'paid'),
            'afhalen' => $query->where('status', 'paid')->where('delivery_type', 'pickup'),
            'verzenden' => $query->where('status', 'paid')->where('delivery_type', '!=', 'pickup'),
            'vandaag' => $query->where('status', 'shipped')->whereBetween('shipped_at', [now()->startOfDay(), now()->endOfDay()]),
            default => $query,
        };
    }

    /** Zoekt op naam, e-mail, bestandsnaam en bestelnummer; % en _ zijn gewone tekens */
    private static function searchOrders(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }
        $term = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';

        return $query->where(function (Builder $q) use ($term) {
            foreach (['customer_name', 'customer_email', 'pdf_original_name', 'order_number'] as $column) {
                $q->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$term]);
            }
        });
    }

    /**
     * Download de geüploade PDF (origineel)
     */
    public function downloadPdf(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if (!$order->pdf_path || !Storage::disk('local')->exists($order->pdf_path)) {
            abort(404, 'PDF niet gevonden');
        }

        $filename = $order->order_number . '_' . pathinfo($order->pdf_original_name, PATHINFO_FILENAME) . '_' . $order->quantity_tag . '.pdf';
        
        return Storage::disk('local')->download($order->pdf_path, $filename);
    }

    /**
     * Download de inslag (drukklaar): boekje of cut & stack
     */
    public function downloadImposedPdf(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        try {
            $impositionService = new BookletImpositionService();

            // Altijd opnieuw maken, zodat een oude inslag nooit verouderde opmaak (zoals ontbrekende snijtekens) heeft
            $impositionService->deleteImposition($order);
            $result = $impositionService->createImposition($order);
            if (!$result['success']) {
                return redirect()->back()->with('error', 'Impositie kon niet worden aangemaakt: ' . $result['message']);
            }
            $order->refresh();

            $imposedPath = $impositionService->getImposedPath($order);

            if (!$imposedPath || !file_exists($imposedPath)) {
                return redirect()->back()->with('error', 'Geïmponeerde PDF niet gevonden');
            }

            $filename = $order->order_number . '_INSLAG_' . pathinfo($order->pdf_original_name, PATHINFO_FILENAME) . '_' . $order->quantity_tag . '.pdf';

            return response()->download($imposedPath, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Exception $e) {
            Log::error("Imposition download failed for {$orderNumber}: " . $e->getMessage());
            return redirect()->back()->with('error', 'Impositie mislukt: ' . $e->getMessage());
        }
    }

    /**
     * Genereer/regenereer impositie voor een order
     */
    public function generateImposition(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $impositionService = new BookletImpositionService();
        
        // Verwijder oude impositie indien aanwezig
        $impositionService->deleteImposition($order);
        
        // Maak nieuwe impositie
        $result = $impositionService->createImposition($order);

        if ($result['success']) {
            return redirect()->back()->with('success', 'Impositie succesvol aangemaakt');
        } else {
            return redirect()->back()->with('error', 'Impositie mislukt: ' . $result['message']);
        }
    }

    /**
     * Genereer pakbon/afleverbon PDF
     */
    public function pakbon(Request $request, string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // ?zending=2: pakbon van een herdruk, vervanging of nalevering
        $shipment = $request->filled('zending')
            ? $order->shipments()->where('sequence', (int) $request->input('zending'))->firstOrFail()
            : null;

        $pdfData = PakbonService::generate($order, $shipment);
        $pdfFilename = PakbonService::filename($order, $shipment);

        return response($pdfData, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $pdfFilename . '"',
        ]);
    }

    /**
     * Maak een PostNL-label; de klant krijgt nog niets tot de verzending bevestigd is
     */
    public function createLabel(Request $request, string $orderNumber)
    {
        $request->validate([
            'product' => 'required|in:' . implode(',', array_keys(config('postnl.products'))),
            'replace' => 'nullable|boolean',
        ]);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if (!PostNLService::isConfigured()) {
            return response()->json(['error' => 'PostNL is nog niet ingesteld (POSTNL_API_KEY ontbreekt).'], 422);
        }
        if (!PostNLService::supports($order)) {
            return response()->json(['error' => 'Labels via PostNL alleen voor verzending binnen Nederland.'], 422);
        }
        // Voorkomt per ongeluk een tweede zending voor dezelfde order
        if ($order->postnl_label_path && !$request->boolean('replace')) {
            return response()->json(['error' => 'Deze order heeft al een label.', 'has_label' => true], 409);
        }

        try {
            $barcode = (new PostNLService())->createLabel($order, $request->input('product'));
        } catch (\RuntimeException $e) {
            Log::warning("PostNL-label {$orderNumber} mislukt: " . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 502);
        }

        return response()->json([
            'barcode' => $barcode,
            'label_url' => route('admin.order.label', $orderNumber),
        ]);
    }

    /**
     * Toon het PostNL-label (A6-PDF) in de browser om te controleren en printen
     */
    public function label(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if (!$order->postnl_label_path || !Storage::disk('local')->exists($order->postnl_label_path)) {
            abort(404, 'Label niet gevonden');
        }

        return response(Storage::disk('local')->get($order->postnl_label_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $order->order_number . '_label.pdf"',
        ]);
    }

    /**
     * Label voor een herdruk, vervanging of nalevering. Het hoort bij een zending die
     * pas meetelt als de admin de verzending bevestigt; tot dan blijft het klaarstaan.
     */
    public function createReshipLabel(Request $request, string $orderNumber)
    {
        $request->validate([
            'product' => 'required|in:' . implode(',', array_keys(config('postnl.products'))),
            'replace' => 'nullable|boolean',
        ]);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if (!$order->canReship()) {
            return response()->json(['error' => 'Opnieuw verzenden kan pas als de bestelling verzonden is.'], 422);
        }
        if (!PostNLService::isConfigured()) {
            return response()->json(['error' => 'PostNL is nog niet ingesteld (POSTNL_API_KEY ontbreekt).'], 422);
        }
        if (!PostNLService::supports($order)) {
            return response()->json(['error' => 'Labels via PostNL alleen voor verzending binnen Nederland.'], 422);
        }

        $shipment = $this->pendingShipment($order);
        if ($shipment->postnl_label_path && !$request->boolean('replace')) {
            return response()->json(['error' => 'Deze zending heeft al een label.', 'has_label' => true], 409);
        }

        try {
            $barcode = (new PostNLService())->createShipmentLabel($shipment, $request->input('product'));
        } catch (\RuntimeException $e) {
            Log::warning("PostNL-label {$orderNumber} zending {$shipment->sequence} mislukt: " . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 502);
        }

        return response()->json([
            'barcode' => $barcode,
            'label_url' => route('admin.order.shipment.label', [$orderNumber, $shipment->sequence]),
        ]);
    }

    /**
     * Label van een zending (A6-PDF); zending 1 gebruikt het label op de order
     */
    public function shipmentLabel(string $orderNumber, int $sequence)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $shipment = $order->shipments()->where('sequence', $sequence)->firstOrFail();

        if ($sequence === 1 && !$shipment->postnl_label_path) {
            return $this->label($orderNumber);
        }
        if (!$shipment->hasLabel()) {
            abort(404, 'Label niet gevonden');
        }

        return response(Storage::disk('local')->get($shipment->postnl_label_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $order->order_number . '_zending' . $sequence . '_label.pdf"',
        ]);
    }

    /**
     * Herdruk, vervanging of nalevering: nieuwe zending vastleggen en de klant mailen
     * met de reden en het bericht van de admin. Status en omzet blijven ongewijzigd.
     */
    public function reship(Request $request, string $orderNumber)
    {
        $request->validate([
            'reason' => 'required|in:' . implode(',', array_keys(OrderShipment::REASONS)),
            'customer_message' => 'nullable|string|max:1000|required_if:reason,anders',
            'track_trace' => 'nullable|string|max:50',
        ], [
            'customer_message.required_if' => 'Vul bij "Anders" een bericht voor de klant in.',
        ]);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if (!$order->canReship()) {
            return redirect()->back()->with('error', 'Opnieuw verzenden kan pas als de bestelling verzonden of afgehaald is.');
        }

        $isPickup = $order->delivery_type === 'pickup';
        $shipment = $this->pendingShipment($order);
        $shipment->update([
            'reason' => $request->input('reason'),
            'customer_message' => trim((string) $request->input('customer_message')) ?: null,
            // Een handmatig ingevulde code gaat voor; anders geldt die van het label
            'track_trace' => $isPickup ? null : ($request->input('track_trace') ?: $shipment->track_trace),
            'shipped_at' => now(),
        ]);

        $mailName = $isPickup ? 'Afhaalmail' : 'Verzendmail';
        try {
            Mail::to($order->customer_email, $order->customer_name)->send($isPickup
                ? new OrderReadyForPickup($order, $shipment)
                : new OrderShipped($order, $shipment));
        } catch (\Exception $e) {
            Log::error("Mail zending {$shipment->sequence} van {$orderNumber} mislukt: " . $e->getMessage());
            return redirect()->back()->with('error', "Zending {$shipment->sequence} is vastgelegd, maar de mail kon niet worden verzonden: " . $e->getMessage());
        }

        Log::info("Order {$orderNumber}: zending {$shipment->sequence} ({$shipment->reason}) verstuurd");

        return redirect()->back()->with('success', "{$orderNumber}: zending {$shipment->sequence} vastgelegd, {$mailName} verstuurd naar {$order->customer_email}.");
    }

    /** De zending in voorbereiding (label gemaakt, nog niet bevestigd), of een nieuwe */
    private function pendingShipment(Order $order): OrderShipment
    {
        // Verzonden zonder vastgelegde eerste zending: die eerst, zodat dit zending 2 wordt
        if ($order->shipments()->doesntExist()) {
            $order->recordFirstShipment($order->delivery_type === 'pickup');
        }

        return $order->shipments()->whereNull('shipped_at')->first()
            ?? $order->shipments()->create([
                'sequence' => ((int) $order->shipments()->max('sequence')) + 1,
                'delivery_type' => $order->delivery_type === 'pickup' ? 'pickup' : 'shipping',
            ]);
    }

    /**
     * Update order status (bijv. naar shipped)
     */
    public function updateStatus(Request $request, string $orderNumber)
    {
        $request->validate([
            'status' => 'required|in:paid,processing,shipped,delivered,cancelled',
            'track_trace' => 'nullable|string|max:50',
            'pickup' => 'nullable|boolean',
        ]);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $data = ['status' => $request->input('status')];
        $isPickup = $request->boolean('pickup');

        $shouldSendEmail = false;

        if ($request->input('status') === 'shipped') {
            $data['shipped_at'] = now();
            if (!$isPickup && $request->input('track_trace')) {
                $data['track_trace'] = $request->input('track_trace');
            } elseif (!$isPickup && $order->postnl_barcode) {
                // Leeg veld terwijl er een PostNL-label is: dan geldt de code van dat label
                $data['track_trace'] = $order->postnl_barcode;
            }
            $shouldSendEmail = true;
        }

        // EERST updaten
        $order->update($data);

        // Refresh om de nieuwe waarden te laden
        $order->refresh();

        if ($request->input('status') === 'shipped') {
            $order->recordFirstShipment($isPickup);
        }

        // DAN pas email verzenden
        if ($shouldSendEmail) {
            try {
                if ($isPickup) {
                    \Illuminate\Support\Facades\Mail::to($order->customer_email)
                        ->send(new \App\Mail\OrderReadyForPickup($order));
                } else {
                    \Illuminate\Support\Facades\Mail::to($order->customer_email)
                        ->send(new \App\Mail\OrderShipped($order));
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('E-mail mislukt: ' . $e->getMessage());
                return redirect()->back()->with('error', 'Status bijgewerkt, maar email kon niet worden verzonden: ' . $e->getMessage());
            }
        }

        if ($shouldSendEmail) {
            $mail = $isPickup ? 'Afhaalmail' : 'Verzendmail';
            return redirect()->back()->with('success', "{$orderNumber}: {$mail} verstuurd naar {$order->customer_email}.");
        }

        return redirect()->back()->with('success', 'Status bijgewerkt naar: ' . $request->input('status'));
    }

    /** Wat in een definitieve maandrapportage staat, moet 7 jaar terug te vinden zijn. */
    private static function reportedMessage(array $numbers): string
    {
        return implode(', ', $numbers).' '.(count($numbers) === 1 ? 'staat' : 'staan').' in een definitieve maandrapportage. Er is niets verwijderd. Gebruik Archiveren: dan gaat de PDF van de klant weg en blijft de administratie kloppen.';
    }

    /**
     * Verwijder een enkele bestelling
     */
    public function destroy(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        if (FinancialReport::finalWith($orderNumber)) {
            return redirect()->back()->with('error', self::reportedMessage([$orderNumber]));
        }

        $order->deleteFiles();
        $order->delete();

        return redirect()->back()->with('success', "Bestelling {$orderNumber} verwijderd.");
    }

    /**
     * Verwijder meerdere bestellingen tegelijk
     */
    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'order_numbers' => 'required|array|min:1',
            'order_numbers.*' => 'string',
        ]);

        $orders = Order::whereIn('order_number', $request->input('order_numbers'))->get();
        $reported = $orders->pluck('order_number')->filter(fn ($number) => FinancialReport::finalWith($number));
        if ($reported->isNotEmpty()) {
            return redirect()->back()->with('error', self::reportedMessage($reported->all()));
        }

        foreach ($orders as $order) {
            $order->deleteFiles();
            $order->delete();
        }

        $count = $orders->count();
        return redirect()->back()->with('success', "{$count} bestelling(en) verwijderd.");
    }

    /**
     * Archiveer meerdere bestellingen: de order (en factuur) blijft bewaard voor de
     * fiscale bewaarplicht, de PDF, inslag en thumbnail gaan weg zoals de privacyverklaring belooft.
     */
    public function bulkArchive(Request $request)
    {
        $request->validate([
            'order_numbers' => 'required|array|min:1',
            'order_numbers.*' => 'string',
        ]);

        $orders = Order::whereIn('order_number', $request->input('order_numbers'))
            ->whereNull('archived_at')
            ->get();

        foreach ($orders as $order) {
            $order->archive();
        }

        $count = $orders->count();
        return redirect()->back()->with('success', "{$count} bestelling(en) gearchiveerd. De PDF's zijn verwijderd, de ordergegevens blijven bewaard.");
    }

    /**
     * Zet gearchiveerde bestellingen terug in het overzicht (zonder PDF)
     */
    public function bulkUnarchive(Request $request)
    {
        $request->validate([
            'order_numbers' => 'required|array|min:1',
            'order_numbers.*' => 'string',
        ]);

        $count = Order::whereIn('order_number', $request->input('order_numbers'))
            ->whereNotNull('archived_at')
            ->update(['archived_at' => null]);

        return redirect()->back()->with('success', "{$count} bestelling(en) teruggezet uit het archief.");
    }

    /**
     * Maak een factuur aan voor een order (op verzoek van klant)
     */
    public function createInvoice(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if (!$order->isPaid()) {
            return redirect()->back()->with('error', 'Factuur kan alleen worden aangemaakt voor betaalde bestellingen.');
        }

        try {
            $invoice = InvoiceService::createForOrder($order);

            // Stuur factuur per e-mail naar de klant
            try {
                Mail::to($order->customer_email, $order->customer_name)
                    ->send(new InvoiceMail($invoice, $order));
                Log::info("Factuur {$invoice->invoice_number} gemaild naar {$order->customer_email}");
            } catch (\Exception $e) {
                Log::error("Factuur e-mail mislukt voor {$orderNumber}: " . $e->getMessage());
                return redirect()->back()->with('error', "Factuur {$invoice->invoice_number} aangemaakt, maar e-mail kon niet worden verzonden: " . $e->getMessage());
            }

            return redirect()->back()->with('success', "Factuur {$invoice->invoice_number} aangemaakt en gemaild naar {$order->customer_email}.");
        } catch (\Exception $e) {
            Log::error("Invoice creation failed for {$orderNumber}: " . $e->getMessage());
            return redirect()->back()->with('error', 'Factuur aanmaken mislukt: ' . $e->getMessage());
        }
    }

    /**
     * Verstuur factuur nogmaals per e-mail
     */
    public function resendInvoice(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

        try {
            Mail::to($order->customer_email, $order->customer_name)
                ->send(new InvoiceMail($invoice, $order));
            Log::info("Factuur {$invoice->invoice_number} opnieuw gemaild naar {$order->customer_email}");
            return redirect()->back()->with('success', "Factuur {$invoice->invoice_number} opnieuw verstuurd naar {$order->customer_email}.");
        } catch (\Exception $e) {
            Log::error("Factuur hermail mislukt voor {$orderNumber}: " . $e->getMessage());
            return redirect()->back()->with('error', 'E-mail kon niet worden verzonden: ' . $e->getMessage());
        }
    }

    /**
     * Download factuur PDF
     */
    public function downloadInvoice(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

        if (!$invoice->pdf_path || !Storage::disk('local')->exists($invoice->pdf_path)) {
            abort(404, 'Factuur PDF niet gevonden');
        }

        $filename = 'Factuur_' . $invoice->invoice_number . '.pdf';

        return Storage::disk('local')->download($invoice->pdf_path, $filename);
    }

    /**
     * Download creditnota PDF
     */
    public function downloadCreditNote(string $creditNumber)
    {
        $creditNote = CreditNote::where('credit_number', $creditNumber)->firstOrFail();

        if (!$creditNote->pdf_path || !Storage::disk('local')->exists($creditNote->pdf_path)) {
            abort(404, 'Creditnota PDF niet gevonden');
        }

        return Storage::disk('local')->download($creditNote->pdf_path, 'Creditnota_' . $creditNote->credit_number . '.pdf');
    }

    /**
     * Maandelijks facturatieoverzicht (eigen administratie)
     */
    public function monthlySummary(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        $month = (int) $request->input('month', now()->month);

        // Valideer
        if ($month < 1 || $month > 12 || $year < 2024 || $year > 2100) {
            return redirect()->back()->with('error', 'Ongeldige maand of jaar.');
        }

        try {
            $pdfData = MonthlyInvoiceSummaryService::generate($year, $month);
            $filename = MonthlyInvoiceSummaryService::filename($year, $month);

            return response($pdfData, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        } catch (\Exception $e) {
            Log::error("Monthly summary generation failed: " . $e->getMessage());
            return redirect()->back()->with('error', 'Overzicht genereren mislukt: ' . $e->getMessage());
        }
    }
}
