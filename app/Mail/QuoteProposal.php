<?php

namespace App\Mail;

use App\Models\QuoteRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Prijsvoorstel voor een afwijkend formaat, met de knop naar de betaalpagina.
 */
class QuoteProposal extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public QuoteRequest $quote)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Je prijsvoorstel van PrintMijnPDF - ' . $this->quote->reference,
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
