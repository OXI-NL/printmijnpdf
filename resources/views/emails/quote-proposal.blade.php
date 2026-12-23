<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Je prijsvoorstel - PrintMijnPDF</title>
    <!--[if mso]>
    <style type="text/css">
        body, table, td {font-family: Arial, Helvetica, sans-serif !important;}
    </style>
    <![endif]-->
</head>
@php($euro = fn ($c) => \App\Models\QuoteRequest::euro($c))
<body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; background-color: #f0f2f5; -webkit-font-smoothing: antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f0f2f5; padding: 40px 20px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 520px; background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 8px 40px rgba(0,0,0,0.08);">

                    <!-- Header met logo -->
                    <tr>
                        <td bgcolor="#e63946" style="background: #e63946; background: linear-gradient(135deg, #e63946 0%, #d62839 100%); padding: 35px 30px; text-align: center;">
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin: 0 auto;">
                                <tr>
                                    <td style="vertical-align: middle;">
                                        <img src="{{ url('PMP_beeldmerk_wit.png') }}" alt="PrintMijnPDF" width="38" height="44" style="display: block; border: 0; height: 44px; width: auto;">
                                    </td>
                                    <td style="padding-left: 12px;">
                                        <span style="color: white; font-size: 22px; font-weight: 600; letter-spacing: -0.5px;">Print<span style="font-weight: 700;">Mijn</span>PDF</span>
                                    </td>
                                </tr>
                            </table>
                            <p style="color: rgba(255,255,255,0.9); font-size: 14px; margin: 15px 0 0; font-weight: 400;">{{ match ($soort) { 'pdf_goedgekeurd' => 'Je PDF is goedgekeurd', 'nieuwe_pdf' => 'We hebben een nieuwe PDF nodig', default => 'Je prijsvoorstel staat klaar' } }}</p>
                        </td>
                    </tr>

                    <!-- Content -->
                    <tr>
                        <td style="padding: 35px 30px;">
                            <p style="color: #1a1a2e; font-size: 17px; margin: 0 0 8px; font-weight: 600;">
                                Hallo {{ $quote->customer_name }},
                            </p>
                            <p style="color: #475569; font-size: 15px; margin: 0 0 20px; line-height: 1.6;">
                                @if($soort === 'nieuwe_pdf')
                                    We hebben je PDF bekeken, maar zo kunnen we hem nog niet goed drukken. Hieronder lees je wat er anders moet.
                                    Daarna kun je de aangepaste PDF uploaden. Je hebt nog niets betaald.
                                @elseif($quote->isAwaitingPdf())
                                    Bedankt voor het telefoongesprek. Hieronder staat wat we voor je kunnen maken en wat het kost.
                                    Ga je akkoord? Upload dan je PDF. Je betaalt pas als wij je PDF hebben goedgekeurd.
                                @elseif($soort === 'pdf_goedgekeurd')
                                    Goed nieuws: we hebben je PDF gecontroleerd en kunnen ermee aan de slag. Hieronder staat nog een keer wat we voor je maken en wat het kost.
                                    Klopt het? Dan bestel en betaal je met de knop hieronder. Na je betaling beginnen we met drukken.
                                @else
                                    We hebben je bestand bekeken. Hieronder staat wat we voor je kunnen maken en wat het kost.
                                    Klopt het? Dan bestel en betaal je met één klik.
                                @endif
                            </p>

                            @if($quote->admin_message)
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 0 0 24px;">
                                    <tr>
                                        <td style="background: #fff7ed; border-left: 4px solid #f59e0b; border-radius: 8px; padding: 14px 16px; color: #1a1a2e; font-size: 14px; line-height: 1.6;">
                                            {!! nl2br(e($quote->admin_message)) !!}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <!-- Samenvatting -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background: #f8fafc; border-radius: 12px; margin: 0 0 24px;">
                                <tr>
                                    <td style="padding: 18px 20px 6px;">
                                        <p style="color: #1a1a2e; font-size: 15px; font-weight: 700; margin: 0;">{{ $quote->description }}</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 6px 20px 18px;">
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                            @if($quote->pdf_original_name !== '')
                                            <tr>
                                                <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Bestand</td>
                                                <td style="padding: 6px 0; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right;">{{ \Illuminate\Support\Str::limit($quote->pdf_original_name, 34) }}</td>
                                            </tr>
                                            @endif
                                            <tr>
                                                <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Pagina's</td>
                                                <td style="padding: 6px 0; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right;">{{ $quote->quoted_pages }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Afwerking</td>
                                                <td style="padding: 6px 0; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right;">{{ $quote->finishing_label }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Aantal</td>
                                                <td style="padding: 6px 0; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right;">{{ $quote->quantity }} {{ $quote->quantity === 1 ? 'exemplaar' : 'exemplaren' }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 10px 0 6px; color: #64748b; font-size: 13px; border-top: 1px solid #e2e8f0;">Drukwerk</td>
                                                <td style="padding: 10px 0 6px; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right; border-top: 1px solid #e2e8f0;">{{ $euro($quote->price_print) }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Verzenden</td>
                                                <td style="padding: 6px 0; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right;">{{ $quote->price_shipping > 0 ? $euro($quote->price_shipping) : 'gratis' }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 6px 0; color: #64748b; font-size: 13px;">Of afhalen in Delft</td>
                                                <td style="padding: 6px 0; color: #1e293b; font-size: 13px; font-weight: 500; text-align: right;">gratis</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td bgcolor="#1a1a2e" style="background: #1a1a2e; padding: 14px 20px; border-radius: 0 0 12px 12px;">
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="color: rgba(255,255,255,0.8); font-size: 13px;">Totaal incl. btw en verzenden</td>
                                                <td style="color: white; font-size: 16px; font-weight: 700; text-align: right;">{{ $euro($quote->total('shipping')) }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- Knop -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding: 4px 0 12px;">
                                        <a href="{{ $quote->url() }}" style="display: inline-block; background: #e63946; color: white; padding: 15px 34px; border-radius: 10px; font-size: 16px; font-weight: 600; text-decoration: none;">{{ $quote->isAwaitingPdf() ? 'Upload je PDF' : 'Bekijk en betaal' }}</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="color: #64748b; font-size: 13px; line-height: 1.6;">
                                        @if($quote->isAwaitingPdf())
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 8px 0 16px;">
                                                <tr><td colspan="2" style="padding-bottom: 6px; color: #1a1a2e; font-size: 15px; font-weight: 700; text-align: left;">Zo gaat het verder</td></tr>
                                                @foreach([
                                                    'Je uploadt je PDF via de knop hierboven.',
                                                    'Wij controleren je PDF, meestal binnen 1 werkdag.',
                                                    'Is alles in orde? Dan krijg je een mail om te betalen met iDEAL. Je kiest dan ook verzenden of afhalen.',
                                                    'Zodra je betaling binnen is, gaan we drukken.',
                                                ] as $stap)
                                                    <tr>
                                                        <td width="24" valign="top" style="padding: 4px 0; color: #e63946; font-size: 14px; font-weight: 700; text-align: left;">{{ $loop->iteration }}.</td>
                                                        <td style="padding: 4px 0; color: #475569; font-size: 14px; line-height: 1.5; text-align: left;">{{ $stap }}</td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        @else
                                            Je kiest daar verzenden of afhalen en betaalt met iDEAL.<br>
                                        @endif
                                        Dit voorstel is geldig tot en met {{ \App\Models\QuoteRequest::dutchDate($quote->expires_at) }}.
                                    </td>
                                </tr>
                            </table>

                            <p style="color: #475569; font-size: 14px; margin: 28px 0 0; line-height: 1.6;">
                                Wil je iets anders, of heb je een vraag? Beantwoord gewoon deze mail of bel ons op
                                <a href="tel:0152192525" style="color: #e63946; text-decoration: none;">015-219 2525</a>.
                            </p>
                            <p style="color: #475569; font-size: 14px; margin: 16px 0 0; line-height: 1.6;">
                                Met vriendelijke groet,<br>
                                PrintMijnPDF.nl
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td bgcolor="#1e293b" style="background: #1e293b; padding: 28px 30px; text-align: center;">
                            <p style="color: #94a3b8; font-size: 13px; margin: 0 0 8px; line-height: 1.6;">
                                Vragen over je aanvraag?
                            </p>
                            <a href="mailto:info@printmijnpdf.nl" style="color: #e63946; font-size: 14px; font-weight: 600; text-decoration: none;">info@printmijnpdf.nl</a>
                            <p style="color: #475569; font-size: 12px; margin: 20px 0 0;">
                                © {{ date('Y') }} PrintMijnPDF.nl · Alle rechten voorbehouden<br>
                                NIVO Druk & Multimedia B.V. · KvK {{ config('invoice.kvk_number') }} · BTW {{ config('invoice.btw_id') }}
                            </p>
                        </td>
                    </tr>

                </table>

                <p style="color: #94a3b8; font-size: 11px; margin: 25px 0 0; text-align: center;">
                    Je ontvangt deze e-mail omdat je een aanvraag hebt gedaan {{ $quote->isAwaitingPdf() ? 'bij' : 'op' }} PrintMijnPDF.nl ({{ $quote->reference }})
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
