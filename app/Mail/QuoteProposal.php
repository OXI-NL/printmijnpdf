<?php

namespace App\Mail;

use App\Models\QuoteRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Prijsvoorstel voor een afwijkend formaat, met de knop naar de persoonlijke
 * pagina. Bij een telefonische aanvraag uploadt de klant daar eerst de PDF.
 */
class QuoteProposal extends Mailable
{
    use Queueable, SerializesModels;

    public const VOORSTEL = 'voorstel';
    public const PDF_GOEDGEKEURD = 'pdf_goedgekeurd';
    public const NIEUWE_PDF = 'nieuwe_pdf';

    public function __construct(public QuoteRequest $quote, public string $soort = self::VOORSTEL)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: match ($this->soort) {
                self::PDF_GOEDGEKEURD => 'Je PDF is goedgekeurd, je kunt nu bestellen - ',
                self::NIEUWE_PDF => 'We hebben een nieuwe PDF van je nodig - ',
                default => 'Je prijsvoorstel van PrintMijnPDF - ',
            } . $this->quote->reference,
            replyTo: ['info@printmijnpdf.nl'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.quote-proposal',
        );
    }
}
