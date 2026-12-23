<?php

namespace App\Http\Controllers;

use App\Mail\AdminOrderNotification;
use App\Mail\OrderConfirmation;
use App\Mail\OrderShipped;
use App\Mail\PaymentFailed;
use App\Models\Order;
use App\Rules\SafeEmail;
use App\Services\BookletImpositionService;
use App\Services\CreditNoteService;
use App\Services\MirroredBleedService;
use App\Services\OrderThumbnailService;
use App\Services\PdfFormatValidator;
use App\Services\PdfPageCounter;
use App\Services\PurchaseTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mollie\Laravel\Facades\Mollie;

class OrderController extends Controller
{
    /**
     * Maximaal aantal pagina's voor een geniet boekje (gelijk aan het formulier)
     */
    public const MAX_BOOKLET_PAGES = 64;

    /**
     * Toon de homepage / bestelformulier
     */
    public function index()
    {
        return view('welcome');
    }

    /**
     * Bereken prijs voor AJAX request - analyseert PDF
     */
    public function calculatePrice(Request $request)
    {
        $request->validate([
            'pdf' => 'required|file|mimes:pdf|max:102400',
        ]);

        try {
            $pdf = $request->file('pdf');

            // Tel paginas
            $pageCount = (new PdfPageCounter())->count($pdf->getRealPath());

            // Valideer formaat via PdfFormatValidator (TrimBox > CropBox > BleedBox > MediaBox)
            $validator = new PdfFormatValidator();
            $formatResult = $validator->validate($pdf->getRealPath());

            if (!$formatResult['valid']) {
                return response()->json([
                    'success' => false,
                    'format_rejected' => true,
                    'message' => $formatResult['reason'] ?? 'Dit bestand heeft een afwijkend formaat.',
                    'detected_width_mm' => $formatResult['detected_width_mm'],
                    'detected_height_mm' => $formatResult['detected_height_mm'],
                    'box_used' => $formatResult['box_used'],
                ], 422);
            }

            $format = $formatResult['format'];

            return response()->json([
                'success' => true,
                'page_count' => $pageCount,
                'format' => $format,
                'standard' => $formatResult['standard'],
                'booklet_allowed' => $formatResult['booklet_allowed'],
                'width_mm' => $formatResult['detected_width_mm'],
                'height_mm' => $formatResult['detected_height_mm'],
                'has_bleed' => $formatResult['has_bleed'],
                'bleed_mm' => $formatResult['bleed_mm'],
                // Zonder afloop: kunnen wij de rand aanvullen (gespiegeld)?
                'bleed_fixable' => !$formatResult['has_bleed']
                    && app(MirroredBleedService::class)->canAddBleed($pdf->getRealPath()),
            ]);
        } catch (\Exception $e) {
            Log::error('PDF analyse error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Kon PDF niet analyseren'
            ], 400);
        }
    }

    /**
     * Maak een nieuwe bestelling en start betaling
     */
    public function store(Request $request)
    {
        $request->validate([
            'pdf' => 'required|file|mimes:pdf|max:102400', // Max 100MB, gelijk aan de prijsberekening en het formulier
            // page_count en format van de browser zijn alleen informatief: de
            // prijs wordt berekend op wat de server zelf in de PDF telt
            'page_count' => 'nullable|integer|min:1',
            // format komt uit de servercontrole van de PDF; dit veld is alleen informatief
            'format' => 'nullable|string|max:20',
            // has_bleed en bleed_mm komen uit de servercontrole van de PDF
            'has_bleed' => 'boolean',
            'bleed_mm' => 'nullable|numeric',
            'binding_type' => 'required|in:booklet,loose',
            'print_side' => 'required|in:single,double',
            // Losse pagina's mogen in een grotere oplage dan boekjes
            'quantity' => 'required|integer|min:1|max:' . Order::maxQuantity($request->input('binding_type')),
            'delivery_type' => 'required|in:shipping,pickup',
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', new SafeEmail],
            'phone' => 'nullable|string|max:20',
            'street' => 'required|string|max:255',
            'number' => 'required|string|max:20',
            'addition' => 'nullable|string|max:20',
            'postcode' => 'required|string|regex:/^\d{4}\s?[A-Za-z]{2}$/',
            'city' => 'required|string|max:255',
            'promo_code' => 'nullable|string|max:50',
            'blank_pages_accepted' => 'boolean',
            'no_bleed_accepted' => 'boolean',
            'add_bleed' => 'boolean',
        ]);

        // Analyseer de PDF zelf, zodat de prijs niet van invoer uit de browser afhangt
        $pdfPath = $request->file('pdf')->getRealPath();
        $formatResult = (new PdfFormatValidator())->validate($pdfPath);
        if (!$formatResult['valid']) {
            return response()->json([
                'success' => false,
                'message' => $formatResult['reason'] ?? 'Dit bestand heeft een afwijkend formaat.',
                'errors' => ['pdf' => [$formatResult['reason'] ?? 'Afwijkend formaat.']],
            ], 422);
        }
        $format = $formatResult['format'];
        $pageCount = (new PdfPageCounter())->count($pdfPath);
        $bindingType = $request->input('binding_type');

        if ($bindingType === 'booklet' && !$formatResult['booklet_allowed']) {
            return response()->json([
                'success' => false,
                'message' => 'Dit formaat is te groot voor een geniet boekje (max. '
                    . PdfFormatValidator::BOOKLET_MAX_WIDTH_MM . ' × ' . PdfFormatValidator::BOOKLET_MAX_HEIGHT_MM
                    . ' mm per pagina). Kies losse pagina\'s.',
                'errors' => ['binding_type' => ['Formaat te groot voor een boekje.']],
            ], 422);
        }

        if ($bindingType === 'booklet' && $pageCount > self::MAX_BOOKLET_PAGES) {
            return response()->json([
                'success' => false,
                'message' => 'Een geniet boekje kan maximaal ' . self::MAX_BOOKLET_PAGES . ' pagina\'s hebben. Kies losse pagina\'s.',
                'errors' => ['binding_type' => ['Te veel pagina\'s voor een boekje.']],
            ], 422);
        }

        // Grote bestellingen (veel vellen) lopen via de mail, niet via de site
        $maxQuantity = Order::maxQuantityFor($pageCount, $format, $bindingType, $request->input('print_side'));
        if ((int) $request->input('quantity') > $maxQuantity) {
            return response()->json([
                'success' => false,
                'message' => "Van deze PDF bestel je online maximaal {$maxQuantity} exemplaren. Wil je er meer, mail dan naar info@printmijnpdf.nl.",
                'errors' => ['quantity' => ['Te veel exemplaren voor een online bestelling.']],
            ], 422);
        }

        $blankPages = Order::blankPagesNeeded($pageCount, $bindingType);
        // Zonder afloop kiest de klant: wij vullen de rand aan, of we snijden iets kleiner
        $addBleed = !$formatResult['has_bleed'] && $request->boolean('add_bleed');
        if (!$formatResult['has_bleed'] && !$addBleed && !$request->boolean('no_bleed_accepted')) {
            return response()->json([
                'success' => false,
                'message' => 'Je PDF heeft geen afloop. Kies bovenaan of we de rand aanvullen of je drukwerk iets kleiner snijden.',
                'errors' => ['no_bleed_accepted' => ['Bevestiging voor PDF zonder afloop ontbreekt.']],
            ], 422);
        }

        // Niet op de browser vertrouwen: formuliervelden zouden bij het aanvullen verdwijnen
        if ($addBleed && !app(MirroredBleedService::class)->canAddBleed($pdfPath)) {
            return $this->bleedFailed();
        }

        if ($blankPages > 0 && !$request->boolean('blank_pages_accepted')) {
            return response()->json([
                'success' => false,
                'message' => "Een boekje bestaat uit een veelvoud van 4 pagina's. Bevestig dat we {$blankPages} blanco pagina's aan het eind toevoegen.",
                'errors' => ['blank_pages_accepted' => ['Bevestiging voor blanco pagina\'s ontbreekt.']],
            ], 422);
        }

        try {
            // Upload PDF
            $pdf = $request->file('pdf');
            $originalName = $pdf->getClientOriginalName();
            $storedName = time() . '_' . uniqid() . '.pdf';

            if ($addBleed) {
                // We bewaren alleen de versie met afloop: binnen de snijlijn is die gelijk aan het origineel
                $path = 'pdfs/' . $storedName;
                Storage::disk('local')->makeDirectory('pdfs');
                try {
                    app(MirroredBleedService::class)->addBleed($pdfPath, Storage::disk('local')->path($path));
                } catch (\Throwable $e) {
                    Log::error('Afloop aanvullen mislukt voor ' . $originalName . ': ' . $e->getMessage());
                    Storage::disk('local')->delete($path);

                    return $this->bleedFailed();
                }
            } else {
                $path = $pdf->storeAs('pdfs', $storedName, 'local');
            }

            // Valideer kortingscode
            $promoCode = $request->input('promo_code') ? strtoupper(str_replace(' ', '', $request->input('promo_code'))) : null;
            if ($promoCode) {
                $promoCodes = config('pricing.promo_codes', []);
                $promo = $promoCodes[$promoCode] ?? null;
                if (!$promo || !($promo['active'] ?? false)) {
                    $promoCode = null; // Ongeldige of inactieve code negeren
                }
            }

            // Bereken prijzen (binding_type en delivery_type bepalen kosten)
            $prices = Order::calculatePrice(
                $pageCount,
                $format,
                $bindingType,
                $request->input('delivery_type'),
                $request->input('quantity'),
                $promoCode
            );

            // Maak order
            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'status' => 'pending',
                'pdf_original_name' => $originalName,
                'pdf_stored_name' => $storedName,
                'pdf_path' => $path,
                'page_count' => $pageCount,
                'blank_pages' => $blankPages,
                'format' => $format,
                'trim_width_mm' => $formatResult['standard'] ? null : $formatResult['detected_width_mm'],
                'trim_height_mm' => $formatResult['standard'] ? null : $formatResult['detected_height_mm'],
                'has_bleed' => $formatResult['has_bleed'] || $addBleed,
                'bleed_mm' => $addBleed ? MirroredBleedService::BLEED_MM : (int) round($formatResult['bleed_mm']),
                'bleed_added' => $addBleed,
                'binding_type' => $bindingType,
                'print_side' => $request->input('print_side'),
                'quantity' => $request->input('quantity'),
                'promo_code' => $promoCode,
                'price_startup' => $prices['startup'],
                'price_pages' => $prices['pages'],
                'price_binding' => $prices['binding'],
                'price_shipping' => $prices['shipping'],
                'price_discount' => $prices['discount'],
                'price_total' => $prices['total'],
                'customer_name' => $request->input('name'),
                'customer_email' => $request->input('email'),
                'customer_phone' => $request->input('phone'),
                'address_street' => $request->input('street'),
                'address_number' => $request->input('number'),
                'address_addition' => $request->input('addition'),
                'address_postcode' => strtoupper(str_replace(' ', '', $request->input('postcode'))),
                'address_city' => $request->input('city'),
                'delivery_type' => $request->input('delivery_type'),
            ] + $this->attribution($request));

            // Pagina 1 als PNG uit de browser, voor de bevestigingsmail (optioneel)
            OrderThumbnailService::store($order, $request->file('pdf_thumbnail'));

            // Maak Mollie betaling
            $payment = Mollie::api()->payments->create([
                'amount' => [
                    'currency' => 'EUR',
                    'value' => number_format($prices['total'] / 100, 2, '.', ''),
                ],
                'description' => "PrintMijnPDF - {$order->order_number}",
                'redirectUrl' => route('order.complete', $order->order_number),
                'webhookUrl' => route('webhook.mollie'),
                'metadata' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                ],
                'method' => 'ideal',
            ]);

            // Sla Mollie payment ID op
            $order->update(['mollie_payment_id' => $payment->id]);

            // Redirect naar Mollie checkout
            return response()->json([
                'success' => true,
                'redirect_url' => $payment->getCheckoutUrl(),
            ]);

        } catch (\Mollie\Api\Exceptions\MollieException $e) {
            // MollieException is de wortel van alles wat de SDK gooit. Vóór
            // mollie-api-php v4 was ApiException die wortel; sindsdien valt
            // alles wat de SDK als netwerkfout ziet erbuiten
            // (RequestTimeoutException, en daarmee ook een storing bij Mollie).
            // Met alleen ApiException kwam zo'n fout in het vangnet onderaan
            // terecht: de klant kreeg dan nog steeds een nette melding, maar de
            // algemene ("Er ging iets mis"), en in het log stond "Order
            // creation failed" zonder dat Mollie als oorzaak bleek.
            Log::error('Mollie API error: ' . $e->getMessage(), [
                'class' => get_class($e),
                'code' => $e->getCode(),
                'field' => method_exists($e, 'getField') ? $e->getField() : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Betaling kon niet worden gestart. Probeer het opnieuw of neem contact op.',
            ], 500);
        } catch (\Exception $e) {
            Log::error('Order creation failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Er ging iets mis. Probeer het opnieuw.',
            ], 500);
        }
    }

    /**
     * Mollie webhook voor betalingsupdates
     */
    public function webhook(Request $request)
    {
        try {
            $paymentId = $request->input('id');
            
            if (!$paymentId) {
                return response('No payment ID', 400);
            }

            $payment = Mollie::api()->payments->get($paymentId);
            $orderId = $payment->metadata->order_id ?? null;

            if (!$orderId) {
                Log::warning("Mollie webhook: No order_id in metadata for payment {$paymentId}");
                return response('OK');
            }

            $order = Order::find($orderId);

            if (!$order) {
                Log::warning("Mollie webhook: Order not found for ID {$orderId}");
                return response('OK');
            }

            $this->rememberPaymentMode($order, $payment);

            // Update order status gebaseerd op Mollie status
            if ($payment->isPaid()) {
                if ($order->status === 'pending') {
                    $order->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                    ]);

                    Log::info("Order {$order->order_number} marked as paid");
                }

                $this->markQuotePaid($order);

                // Los van de status: complete() kan de order al op 'paid' hebben
                // gezet voordat deze webhook binnenkwam. De atomaire claim op
                // paid_processed_at zorgt dat dit precies één keer gebeurt.
                if ($order->status !== 'cancelled' && $this->claimPaidProcessing($order)) {
                    // Eerst de mails, dan pas de inslag. Een geheugentekort of
                    // time-out bij een zware PDF is fataal en vangt geen catch op;
                    // de claim staat dan al, dus een latere webhook mailt niet meer.
                    // De inslag is ook vanuit de admin opnieuw te maken.
                    $this->sendConfirmationEmail($order);
                    $this->notifyAdmin($order);

                    // Maak de inslag (boekje of cut & stack). Maatwerk verwerkt de
                    // admin zelf; de inslag is daar vanuit de admin te maken als het past.
                    if (! $order->isCustomQuote()) {
                        $this->createImposition($order);
                    }
                }
            } elseif ($payment->isCanceled() || $payment->isExpired() || $payment->isFailed()) {
                // Gebruik alleen 'cancelled' (database ENUM ondersteunt geen 'expired'/'failed')
                if ($order->status === 'pending') {
                    $order->update(['status' => 'cancelled']);
                    $this->sendPaymentFailedEmail($order);
                    Log::info("Order {$order->order_number} payment failed/cancelled/expired");
                }
            }

            // Mollie roept dezelfde webhook aan bij een terugbetaling; de betaling
            // blijft dan 'paid'. Creditnota maken, de order zelf loopt gewoon door.
            // Ook bij een order die na de betaling is geannuleerd: juist die wordt terugbetaald.
            if ($order->isPaid() || ($order->status === 'cancelled' && $order->paid_at !== null)) {
                CreditNoteService::syncRefunds($order, $payment);
            }

            return response('OK');

        } catch (\Exception $e) {
            Log::error('Mollie webhook error: ' . $e->getMessage());
            return response('Error', 500);
        }
    }

    /**
     * Pagina na succesvolle betaling
     * Check direct bij Mollie voor actuele status
     */
    public function complete(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // Check direct bij Mollie voor actuele status (webhook kan vertraagd zijn)
        if ($order->mollie_payment_id) {
            try {
                $payment = Mollie::api()->payments->get($order->mollie_payment_id);
                $this->rememberPaymentMode($order, $payment);

                if ($payment->isPaid() && $order->status === 'pending') {
                    $order->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                    ]);
                    $order->refresh();
                    $this->markQuotePaid($order);

                    // Emails worden via de webhook verstuurd, niet hier
                    // (voorkomt dubbele emails bij race condition)
                    
                } elseif ($payment->isCanceled() || $payment->isExpired() || $payment->isFailed()) {
                    // Update status als nog pending - gebruik alleen 'cancelled' (database ENUM)
                    if ($order->status === 'pending') {
                        $order->update(['status' => 'cancelled']);
                        $order->refresh();
                    }
                    
                    // Stuur de mislukte betaling email (claim voorkomt dubbele)
                    $this->sendPaymentFailedEmail($order);
                }
            } catch (\Exception $e) {
                Log::error("Error checking Mollie status for {$orderNumber}: " . $e->getMessage());
            }
        }
        
        // Als status al cancelled is, stuur alsnog email (claim voorkomt dubbele)
        if ($order->status === 'cancelled') {
            $this->sendPaymentFailedEmail($order);
        }

        // Alleen de eerste pagina die de aankoop claimt, stuurt het GA4-event
        $trackPurchase = PurchaseTracking::ready() && PurchaseTracking::claim($order);

        return view('order.complete', [
            'order' => $order,
            'trackPurchase' => $trackPurchase,
            'purchaseEvent' => $trackPurchase ? PurchaseTracking::eventParams($order) : null,
            'purchaseToken' => $trackPurchase ? PurchaseTracking::token($order) : null,
            'testOrder' => PurchaseTracking::isTestOrder($order),
        ]);
    }

    /**
     * De bevestigingspagina meldt dat gtag het aankoopevent heeft afgehandeld.
     * Geen CSRF (de klant kan uren later terugkeren met een verlopen sessie);
     * het HMAC-token komt alleen van de pagina die de server zelf rendert.
     */
    public function confirmPurchaseTracked(Request $request, string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $recorded = PurchaseTracking::ready()
            && PurchaseTracking::handled($order, (string) $request->input('token', ''));

        return response()->json(['recorded' => $recorded]);
    }

    /** Mollie meldt 'live' of 'test'; een testbetaling is geen omzet. */
    private function rememberPaymentMode(Order $order, $payment): void
    {
        $mode = $payment->mode ?? null;

        // Vóór de migratie bestaat de kolom niet; de webhook moet dan gewoon doorwerken
        if (! PurchaseTracking::ready()) {
            return;
        }

        if ($order->payment_mode === null && in_array($mode, ['live', 'test'], true)) {
            $order->update(['payment_mode' => $mode]);
        }
    }

    /**
     * Bekijk order status
     */
    public function status(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        return view('order.status', compact('order'));
    }

    private function bleedFailed()
    {
        return response()->json([
            'success' => false,
            'message' => 'We konden de rand van je PDF niet automatisch aanvullen. Kies bovenaan "Iets kleiner snijden", of upload een PDF met afloop.',
            'errors' => ['add_bleed' => ['Afloop aanvullen mislukt.']],
        ], 422);
    }

    /**
     * Herkomst zoals de browser hem meestuurt (partials/attribution.blade.php), ruw bewaard.
     * Geen standaardwaarden: wat ontbreekt blijft leeg. Alleen ingekort tot de kolombreedte,
     * zodat een lange UTM-waarde nooit een bestelling laat mislukken.
     */
    private function attribution(Request $request): array
    {
        $text = function (string $key, int $max) use ($request): ?string {
            $value = $request->input('attribution_' . $key);
            if (!is_string($value) || trim($value) === '') {
                return null;
            }
            return mb_substr(trim($value), 0, $max);
        };

        $landing = $text('landing_page', 255);

        return [
            'utm_source' => $text('utm_source', 100),
            'utm_medium' => $text('utm_medium', 100),
            'utm_campaign' => $text('utm_campaign', 255),
            'utm_term' => $text('utm_term', 255),
            'utm_content' => $text('utm_content', 255),
            'gclid' => $text('gclid', 255),
            'fbclid' => $text('fbclid', 255),
            'msclkid' => $text('msclkid', 255),
            // Alleen een pad op deze site, zonder querystring
            'landing_page' => $landing !== null && str_starts_with($landing, '/') && !str_starts_with($landing, '//')
                ? strtok($landing, '?#')
                : null,
            'referrer' => $this->sanitizeReferrer($request->input('attribution_referrer')),
        ];
    }

    private function sanitizeReferrer(mixed $referrer): ?string
    {
        if (!is_string($referrer) || !filter_var($referrer, FILTER_VALIDATE_URL)
            || !in_array(parse_url($referrer, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }
        return substr($referrer, 0, 500);
    }

    /**
     * Markeer order als verzonden en stuur track & trace mail
     * Gebruik: POST /admin/orders/{orderNumber}/ship met track_trace in body
     */
    public function ship(Request $request, string $orderNumber)
    {
        $request->validate([
            'track_trace' => 'required|string|max:50',
        ]);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        if ($order->status !== 'paid' && $order->status !== 'processing') {
            return response()->json([
                'success' => false,
                'message' => 'Order kan alleen worden verzonden als deze betaald is.',
            ], 400);
        }

        $order->update([
            'status' => 'shipped',
            'track_trace' => $request->input('track_trace'),
            'shipped_at' => now(),
        ]);

        $order->recordFirstShipment(false);

        // Stuur verzendnotificatie email
        $this->sendShippedEmail($order);

        Log::info("Order {$order->order_number} shipped with track & trace: {$order->track_trace}");

        return response()->json([
            'success' => true,
            'message' => 'Order gemarkeerd als verzonden. Klant heeft een email ontvangen.',
        ]);
    }

    /**
     * Claim de verwerking na betaling; true voor precies één aanroep per order
     */
    /**
     * Maatwerk: het prijsvoorstel staat op betaald zodra een van zijn orders betaald is.
     * Daarna kan de klant er niet nog eens voor betalen.
     */
    protected function markQuotePaid(Order $order): void
    {
        $quote = $order->quoteRequest;
        if ($quote === null) {
            return;
        }

        if ($quote->isPaid()) {
            if ($quote->order_id !== $order->id) {
                Log::warning("Prijsvoorstel {$quote->reference} is twee keer betaald: {$quote->order?->order_number} en {$order->order_number}");
            }

            return;
        }

        $quote->update([
            'status' => \App\Models\QuoteRequest::STATUS_PAID,
            'order_id' => $order->id,
            'paid_at' => now(),
        ]);

        Log::info("Prijsvoorstel {$quote->reference} betaald met order {$order->order_number}");
    }

    protected function claimPaidProcessing(Order $order): bool
    {
        $claimed = Order::whereKey($order->id)
            ->whereNull('paid_processed_at')
            ->update(['paid_processed_at' => now()]) === 1;

        $order->refresh();

        return $claimed;
    }

    /**
     * Stuur bevestigingsmail naar klant (met dubbele-email preventie)
     */
    protected function sendConfirmationEmail(Order $order)
    {
        // Voorkom dubbele emails met cache
        $cacheKey = "confirmation_email_sent_{$order->id}";
        
        if (Cache::has($cacheKey)) {
            Log::info("Confirmation email already sent for order {$order->order_number}, skipping");
            return;
        }
        
        try {
            Mail::to($order->customer_email, $order->customer_name)
                ->send(new OrderConfirmation($order));
            
            // Markeer als verzonden voor 24 uur
            Cache::put($cacheKey, true, now()->addHours(24));
                
            Log::info("Confirmation email sent for order {$order->order_number}");
        } catch (\Exception $e) {
            Log::error("Failed to send confirmation email for order {$order->order_number}: " . $e->getMessage());
        }
    }

    /**
     * Stuur verzendnotificatie email naar klant
     */
    protected function sendShippedEmail(Order $order)
    {
        try {
            Mail::to($order->customer_email, $order->customer_name)
                ->send(new OrderShipped($order));
                
            Log::info("Shipped email sent for order {$order->order_number}");
        } catch (\Exception $e) {
            Log::error("Failed to send shipped email for order {$order->order_number}: " . $e->getMessage());
        }
    }

    /**
     * Notificeer admin over nieuwe betaalde order (met dubbele-email preventie)
     */
    protected function notifyAdmin(Order $order)
    {
        // Voorkom dubbele admin notificaties met cache
        $cacheKey = "admin_notified_{$order->id}";
        
        if (Cache::has($cacheKey)) {
            Log::info("Admin already notified for order {$order->order_number}, skipping");
            return;
        }
        
        try {
            $adminEmail = config('mail.admin_email', 'info@printmijnpdf.nl');

            Mail::to($adminEmail)
                ->send(new AdminOrderNotification($order));
            
            // Markeer als verzonden voor 24 uur
            Cache::put($cacheKey, true, now()->addHours(24));
            
            Log::info("Admin notified for order {$order->order_number}");
        } catch (\Exception $e) {
            Log::error("Failed to notify admin for order {$order->order_number}: " . $e->getMessage());
        }
    }

    /**
     * Stuur email bij mislukte betaling (met dubbele-email preventie)
     */
    protected function sendPaymentFailedEmail(Order $order)
    {
        // Voorkom dubbele emails: een atomaire claim in de database overleeft,
        // anders dan de cache, een cache:clear en de 24-uursgrens
        $claimed = Order::whereKey($order->id)
            ->whereNull('payment_failed_mailed_at')
            ->update(['payment_failed_mailed_at' => now()]) === 1;

        if (!$claimed) {
            Log::info("Payment failed email already sent for order {$order->order_number}, skipping");
            return;
        }

        try {
            Mail::to($order->customer_email, $order->customer_name)
                ->send(new PaymentFailed($order));

            Log::info("Payment failed email sent for order {$order->order_number}");
        } catch (\Exception $e) {
            Log::error("Failed to send payment failed email for order {$order->order_number}: " . $e->getMessage());
        }
    }

    /**
     * Maak de inslag voor betaalde orders: boekje (saddle stitch) of cut & stack
     */
    protected function createImposition(Order $order)
    {
        try {
            $impositionService = app(BookletImpositionService::class);
            $result = $impositionService->createImposition($order);
            
            if ($result['success']) {
                Log::info("Imposition created for order {$order->order_number}: {$result['path']}");
            } else {
                Log::warning("Imposition failed for order {$order->order_number}: {$result['message']}");
            }
        } catch (\Exception $e) {
            Log::error("Imposition error for order {$order->order_number}: " . $e->getMessage());
        }
    }

    /**
     * Formatteer prijs
     */
    protected function formatPrice(int $cents): string
    {
        return '€ ' . number_format($cents / 100, 2, ',', '.');
    }
}
