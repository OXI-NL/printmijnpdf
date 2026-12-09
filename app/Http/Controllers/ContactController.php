<?php

namespace App\Http\Controllers;

use App\Mail\ContactQuestion;
use App\Mail\CustomFormatRequest;
use App\Models\QuoteRequest;
use App\Rules\SafeEmail;
use App\Services\PdfFormatValidator;
use App\Services\PdfPageCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class ContactController extends Controller
{
    public function send(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', new SafeEmail],
            'question' => 'required|string|max:2000',
        ]);

        // Mail naar PrintMijnPDF
        Mail::to('info@printmijnpdf.nl')
            ->send(new ContactQuestion(
                $validated['name'],
                $validated['email'],
                $validated['question'],
                isCustomerCopy: false,
            ));

        // Kopie naar klant
        Mail::to($validated['email'])
            ->send(new ContactQuestion(
                $validated['name'],
                $validated['email'],
                $validated['question'],
                isCustomerCopy: true,
            ));

        return response()->json(['success' => true]);
    }

    public function sendCustomFormat(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', new SafeEmail],
            'phone' => 'required|string|max:20',
            'pdf' => 'required|file|mimes:pdf|max:102400',
            'quantity' => 'nullable|integer|min:1|max:100000',
            'note' => 'nullable|string|max:2000',
        ], [
            'name.required' => 'Vul je naam in.',
            'email.required' => 'Vul je e-mailadres in.',
            'email.email' => 'Vul een geldig e-mailadres in.',
            'phone.required' => 'Vul je telefoonnummer in.',
            'pdf.required' => 'Upload je PDF-bestand.',
            'pdf.mimes' => 'Alleen PDF-bestanden zijn toegestaan.',
            'pdf.max' => 'Het bestand is te groot (max 100 MB).',
            'quantity.integer' => 'Vul een aantal in, bijvoorbeeld 10.',
            'quantity.min' => 'Vul een aantal in, bijvoorbeeld 10.',
            'note.max' => 'Je toelichting is te lang (max 2000 tekens).',
        ]);

        try {
            $pdf = $request->file('pdf');
            $originalName = $pdf->getClientOriginalName();
            $storedName = 'custom_' . time() . '_' . uniqid() . '.pdf';
            $path = $pdf->storeAs('pdfs/custom-format', $storedName, 'local');

            $quote = $this->storeQuoteRequest($validated, $originalName, $path);

            // Mail naar PrintMijnPDF (met PDF-bijlage en link naar de aanvraag in de admin)
            Mail::to('info@printmijnpdf.nl')
                ->send(new CustomFormatRequest(
                    $validated['name'],
                    $validated['email'],
                    $validated['phone'],
                    isCustomerCopy: false,
                    pdfPath: $path,
                    pdfOriginalName: $originalName,
                    quote: $quote,
                ));

            // Kopie naar klant (zonder bijlage)
            Mail::to($validated['email'])
                ->send(new CustomFormatRequest(
                    $validated['name'],
                    $validated['email'],
                    $validated['phone'],
                    isCustomerCopy: true,
                ));

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('Custom format request failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Er ging iets mis bij het verzenden. Probeer het opnieuw.',
            ], 500);
        }
    }

    /**
     * Leg de aanvraag vast voor de admin. Mislukt dat, dan gaan de mails toch
     * door: de klant mag hier nooit op een foutmelding uitkomen.
     */
    private function storeQuoteRequest(array $validated, string $originalName, string $path): ?QuoteRequest
    {
        try {
            $fullPath = Storage::disk('local')->path($path);

            try {
                $pageCount = (new PdfPageCounter())->count($fullPath);
            } catch (\Throwable) {
                $pageCount = null;
            }

            $format = (new PdfFormatValidator())->validate($fullPath);

            return QuoteRequest::create([
                'status' => QuoteRequest::STATUS_NEW,
                'customer_name' => $validated['name'],
                'customer_email' => $validated['email'],
                'customer_phone' => $validated['phone'],
                'requested_quantity' => $validated['quantity'] ?? null,
                'customer_note' => $validated['note'] ?? null,
                'pdf_original_name' => $originalName,
                'pdf_path' => $path,
                'page_count' => $pageCount > 0 ? $pageCount : null,
                'detected_width_mm' => $format['detected_width_mm'],
                'detected_height_mm' => $format['detected_height_mm'],
                'rejection_reason' => $format['valid'] ? null : mb_substr((string) $format['reason'], 0, 500),
            ]);
        } catch (\Throwable $e) {
            Log::error('Aanvraag afwijkend formaat niet opgeslagen: ' . $e->getMessage());

            return null;
        }
    }
}
