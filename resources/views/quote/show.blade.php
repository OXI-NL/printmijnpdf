<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Je prijsvoorstel - PrintMijnPDF.nl</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'DM Sans', sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            min-height: 100vh;
            color: #1a1a2e;
            line-height: 1.6;
        }
        .container { max-width: 560px; margin: 0 auto; padding: 2.5rem 1.25rem; }
        .logo { display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 2rem; text-decoration: none; }
        .logo img { display: block; height: 48px; width: auto; }
        .logo-text { font-size: 26px; font-weight: 700; color: #1a1a2e; }
        .logo-text span { color: #e63946; }
        .card { background: white; border-radius: 20px; padding: 2rem; box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06); }
        .card + .card { margin-top: 1.25rem; }
        h1 { font-size: 24px; font-weight: 600; margin-bottom: 0.25rem; }
        h2 { font-size: 17px; font-weight: 600; margin-bottom: 1rem; }
        .subtitle { color: #6c757d; margin-bottom: 1.5rem; }
        .message { background: #fff7ed; border-left: 4px solid #f59e0b; border-radius: 8px; padding: 0.85rem 1rem; margin-bottom: 1.5rem; white-space: pre-line; font-size: 15px; }
        .summary { background: #f8f9fa; border-radius: 12px; padding: 1.1rem 1.25rem; }
        .summary-title { font-weight: 700; margin-bottom: 0.5rem; }
        .row { display: flex; justify-content: space-between; gap: 1rem; padding: 6px 0; font-size: 14px; }
        .row:not(:last-child) { border-bottom: 1px solid #e9ecef; }
        .row .label { color: #6c757d; }
        .row .value { font-weight: 500; text-align: right; overflow-wrap: anywhere; }
        .options { display: grid; gap: 0.75rem; margin-bottom: 1.5rem; }
        .option { display: flex; align-items: center; gap: 12px; border: 2px solid #e9ecef; border-radius: 12px; padding: 0.9rem 1rem; cursor: pointer; transition: border-color 0.15s; }
        .option:has(input:checked) { border-color: #e63946; background: #fff5f5; }
        .option input { accent-color: #e63946; width: 18px; height: 18px; flex-shrink: 0; }
        .option .text { flex: 1; }
        .option .title { font-weight: 600; display: block; }
        .option .hint { font-size: 13px; color: #6c757d; }
        .option .price { font-weight: 600; white-space: nowrap; }
        label.field-label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 4px; }
        .field { margin-bottom: 1rem; }
        .grid { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 0.75rem; }
        .grid-2 { display: grid; grid-template-columns: 1fr 2fr; gap: 0.75rem; }
        input[type=text], input[type=email], input[type=tel] {
            width: 100%; padding: 11px 12px; border: 1px solid #dee2e6; border-radius: 10px;
            font-family: inherit; font-size: 15px; background: white;
        }
        input:focus { outline: none; border-color: #e63946; }
        input.invalid { border-color: #dc2626; }
        .error { color: #dc2626; font-size: 13px; margin-top: 3px; }
        .alert { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 0.85rem 1rem; margin-bottom: 1.25rem; font-size: 14px; }
        .total { display: flex; justify-content: space-between; align-items: baseline; background: #1a1a2e; color: white; border-radius: 12px; padding: 1rem 1.25rem; margin: 1.5rem 0 1rem; }
        .total .amount { font-size: 22px; font-weight: 700; }
        .pay-btn {
            display: block; width: 100%; border: none; cursor: pointer;
            background: linear-gradient(135deg, #e63946 0%, #d62839 100%); color: white;
            padding: 16px; border-radius: 12px; font-family: inherit; font-size: 17px; font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .pay-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(230, 57, 70, 0.3); }
        .pay-btn[disabled] { opacity: 0.7; cursor: wait; transform: none; box-shadow: none; }
        .small { font-size: 13px; color: #6c757d; text-align: center; margin-top: 0.75rem; }
        .small a, .contact a { color: #e63946; text-decoration: none; }
        .status-icon { width: 72px; height: 72px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.25rem; color: white; }
        .status-icon svg { width: 36px; height: 36px; }
        .status-icon.ok { background: linear-gradient(135deg, #40c057 0%, #2f9e44 100%); }
        .status-icon.wait { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
        .center { text-align: center; }
        .stappen { list-style: none; counter-reset: stap; }
        .stappen li { position: relative; counter-increment: stap; padding: 0 0 1rem 44px; }
        .stappen li:last-child { padding-bottom: 0; }
        .stappen li::before { content: counter(stap); position: absolute; left: 0; top: 0; width: 30px; height: 30px; border-radius: 50%; background: #e9ecef; color: #495057; font-weight: 700; font-size: 14px; line-height: 30px; text-align: center; }
        .stappen .nu::before { background: #e63946; color: white; }
        .stappen .klaar::before { content: '✓'; background: #2f9e44; color: white; }
        .stappen strong, .stappen span { display: block; }
        .stappen span { color: #6c757d; font-size: 14px; }
        .bestandsnaam { overflow-wrap: anywhere; }
        input[type=file] { width: 100%; padding: 14px 12px; border: 2px dashed #ced4da; border-radius: 12px; background: #f8f9fa; font-family: inherit; font-size: 15px; }
        .hint-regel { margin-top: 6px; color: #6c757d; font-size: 13px; }
        .contact { margin-top: 1rem; font-size: 15px; }
        .btn-link { display: inline-block; margin-top: 1.25rem; background: #e63946; color: white; padding: 12px 24px; border-radius: 10px; text-decoration: none; font-weight: 600; }
        .footer { text-align: center; margin-top: 1.5rem; font-size: 13px; color: #adb5bd; }
        @media (max-width: 480px) {
            .card { padding: 1.5rem 1.1rem; }
            .grid { grid-template-columns: 1fr 1fr; }
            .grid .street { grid-column: 1 / -1; }
        }
    </style>
</head>
<body>
@php($euro = fn ($c) => \App\Models\QuoteRequest::euro($c))
    <div class="container">
        <a class="logo" href="/">
            <img src="/PMP_beeldmerk.png" alt="" width="41" height="48">
            <span class="logo-text">Print<span>Mijn</span>PDF</span>
        </a>

        @if($quote->isPaid())
            <div class="card center">
                <div class="status-icon ok">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                </div>
                <h1>Al betaald, dank je wel!</h1>
                <p class="subtitle">We hebben je betaling voor dit voorstel ontvangen en gaan ermee aan de slag.</p>
                @if($quote->order)
                    <p>Bestelnummer <strong>{{ $quote->order->order_number }}</strong></p>
                    <a class="btn-link" href="{{ route('order.status', $quote->order->order_number) }}">Bekijk de status</a>
                @endif
            </div>
        @elseif($quote->isArchived())
            <div class="card center">
                <div class="status-icon wait">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <h1>Dit voorstel is niet meer beschikbaar</h1>
                <p class="subtitle">Prijsvoorstel {{ $quote->reference }} is afgesloten. Wil je het alsnog laten maken? Laat het ons weten, dan sturen we je een nieuw voorstel.</p>
                <p class="contact">Bel <a href="tel:0152192525">015-219 2525</a> of mail <a href="mailto:info@printmijnpdf.nl?subject={{ rawurlencode('Prijsvoorstel ' . $quote->reference) }}">info@printmijnpdf.nl</a>.</p>
            </div>
        @elseif($quote->isNew())
            <div class="card center">
                <div class="status-icon wait">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <h1>We zijn nog bezig</h1>
                <p class="subtitle">Je prijsvoorstel is nog niet klaar. Je krijgt het per e-mail zodra het er is, meestal binnen 1 werkdag.</p>
                <p class="contact">Vragen? Bel <a href="tel:0152192525">015-219 2525</a> of mail <a href="mailto:info@printmijnpdf.nl">info@printmijnpdf.nl</a>.</p>
            </div>
        @elseif($quote->isChecking())
            @php($stap = 2)
            <div class="card">
                <div class="status-icon ok">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                </div>
                <h1 class="center">Je PDF is ontvangen</h1>
                <p class="subtitle center">Dank je wel, {{ $quote->customer_name }}. We controleren nu <strong class="bestandsnaam">{{ $quote->pdf_original_name }}</strong>. Je hebt nog niets betaald.</p>
                <ol class="stappen">
                    <li @class(['nu' => $stap === 1, 'klaar' => $stap > 1])><strong>Je uploadt je PDF</strong><span>{{ $stap > 1 ? 'Gelukt, we hebben hem ontvangen.' : 'Dat doe je hieronder.' }}</span></li>
                    <li @class(['nu' => $stap === 2])><strong>Wij controleren je PDF</strong><span>Meestal binnen 1 werkdag. Je hoeft zelf niets te doen.</span></li>
                    <li><strong>Je krijgt een mail en betaalt</strong><span>Pas als je PDF goed is, betaal je met iDEAL. Je kiest dan ook verzenden of afhalen in Delft.</span></li>
                    <li><strong>Wij gaan drukken</strong><span>Zodra je betaling binnen is.</span></li>
                </ol>
                <p class="contact">Verkeerd bestand geüpload of een vraag? Bel <a href="tel:0152192525">015-219 2525</a> of mail <a href="mailto:info@printmijnpdf.nl?subject={{ rawurlencode('Aanvraag ' . $quote->reference) }}">info@printmijnpdf.nl</a>.</p>
            </div>
        @elseif($quote->isExpired())
            <div class="card center">
                <div class="status-icon wait">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <h1>Dit voorstel is verlopen</h1>
                <p class="subtitle">Het prijsvoorstel {{ $quote->reference }} was geldig tot en met {{ \App\Models\QuoteRequest::dutchDate($quote->expires_at) }}. Wil je het toch laten maken? Laat het ons weten, dan sturen we je een nieuw voorstel.</p>
                <p class="contact">Bel <a href="tel:0152192525">015-219 2525</a> of mail <a href="mailto:info@printmijnpdf.nl?subject={{ rawurlencode('Prijsvoorstel ' . $quote->reference) }}">info@printmijnpdf.nl</a>.</p>
            </div>
        @elseif($quote->isAwaitingPdf())
            @php($stap = 1)
            <div class="card">
                <h1>Je prijsvoorstel</h1>
                <p class="subtitle">Hallo {{ $quote->customer_name }}, dit kunnen we voor je maken. Ga je akkoord? Upload dan je PDF.</p>

                @if($quote->admin_message)
                    <div class="message">{{ $quote->admin_message }}</div>
                @endif

                <div class="summary">
                    <div class="summary-title">{{ $quote->description }}</div>
                    <div class="row"><span class="label">Pagina's</span><span class="value">{{ $quote->quoted_pages }}</span></div>
                    <div class="row"><span class="label">Afwerking</span><span class="value">{{ $quote->finishing_label }}</span></div>
                    <div class="row"><span class="label">Aantal</span><span class="value">{{ $quote->quantity }} {{ $quote->quantity === 1 ? 'exemplaar' : 'exemplaren' }}</span></div>
                    <div class="row"><span class="label">Drukwerk incl. btw</span><span class="value">{{ $euro($quote->price_print) }}</span></div>
                    <div class="row"><span class="label">Verzenden</span><span class="value">{{ $quote->price_shipping > 0 ? $euro($quote->price_shipping) : 'gratis' }}</span></div>
                    <div class="row"><span class="label">Of afhalen in Delft</span><span class="value">gratis</span></div>
                    <div class="row"><span class="label">Totaal met verzenden</span><span class="value"><strong>{{ $euro($quote->total('shipping')) }}</strong></span></div>
                </div>
            </div>

            <div class="card">
                <h2>Zo gaat het verder</h2>
                <ol class="stappen">
                    <li @class(['nu' => $stap === 1, 'klaar' => $stap > 1])><strong>Je uploadt je PDF</strong><span>{{ $stap > 1 ? 'Gelukt, we hebben hem ontvangen.' : 'Dat doe je hieronder.' }}</span></li>
                    <li @class(['nu' => $stap === 2])><strong>Wij controleren je PDF</strong><span>Meestal binnen 1 werkdag. Je hoeft zelf niets te doen.</span></li>
                    <li><strong>Je krijgt een mail en betaalt</strong><span>Pas als je PDF goed is, betaal je met iDEAL. Je kiest dan ook verzenden of afhalen in Delft.</span></li>
                    <li><strong>Wij gaan drukken</strong><span>Zodra je betaling binnen is.</span></li>
                </ol>
            </div>

            <form class="card" method="POST" action="{{ route('quote.upload', $quote->token) }}" enctype="multipart/form-data" id="uploadForm">
                @csrf
                <h2>Upload je PDF</h2>
                @if(session('error'))
                    <div class="alert" role="alert">{{ session('error') }}</div>
                @endif
                <div class="field">
                    <label class="field-label" for="pdf">Kies je PDF-bestand</label>
                    <input type="file" id="pdf" name="pdf" accept="application/pdf,.pdf" aria-describedby="pdfHint pdfError" @error('pdf') aria-invalid="true" @enderror required>
                    <p class="hint-regel" id="pdfHint">Alleen PDF, maximaal 100 MB. Zet alles in één bestand, met de pagina's in de goede volgorde.</p>
                    <div class="error" id="pdfError" role="alert">@error('pdf'){{ $message }}@enderror</div>
                </div>
                <button type="submit" class="pay-btn" id="uploadBtn">PDF uploaden</button>
                <p class="small">Je betaalt nu nog niets. Dit voorstel is geldig tot en met {{ \App\Models\QuoteRequest::dutchDate($quote->expires_at) }}.</p>
            </form>

            <p class="footer">Vragen over dit voorstel ({{ $quote->reference }})? Bel <a href="tel:0152192525" style="color: inherit;">015-219 2525</a> of mail info@printmijnpdf.nl.</p>

            <script>
                (function () {
                    var veld = document.getElementById('pdf'), fout = document.getElementById('pdfError'), knop = document.getElementById('uploadBtn');
                    var controleer = function () {
                        var bestand = veld.files[0];
                        fout.textContent = !bestand ? ''
                            : !/\.pdf$/i.test(bestand.name) ? 'Dit is geen PDF. Sla je bestand eerst op als PDF.'
                            : bestand.size > 100 * 1024 * 1024 ? 'Het bestand is te groot (max 100 MB).' : '';
                        return fout.textContent === '';
                    };
                    veld.addEventListener('change', controleer);
                    document.getElementById('uploadForm').addEventListener('submit', function (e) {
                        if (!controleer()) { e.preventDefault(); veld.focus(); return; }
                        knop.disabled = true;
                        knop.textContent = 'Uploaden, even geduld...';
                    });
                    window.addEventListener('pageshow', function () {
                        knop.disabled = false;
                        knop.textContent = 'PDF uploaden';
                    });
                })();
            </script>
        @else
            <div class="card">
                <h1>Je prijsvoorstel</h1>
                <p class="subtitle">Hallo {{ $quote->customer_name }}, dit kunnen we voor je maken.</p>

                @if($quote->admin_message)
                    <div class="message">{{ $quote->admin_message }}</div>
                @endif

                <div class="summary">
                    <div class="summary-title">{{ $quote->description }}</div>
                    <div class="row"><span class="label">Bestand</span><span class="value">{{ $quote->pdf_original_name }}</span></div>
                    <div class="row"><span class="label">Pagina's</span><span class="value">{{ $quote->quoted_pages }}</span></div>
                    <div class="row"><span class="label">Afwerking</span><span class="value">{{ $quote->finishing_label }}</span></div>
                    <div class="row"><span class="label">Aantal</span><span class="value">{{ $quote->quantity }} {{ $quote->quantity === 1 ? 'exemplaar' : 'exemplaren' }}</span></div>
                    <div class="row"><span class="label">Drukwerk incl. btw</span><span class="value">{{ $euro($quote->price_print) }}</span></div>
                </div>
            </div>

            <form class="card" method="POST" action="{{ route('quote.pay', $quote->token) }}" id="payForm" novalidate>
                @csrf
                <h2>Bestellen en betalen</h2>

                @if(session('error'))
                    <div class="alert">{{ session('error') }}</div>
                @endif

                @php($delivery = old('delivery_type', 'shipping'))
                <div class="options">
                    <label class="option">
                        <input type="radio" name="delivery_type" value="shipping" data-total="{{ $quote->total('shipping') }}" @checked($delivery === 'shipping')>
                        <span class="text"><span class="title">Verzenden</span><span class="hint">Met PostNL naar je adres</span></span>
                        <span class="price">{{ $quote->price_shipping > 0 ? '+ ' . $euro($quote->price_shipping) : 'gratis' }}</span>
                    </label>
                    <label class="option">
                        <input type="radio" name="delivery_type" value="pickup" data-total="{{ $quote->total('pickup') }}" @checked($delivery === 'pickup')>
                        <span class="text"><span class="title">Afhalen in Delft</span><span class="hint">Je krijgt een mail zodra het klaarligt</span></span>
                        <span class="price">gratis</span>
                    </label>
                </div>

                <div class="field">
                    <label class="field-label" for="email">E-mailadres</label>
                    <input type="email" id="email" name="email" autocomplete="email" value="{{ old('email', $quote->customer_email) }}" class="@error('email') invalid @enderror" required>
                    @error('email')<div class="error">{{ $message }}</div>@enderror
                </div>

                <p class="field-label" style="margin-bottom: 0.5rem;">Adres <span style="font-weight: 400; color: #6c757d;">(voor verzending en de factuur)</span></p>
                <div class="grid">
                    <div class="field street">
                        <label class="field-label" for="street">Straat</label>
                        <input type="text" id="street" name="street" autocomplete="address-line1" value="{{ old('street') }}" class="@error('street') invalid @enderror" required>
                        @error('street')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label class="field-label" for="number">Nummer</label>
                        <input type="text" id="number" name="number" value="{{ old('number') }}" class="@error('number') invalid @enderror" required>
                        @error('number')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label class="field-label" for="addition">Toev.</label>
                        <input type="text" id="addition" name="addition" value="{{ old('addition') }}">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label class="field-label" for="postcode">Postcode</label>
                        <input type="text" id="postcode" name="postcode" autocomplete="postal-code" placeholder="2611 AB" value="{{ old('postcode') }}" class="@error('postcode') invalid @enderror" required>
                        @error('postcode')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label class="field-label" for="city">Plaats</label>
                        <input type="text" id="city" name="city" autocomplete="address-level2" value="{{ old('city') }}" class="@error('city') invalid @enderror" required>
                        @error('city')<div class="error">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="field">
                    <label class="field-label" for="phone">Telefoonnummer <span style="font-weight: 400; color: #6c757d;">(optioneel)</span></label>
                    <input type="tel" id="phone" name="phone" autocomplete="tel" value="{{ old('phone', $quote->customer_phone) }}">
                </div>

                <div class="total">
                    <span>Totaal incl. btw</span>
                    <span class="amount" id="totalAmount">{{ $euro($quote->total($delivery)) }}</span>
                </div>

                <button type="submit" class="pay-btn" id="payBtn">Bestellen en betalen met iDEAL</button>
                <p class="small">
                    Geldig tot en met {{ \App\Models\QuoteRequest::dutchDate($quote->expires_at) }}.
                    Je gaat naar de beveiligde betaalpagina van Mollie.
                    Met je bestelling ga je akkoord met de <a href="{{ route('leveringsvoorwaarden') }}" target="_blank" rel="noopener">leveringsvoorwaarden</a>.
                </p>
            </form>

            <p class="footer">Vragen over dit voorstel ({{ $quote->reference }})? Bel <a href="tel:0152192525" style="color: inherit;">015-219 2525</a> of mail info@printmijnpdf.nl.</p>

            <script>
                (function () {
                    var euro = function (c) { return '€ ' + (c / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
                    var radios = document.querySelectorAll('input[name=delivery_type]');
                    var total = document.getElementById('totalAmount');
                    radios.forEach(function (r) {
                        r.addEventListener('change', function () { total.textContent = euro(parseInt(r.dataset.total, 10)); });
                    });
                    document.getElementById('payForm').addEventListener('submit', function () {
                        var btn = document.getElementById('payBtn');
                        btn.disabled = true;
                        btn.textContent = 'Even geduld...';
                    });
                    // Terug vanaf Mollie met de terugknop: de knop weer bruikbaar maken
                    window.addEventListener('pageshow', function () {
                        var btn = document.getElementById('payBtn');
                        btn.disabled = false;
                        btn.textContent = 'Bestellen en betalen met iDEAL';
                    });
                })();
            </script>
        @endif
    </div>
</body>
</html>
