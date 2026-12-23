<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 2rem; color: #1a1a2e; line-height: 1.6;">
    <div style="max-width: 560px; margin: 0 auto; background: white; border-radius: 12px; padding: 2rem; box-shadow: 0 2px 8px rgba(0,0,0,0.06);">
        <div style="text-align: center; margin-bottom: 1.5rem;">
            <img src="{{ url('PMP_beeldmerk.png') }}" alt="" width="19" height="22" style="border: 0; height: 22px; width: auto; vertical-align: middle; margin-right: 6px;"><span style="color: #dc2626; font-weight: 700; font-size: 20px; vertical-align: middle;">PrintMijnPDF</span>
        </div>

        @if($isCustomerCopy)
            <p>Hallo {{ $quote->customer_name }},</p>
            <p>We hebben je PDF <strong>{{ $quote->pdf_original_name }}</strong> ontvangen. Dank je wel!</p>
            <p><strong>Wat gebeurt er nu?</strong></p>
            <ol style="padding-left: 1.25rem;">
                <li>Wij controleren of je PDF goed gedrukt kan worden. Meestal is dat binnen 1 werkdag klaar.</li>
                <li>Is alles in orde? Dan krijg je een mail met een knop om te bestellen en te betalen.</li>
                <li>Klopt er iets niet? Dan laten we je weten wat er anders moet.</li>
            </ol>
            <p>Je hoeft nu niets te doen en je hebt nog niets betaald. We beginnen pas met drukken als je hebt betaald.</p>
            <p>Heb je een vraag? Beantwoord deze mail of bel <a href="tel:0152192525">015-219 2525</a>.</p>
            <p style="color: #6b7280; font-size: 14px;">Met vriendelijke groet,<br>PrintMijnPDF.nl</p>
        @else
            <p><strong>{{ $quote->customer_name }} heeft de PDF geüpload</strong></p>
            <p>
                <strong>Aanvraag:</strong> {{ $quote->reference }}<br>
                <strong>Voorstel:</strong> {{ $quote->description }}, {{ $quote->quantity }}×<br>
                <strong>Bestand:</strong> {{ $quote->pdf_original_name }}<br>
                <strong>Pagina's:</strong> {{ $quote->page_count ?? 'niet te tellen' }} (in het voorstel: {{ $quote->quoted_pages }})<br>
                <strong>Gemeten formaat:</strong> {{ $quote->detected_size_label ?? 'niet te bepalen' }}
            </p>
            <p>De klant kan pas betalen als jij de PDF hebt vrijgegeven.</p>
            <p style="text-align: center; margin: 1.5rem 0;">
                <a href="{{ route('admin.quotes.show', $quote) }}" style="display: inline-block; background: #e63946; color: white; padding: 12px 24px; border-radius: 8px; font-weight: 600; text-decoration: none;">PDF controleren in de admin</a>
            </p>
        @endif
    </div>
</body>
</html>
