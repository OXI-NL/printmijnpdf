<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 2rem;">
    <div style="max-width: 560px; margin: 0 auto; background: white; border-radius: 12px; padding: 2rem; box-shadow: 0 2px 8px rgba(0,0,0,0.06);">
        <div style="text-align: center; margin-bottom: 1.5rem;">
            <img src="{{ url('PMP_beeldmerk.png') }}" alt="" width="19" height="22" style="border: 0; height: 22px; width: auto; vertical-align: middle; margin-right: 6px;"><span style="color: #dc2626; font-weight: 700; font-size: 20px; vertical-align: middle;">PrintMijnPDF</span>
        </div>

        @if($isCustomerCopy)
            <p>Beste {{ $customerName }},</p>
            <p>Bedankt voor je aanvraag. We hebben je bestand ontvangen en bekijken het zo snel mogelijk. Meestal binnen 1 werkdag krijg je van ons een prijsvoorstel per e-mail, met een link waarmee je meteen kunt bestellen en betalen.</p>
            <p>Heb je in de tussentijd vragen? Neem dan gerust contact met ons op.</p>
        @else
            <p><strong>Nieuwe aanvraag afwijkend formaat</strong></p>
            <p>
                <strong>Naam:</strong> {{ $customerName }}<br>
                <strong>E-mail:</strong> {{ $customerEmail }}<br>
                <strong>Telefoon:</strong> {{ $customerPhone }}
            </p>
            @if($quote)
                <p>
                    <strong>Aanvraag:</strong> {{ $quote->reference }}<br>
                    @if($quote->requested_quantity)<strong>Gewenst aantal:</strong> {{ $quote->requested_quantity }}<br>@endif
                    @if($quote->page_count)<strong>Pagina's:</strong> {{ $quote->page_count }}<br>@endif
                    @if($quote->detected_size_label)<strong>Gemeten formaat:</strong> {{ $quote->detected_size_label }}<br>@endif
                    @if($quote->rejection_reason)<strong>Reden:</strong> {{ $quote->rejection_reason }}@endif
                </p>
                @if($quote->customer_note)
                    <p><strong>Toelichting van de klant:</strong><br>{!! nl2br(e($quote->customer_note)) !!}</p>
                @endif
                <p style="text-align: center; margin: 1.5rem 0;">
                    <a href="{{ route('admin.quotes.show', $quote) }}" style="display: inline-block; background: #e63946; color: white; padding: 12px 24px; border-radius: 8px; font-weight: 600; text-decoration: none;">Prijs invullen in de admin</a>
                </p>
            @endif
            <p>Het PDF-bestand is bijgevoegd.</p>
        @endif

        @if($isCustomerCopy)
            <p style="color: #6b7280; font-size: 14px;">Met vriendelijke groet,<br>PrintMijnPDF.nl<br>
            <a href="tel:0152192525">015-219 2525</a></p>
        @endif
    </div>
</body>
</html>
