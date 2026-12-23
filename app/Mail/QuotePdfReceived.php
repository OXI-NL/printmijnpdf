<?php

namespace App\Mail;

use App\Models\QuoteRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * De klant heeft de PDF geüpload bij een telefonische aanvraag: een seintje
 * naar de admin en een bevestiging naar de klant.
 */
class QuotePdfReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public QuoteRequest $quote, public bool $isCustomerCopy = false)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->isCustomerCopy
                ? 'We hebben je PDF ontvangen - ' . $this->quote->reference
                : 'PDF controleren van ' . $this->quote->customer_name . ' - ' . $this->quote->reference,
            replyTo: [$this->isCustomerCopy ? 'info@printmijnpdf.nl' : $this->quote->customer_email],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.quote-pdf-received');
    }
}
