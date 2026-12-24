<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin - Bestellingen | PrintMijnPDF</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    @include('admin.partials.stijl')
    <style>
        .money { white-space: nowrap; }
        .hide-money .money { filter: blur(7px); user-select: none; }

        /* Filters in de blauwe balk */
        .filterbalk { background: var(--blauw); padding: 12px var(--marge) 0; }
        .filters { display: flex; flex-wrap: wrap; max-width: var(--breed); margin: 0 auto; }
        .filters a { display: flex; align-items: center; gap: 12px; min-height: 68px; padding: 0 24px 0 18px; border-radius: 6px 6px 0 0; color: #fff; font-weight: 600; line-height: 1.2; text-decoration: none; transition: background .15s; }
        .filters a:hover { background: var(--blauw-licht); }
        .filters a[aria-current] { background: #fff; color: var(--inkt); }
        .filters a:focus-visible { outline-color: #fff; outline-offset: -4px; }
        .filters a[aria-current]:focus-visible { outline-color: #0369a1; }
        .filters b { font-size: 34px; font-weight: 800; letter-spacing: -.03em; line-height: 1; }

        /* Titel, of de acties voor de geselecteerde bestellingen */
        .werkbalk { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; min-height: 46px; margin: 18px 0 8px; }
        .werkbalk h1, .bulk-bar { margin-right: auto; }
        .bulk-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .bulk-bar strong { margin-right: 8px; font-size: 17px; }
        .linkknop { min-height: 44px; padding: 0 10px; border: 0; background: none; text-decoration: underline; cursor: pointer; }
        .linkknop:hover { color: var(--rood); }
        .zoek { display: flex; align-items: center; gap: 14px; }
        .zoek label { font-weight: 600; }
        .zoekveld { display: flex; }
        .zoekveld .veld { width: 220px; border-radius: 6px 0 0 6px; }
        .zoekveld .btn { width: 46px; padding: 0; border-left: 0; border-radius: 0 6px 6px 0; }
        .gevonden { margin-bottom: 8px; }

        /* Lijst */
        .orders { min-width: 1240px; }
        .orders tbody tr { cursor: pointer; }
        .orders tbody tr:hover td { background: var(--hover); }
        .orders tbody tr.gekozen td { background: var(--gekozen); }
        /* Nog te doen: de hele regel gekleurd, lichtblauw voor verzenden en lichtgroen voor afhalen; verwerkt is wit */
        .orders .te-doen { --rij: #eef7fe; --rij-actief: var(--verzenden); background: var(--rij); transition: background .15s; }
        .orders .te-doen.rij-afhalen { --rij: #effbf3; --rij-actief: var(--afhalen); }
        .orders tbody tr.te-doen:hover, .orders tbody tr.te-doen.gekozen { background: var(--rij-actief); }
        .orders tbody tr.te-doen:hover td, .orders tbody tr.te-doen.gekozen td { background: none; }
        .orders td small { display: block; color: var(--grijs); font-size: 13px; }
        .orders .kies { width: 44px; padding: 0; }
        .kies label { display: flex; align-items: center; justify-content: center; min-height: 44px; cursor: pointer; }
        .kies input { width: 18px; height: 18px; accent-color: var(--blauw); cursor: pointer; }
        .levering { display: flex; align-items: center; gap: 8px; font-weight: 700; }
        .levering svg { flex: none; }
        .soort { color: var(--grijs); }
        .orders tbody .te-doen .soort.afhalen { background: var(--afhalen); color: var(--afhalen-inkt); }
        .orders tbody .te-doen .soort.verzenden { background: var(--verzenden); color: var(--verzenden-inkt); }
        .klant { max-width: 240px; overflow-wrap: anywhere; }
        .klant a { font-size: 16px; font-weight: 700; text-decoration: none; }
        .klant a:hover { text-decoration: underline; }
        .bestand { max-width: 290px; overflow-wrap: anywhere; }
        .bestand span { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; font-weight: 600; }
        .besteld, .prijs { white-space: nowrap; }
        .prijs { text-align: right; font-weight: 700; }
        .status { font-weight: 600; }
        .status.shipped, .status.delivered { color: var(--goed); }
        .status.cancelled { color: var(--rood-diep); }
        .terugbetaald { display: table; margin-top: 4px; padding: 4px 9px; border-radius: 4px; background: #ffd9dc; color: #7d101b; font-size: 13px; font-weight: 700; line-height: 1.35; white-space: nowrap; }
        .terugbetaald .money { display: block; }
        .documenten span { display: inline-flex; border: 1px solid var(--rand); border-radius: 6px; font-size: 14px; font-weight: 600; }
        .documenten a { display: flex; align-items: center; min-height: 38px; padding: 0 9px; text-decoration: none; transition: background .15s; }
        .documenten a + a { border-left: 1px solid #c3c9d4; }
        .documenten a:hover { background: var(--blauw); color: #fff; }
        .documenten a:first-child { border-radius: 5px 0 0 5px; }
        .documenten a:last-child { border-radius: 0 5px 5px 0; }
        .documenten a:only-child { border-radius: 5px; }
        .volgende .btn { min-height: 40px; padding: 6px 14px; white-space: nowrap; }
        .volgende > a:not(.btn) { display: inline-block; padding: 9px 0; font-weight: 600; }
        .volgende .waarschuwing { display: block; margin-top: 4px; padding: 3px 8px; border-radius: 4px; background: #fef3c7; color: #713f12; font-size: 13px; }

        .toelichting { display: block; margin-top: 2px; color: var(--grijs); font-size: 13px; font-weight: 400; }
        .toelichting summary { cursor: pointer; }
        .regel-links { display: flex; gap: 16px; }
        .paneel-knoppen { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .paneel-knoppen .btn { width: 100%; min-height: 46px; justify-content: flex-start; overflow-wrap: anywhere; }
        .paneel-knoppen .breed { grid-column: 1 / -1; }

        .stap { margin-bottom: 24px; padding: 18px; border-radius: 6px; }
        .stap h3 { margin-bottom: 8px; }
        .stap p { margin-bottom: 14px; overflow-wrap: anywhere; }
        .stap-afhalen { background: var(--afhalen); }
        .stap-verzenden { background: var(--verzenden); }
        .stap .btn { min-height: 48px; }
        .stap fieldset, .stap .groep { margin-bottom: 14px; border: 0; }
        .stap legend, .stap .groep > label { margin-bottom: 4px; font-weight: 700; }
        .stap .groep > label { display: block; }
        .keuze { display: flex; align-items: center; gap: 10px; min-height: 40px; font-size: 16px; cursor: pointer; }
        .keuze input { flex: none; width: 20px; height: 20px; accent-color: var(--blauw); }
        .sandbox-badge { padding: 2px 6px; border-radius: 4px; background: #fef3c7; color: #713f12; font-size: 12px; }
        .label-frame { display: block; width: 100%; height: max(320px, 44vh); margin-bottom: 10px; border: 1px solid var(--rand); border-radius: 6px; background: #fff; }
        .label-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; margin-bottom: 14px; }
        .field-hint { margin-top: 4px; color: var(--grijs); font-size: 13px; }
        .stap .actions { margin-top: 14px; }
        .stap .alert { margin: 10px 0 0; }

        @media (max-width: 1340px) {
            .orders { min-width: 1120px; }
            .orders th, .orders td { padding-left: 7px; padding-right: 7px; }
            .klant a { font-size: 15px; }
            .volgende .btn { padding: 6px 10px; }
        }
        @media (max-width: 900px) {
            /* Elke bestelling een blokje onder elkaar in plaats van een brede tabel */
            .orders { display: block; min-width: 0; }
            .orders thead { display: none; }
            .orders tbody { display: block; border-top: 2px solid var(--blauw); }
            .orders tbody tr { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; border-bottom: 1px solid var(--lijn); padding: 0 12px 12px 0; }
            .orders td { padding: 3px 0; border: 0; max-width: none; }
            .orders .kies { grid-row: 1; }
            .orders .soort { grid-row: 1; justify-self: start; align-self: center; padding: 4px 10px 4px 8px; border-radius: 6px; }
            .orders .prijs { grid-row: 1; align-self: center; }
            .orders .klant, .orders .bestand, .orders .documenten, .orders .volgende { grid-column: 2 / -1; }
            .orders .besteld { grid-column: 2; }
            .orders .status { text-align: right; }
            .orders .terugbetaald { margin-left: auto; }
            .orders tbody tr:hover td { background: none; }
            .orders tbody tr.gekozen { background: var(--gekozen); }
            .orders tbody tr.gekozen td { background: none; }
            .orders .volgende:empty { display: none; }
        }
        @media (max-width: 700px) {
            .filterbalk { padding: 8px 8px 0; }
            .filters { display: grid; grid-template-columns: repeat(3, 1fr); }
            .filters a { flex-direction: column; justify-content: center; gap: 2px; min-height: 62px; padding: 6px 4px; border-radius: 6px; font-size: 13px; text-align: center; }
            .filters b { font-size: 24px; }
            .filterbalk { padding-bottom: 8px; }
            .werkbalk .zoek, .zoekveld { flex: 1 1 100%; }
            .zoek label { position: absolute; clip-path: inset(50%); }
            .zoekveld .veld { width: 100%; }
        }
    </style>
    <script>
        // Per apparaat onthouden; staat vóór de pagina getekend wordt, dus geen flits
        if (localStorage.getItem('pmp-admin-hide-money') === '1') document.documentElement.classList.add('hide-money');
    </script>
</head>
@php
    $statusTekst = fn ($order) => match ($order->status) {
        'pending' => 'In afwachting',
        'paid' => 'Betaald',
        'processing' => 'In productie',
        // In de database is dit gewoon 'shipped'
        'shipped' => $order->delivery_type === 'pickup' ? 'Klaar voor afhalen' : 'Verzonden',
        'delivered' => 'Afgeleverd',
        'cancelled' => 'Geannuleerd',
        default => $order->status,
    };

    // Per bestelling wat het verzendformulier nodig heeft: de eerste keer verzenden of opnieuw
    $zendingen = [];
    foreach ($orders as $order) {
        $pakket = $postnlEnabled && \App\Services\PostNLService::supports($order);
        if ($order->status === 'paid' && !$order->archived_at && $order->delivery_type !== 'pickup') {
            $zendingen[$order->order_number] = [
                'orderNumber' => $order->order_number,
                'customer' => $order->customer_name,
                'postnl' => $pakket,
                'product' => $order->postnl_product ?? \App\Services\PostNLService::defaultProduct($order),
                'barcode' => $order->postnl_barcode,
                'labelUrl' => $pakket && $order->postnl_label_path ? route('admin.order.label', $order->order_number) : null,
            ];
        } elseif ($order->canReship()) {
            $klaargezet = $order->shipments->first(fn ($s) => !$s->shipped_at);
            $zendingen[$order->order_number] = [
                'orderNumber' => $order->order_number,
                'reship' => true,
                'pickup' => $order->delivery_type === 'pickup',
                'postnl' => $pakket,
                'product' => $klaargezet?->postnl_product ?? $order->postnl_product ?? \App\Services\PostNLService::defaultProduct($order),
                'barcode' => $klaargezet?->track_trace,
                'labelUrl' => $klaargezet?->postnl_label_path ? route('admin.order.shipment.label', [$order->order_number, $klaargezet->sequence]) : null,
                'sequence' => $klaargezet?->sequence ?? max(1, (int) $order->shipments->max('sequence')) + 1,
                'customer' => $order->customer_name,
            ];
        }
    }
@endphp
<body>
    @include('admin.partials.kop', ['actief' => 'orders'])

    <div class="filterbalk">
        <nav class="filters" aria-label="Filter">
            @foreach($filters as $sleutel => $naam)
                <a href="{{ route('admin.orders', ['filter' => $sleutel]) }}" aria-label="{{ $naam }} ({{ $counts[$sleutel] }})" @if($filter === $sleutel) aria-current="true" @endif><b>{{ $counts[$sleutel] }}</b> {{ $naam }}</a>
            @endforeach
        </nav>
    </div>

    <main class="container">
        <div class="werkbalk">
            <h1 id="titel">{{ $filter === 'alle' ? 'Bestellingen' : $filters[$filter] }}</h1>
            <div class="bulk-bar" id="bulkBar" hidden>
                <strong><span id="selectedCount" aria-live="polite">0</span> geselecteerd</strong>
                @if($archive)
                    <button type="button" class="btn" onclick="confirmBulkUnarchive()">Terugzetten</button>
                @else
                    <button type="button" class="btn" onclick="confirmBulkArchive()">Archiveren</button>
                @endif
                <button type="button" class="btn btn-danger" onclick="confirmBulkDelete()">Verwijderen</button>
                <button type="button" class="linkknop" onclick="clearSelection()">Annuleren</button>
            </div>
            <form class="zoek" method="GET" action="{{ route('admin.orders') }}" role="search">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <label for="zoek">Zoeken</label>
                <span class="zoekveld">
                    <input class="veld" id="zoek" type="search" name="zoek" value="{{ $search }}" maxlength="100" placeholder="Klant, bestand of nummer">
                    <button type="submit" class="btn" aria-label="Zoek"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7"/><path d="M16 16l5.5 5.5"/></svg></button>
                </span>
            </form>
            <button type="button" class="btn" id="moneyToggle" aria-pressed="false" onclick="toggleMoney()">Bedragen verbergen</button>
        </div>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif
        @include('admin.partials.backup-notice')

        @if($search !== '' && $orders->isNotEmpty())
            <p class="gevonden">{{ $orders->total() }} gevonden voor "{{ $search }}". <a href="{{ route('admin.orders', ['filter' => $filter]) }}">Zoekopdracht wissen</a></p>
        @endif

        @if($orders->isNotEmpty())
            {{-- Bewust leeg: de checkboxes horen er via form="bulkForm" bij. Een
                 formulier om de tabel heen zou de formulieren in de rijen opslokken.
                 De knop boven de tabel kiest de actie (verwijderen, archiveren, terugzetten). --}}
            <form id="bulkForm" method="POST" action="{{ route('admin.orders.bulk-delete') }}">
                @csrf
            </form>
            <div class="table-wrap">
            <table class="orders">
                <thead>
                    <tr>
                        <th scope="col" class="kies"><label><input type="checkbox" id="selectAll" onclick="toggleAll(this)" aria-label="Alles selecteren"></label></th>
                        <th scope="col">Levering</th>
                        <th scope="col">Klant</th>
                        <th scope="col">Bestand</th>
                        <th scope="col">Besteld</th>
                        <th scope="col" class="prijs">Totaal</th>
                        <th scope="col">Status</th>
                        <th scope="col">Documenten</th>
                        <th scope="col">Volgende stap</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($orders as $order)
                        @php
                            $nummer = $order->order_number;
                            $afhalen = $order->delivery_type === 'pickup';
                            $volgUrl = in_array($order->status, ['shipped', 'delivered'], true) ? $order->trackTraceUrl() : null;
                        @endphp
                        <tr data-rij="{{ $nummer }}" @class(['te-doen' => in_array($order->status, ['paid', 'processing'], true) && !$order->archived_at, 'rij-afhalen' => $afhalen])>
                            <td class="kies"><label><input type="checkbox" form="bulkForm" name="order_numbers[]" value="{{ $nummer }}" class="order-checkbox" onchange="updateBulkBar()" aria-label="Selecteer {{ $nummer }} van {{ $order->customer_name }}"></label></td>
                            <td @class(['soort', 'afhalen' => $afhalen, 'verzenden' => !$afhalen])>@include('admin.partials.levering')</td>
                            <td class="klant"><a href="#{{ $nummer }}">{{ $order->customer_name }}</a><small>{{ $order->customer_email }}</small></td>
                            <td class="bestand"><span title="{{ $order->pdf_original_name }}">{{ $order->pdf_original_name }}</span><small>{{ $order->format_label }}, {{ $order->pages_label }} pag., {{ $order->quantity ?? 1 }}×, {{ $order->binding_type === 'booklet' ? 'geniet' : ($order->print_side === 'double' ? 'los 2-zijdig' : 'los 1-zijdig') }}</small></td>
                            <td class="besteld">{{ str_replace('.', '', $order->created_at->locale('nl')->translatedFormat($order->created_at->isCurrentYear() ? 'j M, H:i' : 'j M Y, H:i')) }}<small>{{ $nummer }}</small></td>
                            <td class="prijs"><span class="money">€ {{ number_format($order->price_total / 100, 2, ',', '.') }}</span></td>
                            <td class="status {{ $order->status }}">{{ $statusTekst($order) }}@if($order->creditNotes->isNotEmpty())<span class="terugbetaald" title="{{ $order->creditNotes->pluck('credit_number')->join(', ') }}">{{ $order->refunded_amount >= $order->price_total ? 'Volledig' : 'Deels' }} terugbetaald <span class="money">€ {{ number_format($order->refunded_amount / 100, 2, ',', '.') }}</span></span>@endif</td>
                            <td class="documenten"><span>
                                @if($order->pdf_path)
                                    <a href="/admin/orders/{{ $nummer }}/pdf" title="Download originele PDF">PDF</a>
                                @endif
                                @if($order->pdf_path && !in_array($order->status, ['pending', 'cancelled'], true))
                                    <a href="/admin/orders/{{ $nummer }}/imposed" title="Download inslag PDF (drukklaar)">Inslag</a>
                                @endif
                                <a href="/admin/orders/{{ $nummer }}/pakbon" target="_blank">Pakbon</a>
                            </span></td>
                            <td class="volgende">@if($order->status === 'paid' && !$order->archived_at)
                                @if($afhalen)
                                    {{-- Het formulier met de bevestigingsvraag staat in het paneel --}}
                                    <button type="submit" form="afhaal-{{ $nummer }}" class="btn btn-afhalen">Klaar voor afhalen</button>
                                @else
                                    <a href="#{{ $nummer }}" class="btn btn-primary" data-ship="{{ $nummer }}">Verzenden</a>
                                @endif
                            @elseif($volgUrl)
                                <a href="{{ $volgUrl }}" target="_blank" rel="noopener" title="Volgen bij PostNL: {{ $order->latest_track_trace }}">Volg pakket</a>
                            @endif
                            @if($order->hasUnconfirmedLabel())
                                <a href="#{{ $nummer }}" class="waarschuwing">Label gemaakt, niet bevestigd</a>
                            @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            @if($orders->hasPages())
                @include('admin.partials.paginering', ['lijst' => $orders])
            @endif
        @elseif($search === '' && $filter === 'archief')
            <div class="empty">
                <h2>Het archief is leeg</h2>
                <p>Gearchiveerde bestellingen verschijnen hier, zonder PDF.</p>
            </div>
        @elseif($search === '' && $filter === 'alle')
            <div class="empty">
                <h2>Geen actieve bestellingen</h2>
                <p>Zodra er bestellingen binnenkomen, verschijnen ze hier.</p>
            </div>
        @else
            <p class="empty">Niets gevonden. <a href="{{ route('admin.orders') }}"><strong>Toon alle bestellingen</strong></a></p>
        @endif
    </main>

    <aside class="paneel" id="paneel" aria-label="Bestelling" hidden>
        @foreach($orders as $order)
            @include('admin.partials.bestelling-paneel', ['status' => $statusTekst($order)])
        @endforeach
    </aside>

    {{-- Eén verzendformulier voor alle bestellingen; het verhuist naar het paneel dat opengaat --}}
    <div hidden>
        <section class="stap stap-verzenden" id="shipBox">
            <h3 id="shipTitle">Verzenden</h3>

            <form id="shipForm" method="POST" onsubmit="return confirmShip()">
                @csrf
                <input type="hidden" name="status" value="shipped">

                {{-- Opnieuw verzenden: reden en bericht komen in de mail aan de klant --}}
                <div id="reshipSection" hidden>
                    <fieldset>
                        <legend>Reden</legend>
                        @foreach(\App\Models\OrderShipment::REASONS as $key => $reason)
                            <label class="keuze"><input type="radio" name="reason" value="{{ $key }}" data-message="{{ $reason['message'] }}" onchange="applyReason(this)"> {{ $reason['label'] }}</label>
                        @endforeach
                    </fieldset>
                    <div class="groep">
                        <label for="customerMessage">Bericht aan de klant</label>
                        <textarea class="veld" id="customerMessage" name="customer_message" rows="4" maxlength="1000"></textarea>
                        <div class="field-hint">Komt bovenaan de mail en op niets anders. Pas gerust aan.</div>
                    </div>
                </div>

                {{-- Label via PostNL; buitenland of een PostNL-storing: code hieronder handmatig invullen --}}
                <div id="postnlSection" hidden>
                    <fieldset>
                        <legend>Verzendvorm
                            @if(config('postnl.sandbox'))<span class="sandbox-badge" title="Testlabels: niet gebruiken voor echte zendingen">SANDBOX</span>@endif
                        </legend>
                        @foreach(config('postnl.products') as $key => $product)
                            <label class="keuze"><input type="radio" name="postnl_product" value="{{ $key }}"> {{ $product['label'] }}</label>
                        @endforeach
                    </fieldset>
                    <button type="button" class="btn btn-primary" id="labelButton" onclick="createLabel()">Label maken via PostNL</button>

                    <div id="labelPreview" hidden>
                        <iframe class="label-frame" id="labelFrame" title="PostNL-label"></iframe>
                        <div class="label-tools">
                            <button type="button" class="btn btn-primary" onclick="printLabel()">Label printen</button>
                            <button type="button" class="btn" id="newLabelButton" onclick="createLabel(true)">Nieuw label maken</button>
                            <a id="labelOpen" href="#" target="_blank">Openen in nieuw tabblad</a>
                        </div>
                    </div>
                    <div class="alert alert-error" id="labelError" role="alert" hidden></div>
                </div>

                <div class="groep" id="trackTraceGroup">
                    <label for="track_trace" id="trackTraceLabel">Track & Trace code (optioneel)</label>
                    <input class="veld" type="text" id="track_trace" name="track_trace" maxlength="50" placeholder="3S...">
                </div>
                <button type="button" class="linkknop" style="padding: 0;" id="manualLink" onclick="showManualTrackTrace()" hidden>Code handmatig invullen</button>

                <div class="actions">
                    <button type="submit" class="btn btn-definitief" id="shipSubmit">Verzenden</button>
                    <button type="button" class="btn" onclick="sluitPaneel()">Annuleren</button>
                </div>
            </form>
        </section>
    </div>

    <script>
        const $ = id => document.getElementById(id);

        // ---- Bedragen verbergen ----
        function toggleMoney() {
            const hidden = document.documentElement.classList.toggle('hide-money');
            localStorage.setItem('pmp-admin-hide-money', hidden ? '1' : '0');
            syncMoneyToggle();
        }
        function syncMoneyToggle() {
            const hidden = document.documentElement.classList.contains('hide-money');
            $('moneyToggle').setAttribute('aria-pressed', hidden ? 'true' : 'false');
            $('moneyToggle').textContent = hidden ? 'Bedragen tonen' : 'Bedragen verbergen';
        }
        syncMoneyToggle();

        // ---- Zijpaneel: het bestelnummer in de URL (#PMP-...) bepaalt wat er open staat ----
        const zendingen = {{ \Illuminate\Support\Js::from($zendingen) }};
        const paneel = $('paneel');
        let openNummer = null;
        let shipOrder = null;   // de zending in het verzendformulier, of null
        let terugNaar = null;   // hierheen gaat de focus na sluiten

        const vind = (soort, nummer) => [...document.querySelectorAll('[data-' + soort + ']')].find(el => el.dataset[soort] === nummer);

        function volgUrl() {
            const nummer = decodeURIComponent(location.hash.slice(1));
            if (nummer === (openNummer || '')) return;

            if (nummer && !vind('paneel', nummer)) {
                zoekElders(nummer);
                return;
            }
            if (!magSluiten()) {
                // Terug naar het paneel dat nog openstaat
                history.pushState(null, '', '#' + openNummer);
                return;
            }
            if (shipOrder?.nieuwLabel) {
                location.reload();
                return;
            }
            nummer ? openPaneel(nummer) : verbergPaneel();
        }

        // Een link naar een bestelling die niet in deze lijst staat: eerst actief zoeken, dan in het archief
        function zoekElders(nummer) {
            if (!/^PMP-[\w-]+$/.test(nummer)) return;
            const vraag = new URLSearchParams(location.search);
            const gezocht = vraag.get('zoek') === nummer;
            if (gezocht && vraag.get('filter') === 'archief') return;
            location.replace(location.pathname + '?filter=' + (gezocht ? 'archief' : 'alle') + '&zoek=' + encodeURIComponent(nummer) + '#' + nummer);
        }

        function openPaneel(nummer) {
            if (!openNummer) terugNaar = document.activeElement?.closest('.orders') ? document.activeElement : null;
            verbergInhoud();
            openNummer = nummer;
            const inhoud = vind('paneel', nummer);
            const rij = vind('rij', nummer);
            inhoud.hidden = false;
            paneel.hidden = false;
            paneel.scrollTop = 0;
            paneel.setAttribute('aria-label', 'Bestelling ' + nummer);
            rij.classList.add('gekozen');
            if (!terugNaar || !rij.contains(terugNaar)) terugNaar = rij.querySelector('.klant a');
            if (zendingen[nummer] && !zendingen[nummer].reship) toonVerzendformulier(nummer);
            inhoud.querySelector('h2').focus({ preventScroll: true });
        }

        function verbergInhoud() {
            if (!openNummer) return;
            vind('paneel', openNummer).hidden = true;
            vind('rij', openNummer).classList.remove('gekozen');
            const plek = document.querySelector('body > div[hidden]');
            plek.append($('shipBox'));
            $('labelFrame').removeAttribute('src');
            $('track_trace').value = '';
            shipOrder = null;
            openNummer = null;
        }

        function verbergPaneel() {
            verbergInhoud();
            paneel.hidden = true;
            terugNaar?.focus();
        }

        function sluitPaneel() {
            if (!openNummer || !magSluiten()) return;
            history.pushState(null, '', location.pathname + location.search);
            if (shipOrder?.nieuwLabel) {
                // Herladen: dan staat de melding "niet bevestigd" in de rij
                sessionStorage.setItem('pmp-admin-focus', openNummer);
                location.reload();
                return;
            }
            verbergPaneel();
        }

        // Met een label maar zonder bevestiging blijft de status staan en krijgt de klant geen mail
        function magSluiten() {
            return !shipOrder?.labelUrl || confirm('Het label is gemaakt, maar de verzending is nog niet bevestigd.\n\n'
                + (shipOrder.customer || 'De klant') + ' krijgt pas een verzendmail als je op "Bevestig verzending en mail klant" klikt.\n\nToch sluiten zonder te bevestigen?');
        }

        window.addEventListener('hashchange', volgUrl);
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && openNummer && e.target.id !== 'zoek') sluitPaneel();
        });
        // Een klik op de klant of ergens op de regel opent het paneel, nog een klik sluit het weer.
        // De knoppen en andere links in de regel houden hun eigen werking.
        document.querySelector('.orders tbody')?.addEventListener('click', e => {
            const klant = e.target.closest('.klant a');
            if (!klant && (e.target.closest('a, button, input, label') || getSelection().toString())) return;
            if (e.metaKey || e.ctrlKey || e.shiftKey) return; // openen in een nieuw tabblad
            const rij = e.target.closest('tr');
            e.preventDefault();
            if (e.detail > 1) return; // een dubbelklik telt als één klik
            if (rij.dataset.rij === openNummer) sluitPaneel();
            else location.hash = rij.dataset.rij;
        });

        // ---- Verzenden en opnieuw verzenden ----
        function toonVerzendformulier(nummer) {
            const order = shipOrder = zendingen[nummer];
            vind('paneel', nummer).querySelector('[data-verzendplek]').append($('shipBox'));

            $('shipForm').action = '/admin/orders/' + nummer + (order.reship ? '/reship' : '/ship');
            $('shipTitle').textContent = order.reship ? 'Opnieuw verzenden, zending ' + order.sequence : 'Verzenden';
            $('reshipSection').hidden = !order.reship;
            // Verborgen velden niet meesturen bij een gewone verzending
            $('reshipSection').querySelectorAll('input, textarea').forEach(veld => veld.disabled = !order.reship);
            if (order.reship) {
                $('customerMessage').value = '';
                const first = document.querySelector('input[name="reason"]');
                first.checked = true;
                applyReason(first);
            }
            $('postnlSection').hidden = !order.postnl;
            $('labelError').hidden = true;
            document.querySelectorAll('input[name="postnl_product"]').forEach(r => r.checked = r.value === order.product);

            if (order.postnl && order.labelUrl) {
                showLabel(order.labelUrl, order.barcode);
            } else {
                $('labelPreview').hidden = true;
                $('labelButton').hidden = false;
                $('track_trace').value = '';
                setTrackTrace(order.pickup ? 'none' : (order.postnl ? 'hidden' : 'manual'));
                // Zonder label is de rustige knop genoeg; de hoofdknop is dan "Label maken"
                setShipSubmit(order.pickup ? 'Afhaalmail versturen' : (order.postnl ? 'Zonder label verzenden' : 'Verzenden'), !order.postnl);
            }
            if (order.reship) {
                $('shipBox').scrollIntoView({ block: 'nearest' });
                document.querySelector('input[name="reason"]').focus();
            }
        }

        // Standaardtekst bij de reden; een eigen tekst blijft staan
        let reasonMessage = '';
        function applyReason(radio) {
            const field = $('customerMessage');
            if (field.value.trim() === '' || field.value === reasonMessage) {
                field.value = radio.dataset.message;
            }
            reasonMessage = radio.dataset.message;
        }

        // Zonder Track & Trace krijgt de klant niets om te volgen: eerst bevestigen
        function confirmShip() {
            if (shipOrder.reship) {
                const reason = document.querySelector('input[name="reason"]:checked')?.value;
                if (reason === 'anders' && $('customerMessage').value.trim() === '') {
                    alert('Vul bij "Anders" een bericht voor de klant in.');
                    return false;
                }
            }
            if (shipOrder.pickup || $('track_trace').value.trim() !== '') {
                return true;
            }
            const who = shipOrder.customer || 'De klant';
            return confirm(shipOrder.postnl
                ? 'Verzenden zonder PostNL-label?\n\n' + who + ' krijgt een verzendmail zonder Track & Trace en PostNL heeft deze zending niet.\n\nWeet je het zeker?'
                : 'Verzenden zonder Track & Trace?\n\n' + who + ' krijgt een verzendmail zonder code om het pakket te volgen.\n\nWeet je het zeker?');
        }

        // PostNL vult de code zelf in; handmatig alleen bij buitenland of een storing
        function setTrackTrace(mode) {
            $('trackTraceGroup').hidden = mode === 'hidden' || mode === 'none';
            $('manualLink').hidden = mode === 'manual' || mode === 'none' || !shipOrder.postnl;
            $('trackTraceLabel').textContent =
                mode === 'auto' ? 'Track & Trace (automatisch van PostNL)' : 'Track & Trace code (optioneel)';
            $('track_trace').readOnly = mode === 'auto';
        }

        function showManualTrackTrace() {
            setTrackTrace('manual');
            $('track_trace').focus();
        }

        function showLabel(url, barcode) {
            const src = url + '?t=' + Date.now();
            $('labelFrame').src = src;
            $('labelOpen').href = src;
            $('labelPreview').hidden = false;
            $('labelButton').hidden = true;
            $('track_trace').value = barcode || '';
            setTrackTrace('auto');
            setShipSubmit('Bevestig verzending en mail klant', true);
        }

        function setShipSubmit(text, definitief) {
            $('shipSubmit').textContent = text;
            $('shipSubmit').classList.toggle('btn-definitief', definitief);
        }

        async function createLabel(replace = false) {
            if (replace && !confirm('Een nieuw label maken? Gebruik daarna alleen het nieuwe label; het oude vervalt.')) return;

            const order = shipOrder;
            const buttons = [$('labelButton'), $('newLabelButton')];
            const error = $('labelError');
            const product = document.querySelector('input[name="postnl_product"]:checked')?.value;
            buttons.forEach(b => b.disabled = true);
            $('labelButton').textContent = 'Label wordt gemaakt…';
            error.hidden = true;

            try {
                const response = await fetch('/admin/orders/' + order.orderNumber + (order.reship ? '/reship/label' : '/label'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ product: product, replace: replace }),
                });
                const data = await response.json().catch(() => ({}));

                if (response.status === 409 && data.has_label) {
                    return createLabel(true);
                }
                if (!response.ok) {
                    throw new Error(data.error || data.message || 'Label maken mislukt (HTTP ' + response.status + ').');
                }
                order.labelUrl = data.label_url;
                order.barcode = data.barcode;
                order.product = product;
                order.nieuwLabel = true;
                // Intussen kan er een andere bestelling open staan
                if (shipOrder === order) showLabel(data.label_url, data.barcode);
            } catch (e) {
                if (shipOrder !== order) {
                    alert(order.orderNumber + ': ' + e.message);
                    return;
                }
                error.textContent = e.message + ' Je kunt de Track & Trace-code ook handmatig invullen.';
                error.hidden = false;
            } finally {
                buttons.forEach(b => b.disabled = false);
                $('labelButton').textContent = 'Label maken via PostNL';
            }
        }

        function printLabel() {
            const frame = $('labelFrame');
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                window.open(frame.src, '_blank');
            }
        }

        // ---- Selecteren ----
        function toggleAll(source) {
            document.querySelectorAll('.order-checkbox').forEach(cb => cb.checked = source.checked);
            updateBulkBar();
        }

        function updateBulkBar() {
            const all = document.querySelectorAll('.order-checkbox');
            if (!all.length) return;
            const checked = [...all].filter(cb => cb.checked).length;

            $('selectedCount').textContent = checked;
            $('bulkBar').hidden = checked === 0;
            $('titel').hidden = checked > 0;
            $('selectAll').checked = checked === all.length;
            $('selectAll').indeterminate = checked > 0 && checked < all.length;
        }

        function clearSelection() {
            document.querySelectorAll('.order-checkbox').forEach(cb => cb.checked = false);
            updateBulkBar();
            $('selectAll').focus();
        }

        function submitBulk(action, question) {
            const checked = document.querySelectorAll('.order-checkbox:checked');
            if (checked.length === 0) return;
            if (confirm(question.replace('{n}', checked.length))) {
                $('bulkForm').action = action;
                $('bulkForm').submit();
            }
        }

        function confirmBulkDelete() {
            submitBulk(@json(route('admin.orders.bulk-delete')), 'Weet je zeker dat je {n} bestelling(en) wilt verwijderen? Dit kan niet ongedaan worden gemaakt.');
        }

        function confirmBulkArchive() {
            submitBulk(@json(route('admin.orders.bulk-archive')), '{n} bestelling(en) archiveren? De ordergegevens en facturen blijven bewaard, de PDF\'s worden verwijderd.');
        }

        function confirmBulkUnarchive() {
            submitBulk(@json(route('admin.orders.bulk-unarchive')), '{n} bestelling(en) terugzetten uit het archief? De PDF komt niet terug.');
        }

        // ---- Start: selectie die de browser onthield, en een bestelling uit de URL ----
        updateBulkBar();
        volgUrl();
        const focusNummer = sessionStorage.getItem('pmp-admin-focus');
        sessionStorage.removeItem('pmp-admin-focus');
        if (focusNummer && !openNummer) vind('rij', focusNummer)?.querySelector('.klant a').focus();
    </script>
</body>
</html>
