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
        .tabs { display: flex; gap: 4px; margin-right: auto; }
        .tabs a { padding: 7px 15px; border-radius: 99px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .tabs a:hover { background: var(--papier); }
        .tabs a.active { background: var(--inkt); color: white; }
        .money-toggle { background: white; border: 1px solid var(--lijn); color: var(--inkt); padding: 7px 13px; border-radius: 10px; font-family: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
        .money-toggle:hover { background: var(--papier); }
        .money-toggle[aria-pressed="true"] { background: var(--inkt); color: white; border-color: var(--inkt); }
        .hide-money .money { filter: blur(7px); user-select: none; }

        .bulk-bar { display: none; align-items: center; flex-wrap: wrap; gap: 12px; padding: 12px 22px; background: var(--inkt); color: white; font-size: 14px; }
        .bulk-bar.active { display: flex; }
        .bulk-bar .count { font-weight: 800; font-size: 18px; }

        /* Rijen: geel is afhalen, cyaan is verzenden; vol zolang er iets moet gebeuren, licht als het klaar is */
        .orders th, .orders td { padding-left: 10px; padding-right: 10px; white-space: nowrap; }
        .orders th { padding-top: 6px; padding-bottom: 8px; }
        .orders tbody td { padding-top: 12px; padding-bottom: 12px; vertical-align: middle; border-top: 5px solid white; }
        .orders .verzenden { --ticket: var(--cyaan); }
        .orders .afhalen { --ticket: var(--geel); }
        .orders .verzenden.klaar { --ticket: #a9e0f5; }
        .orders .afhalen.klaar { --ticket: #ffeb9c; }
        .orders tbody .verzenden td { background: var(--cyaan-licht); }
        .orders tbody .afhalen td { background: var(--geel-licht); }
        .orders tbody .verzenden.klaar td { background: #f3fbfe; }
        .orders tbody .afhalen.klaar td { background: #fffcef; }
        .orders tbody .verzenden:hover td { background: #c9edfb; }
        .orders tbody .afhalen:hover td { background: #ffeea0; }
        .orders .checkbox-cell { width: 44px; padding-left: 18px; text-align: center; }
        .checkbox-cell input { width: 18px; height: 18px; cursor: pointer; accent-color: var(--rood); vertical-align: middle; }

        /* Bestelnummer als ticket met scheurrand */
        .orders tbody td.ticket-cell { width: 122px; height: 1px; padding: 0 8px 0 0; }
        .ticket { position: relative; display: flex; flex-direction: column; justify-content: center; gap: 5px; height: 100%; min-height: 96px; padding: 10px 12px; background: var(--ticket); }
        .ticket::after { content: ""; position: absolute; top: 0; bottom: 0; right: -5px; width: 10px; background: radial-gradient(circle at 5px 6px, var(--ticket) 0 3.6px, transparent 4px) 0 0 / 10px 12px; }
        .ticket-soort { display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 800; }
        .ticket-soort svg { width: 19px; height: 19px; flex: none; }
        .order-number { font-family: 'DM Mono', ui-monospace, Menlo, monospace; font-size: 13px; font-weight: 500; line-height: 1.3; }

        .orders td.customer { white-space: normal; min-width: 180px; max-width: 220px; overflow-wrap: anywhere; }
        .customer-name { font-size: 15px; font-weight: 700; }
        .customer-email, .file-meta { font-size: 12.5px; color: var(--grijs); }
        .orders td.file-info { white-space: normal; max-width: 240px; }
        .file-name { display: block; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .maatwerk-badge { display: inline-block; padding: 1px 8px; border-radius: 99px; background: #6d28d9; color: white; font-size: 11px; font-weight: 700; margin-right: 4px; }
        .price > .money { font-size: 19px; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
        .mollie-fee { font-size: 11.5px; color: var(--grijs); }
        .date { color: var(--grijs); }

        .status { display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px; border-radius: 99px; font-size: 12.5px; font-weight: 700; background: white; box-shadow: inset 0 0 0 1px rgba(23,23,43,.14); }
        .status::before { content: ""; width: 9px; height: 9px; border-radius: 50%; background: #8b8a96; }
        .status.paid { background: var(--rood); color: white; box-shadow: none; }
        .status.paid::before { background: white; animation: puls 1.8s infinite; }
        .status.processing { background: var(--inkt); color: white; box-shadow: none; }
        .status.processing::before { background: var(--geel); }
        .status.shipped::before { background: #1f9d57; }
        .status.cancelled { color: var(--rood-diep); }
        .status.cancelled::before { background: var(--rood-diep); }
        a.status { text-decoration: none; }
        a.status:hover { text-decoration: underline; }
        @keyframes puls { from { box-shadow: 0 0 0 0 rgba(255,255,255,.7); } to { box-shadow: 0 0 0 8px rgba(255,255,255,0); } }
        .shipment-history { margin-top: 5px; max-width: 124px; white-space: normal; font-size: 11.5px; color: var(--grijs); }
        .shipment-entry + .shipment-entry { margin-top: 4px; }
        .shipment-title, .shipment-links { display: block; }
        .unconfirmed-badge, .refund-badge { display: inline-block; margin-top: 5px; padding: 3px 9px; border-radius: 10px; font-size: 11.5px; font-weight: 700; white-space: normal; max-width: 130px; }
        .unconfirmed-badge { background: #ff9f1c; }
        .refund-badge { background: #ffd9dc; color: #7d101b; max-width: none; white-space: nowrap; }

        .actions-grid { display: flex; flex-wrap: wrap; gap: 5px; width: 246px; }
        .actions-grid form { display: contents; }
        .actions-grid .btn { padding: 7px 8px; gap: 5px; border-radius: 9px; font-size: 12px; }
        .actions-grid .btn svg { width: 15px; height: 15px; }
        .btn-nieuw { border-style: dashed; border-color: #92909b; }
        .afhalen .btn-success { background: var(--geel); border-color: var(--geel); }
        .klaar .btn-primary { background: white; border-color: var(--lijn); color: var(--inkt); }

        .pagination { display: flex; justify-content: center; flex-wrap: wrap; gap: 6px; padding: 20px; }
        .pagination a, .pagination span { padding: 8px 14px; border-radius: 99px; font-size: 14px; font-weight: 600; text-decoration: none; }
        .pagination a:hover { background: var(--papier); }
        .pagination span { color: var(--grijs); }
        .pagination .current { background: var(--inkt); color: white; }
        .empty-state { text-align: center; padding: 64px 32px; color: var(--grijs); }
        .empty-state svg { width: 64px; height: 64px; margin-bottom: 16px; color: var(--rood); }

        /* Verzendvenster */
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(23,23,43,.72); z-index: 1000; align-items: center; justify-content: center; padding: 14px; }
        .modal-overlay.active { display: flex; }
        .modal { background: white; border-radius: 20px; border-top: 10px solid var(--cyaan); padding: 26px 30px 30px; width: 100%; max-width: 440px; max-height: 94vh; overflow-y: auto; box-shadow: 0 30px 60px -10px rgba(0,0,0,.5); }
        .modal-overlay.active .modal { animation: op .25s cubic-bezier(.2,.9,.25,1); }
        @keyframes op { from { transform: translateY(18px); opacity: 0; } }
        .modal h3 { font-size: 22px; font-weight: 800; letter-spacing: -.02em; margin-bottom: 16px; }
        .modal .form-group { margin-bottom: 16px; }
        .modal label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 6px; }
        .modal input, .modal select, .modal textarea { width: 100%; padding: 10px 14px; border: 2px solid var(--lijn); border-radius: 10px; font-family: inherit; font-size: 15px; }
        .modal textarea { font-size: 14px; line-height: 1.5; resize: vertical; }
        .modal input:focus, .modal select:focus, .modal textarea:focus { outline: none; border-color: var(--cyaan); }
        .modal input[readonly] { background: var(--papier); }
        .modal [hidden] { display: none !important; }
        .modal.wide { max-width: 520px; }
        .modal .choice { display: flex; flex-wrap: wrap; gap: 8px; }
        .modal .choice label { flex: 1; display: flex; align-items: center; gap: 8px; margin: 0; padding: 10px 12px; border: 2px solid var(--lijn); border-radius: 10px; cursor: pointer; }
        .modal .choice input { width: auto; accent-color: var(--inkt); }
        .modal .choice label:has(input:checked) { border-color: var(--cyaan); background: var(--cyaan-licht); }
        .postnl-section { border-bottom: 2px dotted #cfcdc5; padding-bottom: 16px; margin-bottom: 16px; }
        .reship-section { border-bottom: 2px dotted #cfcdc5; padding-bottom: 8px; margin-bottom: 16px; }
        .reship-section .choice label { flex: 1 1 45%; font-size: 13px; padding: 8px 10px; }
        .sandbox-badge { font-size: 11px; background: var(--geel); border-radius: 5px; padding: 2px 6px; vertical-align: middle; }
        .label-frame { width: 100%; height: max(320px, 48vh); border: 1px solid var(--lijn); border-radius: 10px; margin: 12px 0; }
        .label-tools { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .label-tools a, .manual-link { font-size: 13px; }
        .field-hint { font-size: 12px; color: var(--grijs); margin-top: 4px; }
        .modal-actions { display: flex; gap: 10px; margin-top: 24px; }
        .modal-actions .btn { flex: 1; justify-content: center; }

        @media (max-width: 1340px) {
            .orders th, .orders td { padding-left: 7px; padding-right: 7px; }
            .orders td.customer { min-width: 165px; }
            .orders td.file-info { max-width: 205px; }
        }
    </style>
    <script>
        // Per apparaat onthouden; staat vóór de pagina getekend wordt, dus geen flits
        if (localStorage.getItem('pmp-admin-hide-money') === '1') document.documentElement.classList.add('hide-money');
    </script>
</head>
<body>
    @include('admin.partials.kop', ['titel' => $archive ? 'Archief' : 'Bestellingen', 'actief' => 'orders'])

    <div class="container">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-error">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif
        @include('admin.partials.backup-notice')

        <div class="stats">
            <div class="stat-card rood">
                <div class="label">Te printen</div>
                <div class="value">{{ $toPrintCount }}</div>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 9V2h12v7M6 18H2V9h20v9h-4M6 14h12v8H6z"/></svg>
            </div>
            <div class="stat-card cyaan">
                <div class="label">Verzonden vandaag</div>
                <div class="value">{{ $shippedTodayCount }}</div>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M1 4h14v12H1zM15 8h4l4 4v4h-8z"/><circle cx="6" cy="18.5" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/></svg>
            </div>
            <div class="stat-card">
                <div class="label">Nieuwe aanvragen</div>
                <div class="value">{{ $newQuoteCount }}</div>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M2 4h20v16H2zM2 5l10 8 10-8"/></svg>
            </div>
            <div class="stat-card inkt">
                <div class="label">Actieve bestellingen</div>
                <div class="value">{{ $activeCount }}</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>{{ $archive ? 'Archief' : 'Bestellingen' }}</h2>
                <nav class="tabs">
                    <a href="{{ route('admin.orders') }}" class="{{ $archive ? '' : 'active' }}">Actief ({{ $activeCount }})</a>
                    <a href="{{ route('admin.orders', ['archief' => 1]) }}" class="{{ $archive ? 'active' : '' }}">Archief ({{ $archivedCount }})</a>
                </nav>
                <button type="button" class="money-toggle" id="moneyToggle" aria-pressed="false" onclick="toggleMoney()">Bedragen verbergen</button>
            </div>

            @if($orders->count() > 0)
                <div class="bulk-bar" id="bulkBar">
                    <span><span class="count" id="selectedCount">0</span> geselecteerd</span>
                    @if($archive)
                        <button type="button" class="btn btn-secondary" onclick="confirmBulkUnarchive()">Terugzetten</button>
                    @else
                        <button type="button" class="btn btn-archive" onclick="confirmBulkArchive()">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;">
                                <polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/>
                            </svg>
                            Archiveren
                        </button>
                    @endif
                    <button type="button" class="btn btn-danger" onclick="confirmBulkDelete()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;">
                            <polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                        </svg>
                        Verwijderen
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="clearSelection()">Annuleren</button>
                </div>
                {{-- Bewust leeg: de checkboxes horen er via form="bulkForm" bij. Een
                     formulier om de tabel heen zou de formulieren in de rijen opslokken.
                     De knop in de balk kiest de actie (verwijderen, archiveren, terugzetten). --}}
                <form id="bulkForm" method="POST" action="{{ route('admin.orders.bulk-delete') }}">
                    @csrf
                </form>
                <div class="table-wrap">
                <table class="orders">
                    <thead>
                        <tr>
                            <th class="checkbox-cell"><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
                            <th>Bestelnr.</th>
                            <th>Klant</th>
                            <th>Bestand</th>
                            <th>Totaal</th>
                            <th>Status</th>
                            <th>Datum</th>
                            <th>Acties</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($orders as $order)
                            @php $isPickup = $order->delivery_type === 'pickup'; @endphp
                            <tr @class(['afhalen' => $isPickup, 'verzenden' => !$isPickup, 'klaar' => !in_array($order->status, ['paid', 'processing'], true)])>
                                <td class="checkbox-cell">
                                    <input type="checkbox" form="bulkForm" name="order_numbers[]" value="{{ $order->order_number }}" class="order-checkbox" onchange="updateBulkBar()">
                                </td>
                                <td class="ticket-cell">
                                    <div class="ticket">
                                        <span class="ticket-soort">
                                            @if($isPickup)
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M3 9l1.5-6h15L21 9M4 11v10h16V11M9 21v-6h6v6"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0z"/></svg>
                                                Afhalen
                                            @else
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M1 4h14v12H1zM15 8h4l4 4v4h-8z"/><circle cx="6" cy="18.5" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/></svg>
                                                Verzenden
                                            @endif
                                        </span>
                                        <span class="order-number" title="{{ $order->order_number }}">{!! collect(explode('-', $order->order_number))->map(fn ($part) => e($part))->join('<br>') !!}</span>
                                    </div>
                                </td>
                                <td class="customer">
                                    <div class="customer-name">{{ $order->customer_name }}</div>
                                    <div class="customer-email">{{ $order->customer_email }}</div>
                                    @php $herkomst = $order->attribution; @endphp
                                    <div class="customer-email" data-herkomst="{{ $herkomst['basis'] }}"
                                         style="color: {{ $herkomst['basis'] === 'onbekend' ? '#5f5e6b' : '#4342b8' }};"
                                         title="{{ $herkomst['raw'] ? collect($herkomst['raw'])->map(fn ($v, $k) => $k . '=' . $v)->implode("\n") : 'Geen herkomstgegevens vastgelegd' }}">
                                        {{ $herkomst['label'] }}@if($herkomst['landing_page']) · instap {{ $herkomst['landing_page'] }}@endif
                                        @foreach($herkomst['notes'] as $note)
                                            <br><span style="font-size: 0.9em; color: #5f5e6b;">{{ $note }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="file-info">
                                    <span class="file-name" title="{{ $order->pdf_original_name }}">{{ $order->pdf_original_name }}</span>
                                    @if($order->isCustomQuote())
                                        <div class="file-meta"><span class="maatwerk-badge">Maatwerk</span> {{ $order->custom_description }}</div>
                                    @endif
                                    <div class="file-meta">
                                        {{ $order->format_label }} • {{ $order->bleed_label }} • {{ $order->pages_label }} pag. • {{ $order->quantity ?? 1 }}× •
                                        @if($order->binding_type === 'booklet')
                                            Geniet
                                        @else
                                            Losbladig {{ $order->print_side === 'double' ? '(2-z)' : '(1-z)' }}
                                        @endif
                                    </div>
                                </td>
                                <td class="price">
                                    <span class="money">€ {{ number_format($order->price_total / 100, 2, ',', '.') }}</span>
                                    @if(session('admin_role') !== 'owner')
                                    @elseif($order->mollie_fee !== null)
                                        @php $refundFee = (int) $order->creditNotes->sum('mollie_fee'); @endphp
                                        <br><small class="mollie-fee" title="Mollie-transactiekosten incl. btw, ingehouden op de balance: betaling € {{ number_format($order->mollie_fee / 100, 2, ',', '.') }}{{ $refundFee > 0 ? ' + terugstorting € ' . number_format($refundFee / 100, 2, ',', '.') : '' }}">Mollie − {{ $order->formatted_mollie_fee }}</small>
                                    @elseif($order->isPaid() && $order->mollie_payment_id)
                                        <br><small class="mollie-fee" title="Nog niet opgehaald; wordt dagelijks bijgewerkt via mollie:sync-fees">Mollie-kosten volgen</small>
                                    @endif
                                </td>
                                <td>
                                    @php $trackUrl = in_array($order->status, ['shipped', 'delivered'], true) ? $order->trackTraceUrl() : null; @endphp
                                    <{{ $trackUrl ? 'a' : 'span' }} class="status {{ $order->status }}"@if($trackUrl) href="{{ $trackUrl }}" target="_blank" rel="noopener" title="Volgen bij PostNL: {{ $order->latest_track_trace }}"@endif>
                                        @switch($order->status)
                                            @case('pending') In afwachting @break
                                            @case('paid') Betaald @break
                                            @case('processing') In productie @break
                                            @case('shipped') Verzonden @break
                                            @case('delivered') Afgeleverd @break
                                            @case('cancelled') Geannuleerd @break
                                            @default {{ $order->status }}
                                        @endswitch
                                    </{{ $trackUrl ? 'a' : 'span' }}>
                                    @php $extraShipments = $order->shipments->filter(fn ($s) => $s->isReship() && $s->shipped_at); @endphp
                                    @if($extraShipments->isNotEmpty())
                                        <div class="shipment-history">
                                            @foreach($extraShipments as $shipment)
                                                <div class="shipment-entry">
                                                    <span class="shipment-title">{{ $shipment->title }} · {{ $shipment->shipped_at->format('d-m') }}</span>
                                                    <span class="shipment-links">
                                                    @if($shipment->track_trace && $order->trackTraceUrl($shipment->track_trace))
                                                        <a href="{{ $order->trackTraceUrl($shipment->track_trace) }}" target="_blank" rel="noopener">volgen</a> ·
                                                    @endif
                                                    @if($shipment->postnl_label_path)
                                                        <a href="{{ route('admin.order.shipment.label', [$order->order_number, $shipment->sequence]) }}" target="_blank">label</a> ·
                                                    @endif
                                                    <a href="/admin/orders/{{ $order->order_number }}/pakbon?zending={{ $shipment->sequence }}" target="_blank">pakbon</a>
                                                    </span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if($order->hasUnconfirmedLabel())
                                        <br><span class="unconfirmed-badge" title="Het PostNL-label bestaat, maar de verzending is niet bevestigd. Klik op {{ $order->canReship() ? 'Opnieuw verzenden' : 'Verzenden' }} en bevestig; dan krijgt de klant de verzendmail.">Label gemaakt, niet bevestigd</span>
                                    @endif
                                    @if($order->creditNotes->isNotEmpty())
                                        <br><span class="refund-badge" title="{{ $order->creditNotes->pluck('credit_number')->join(', ') }}">Terugbetaald <span class="money">€ {{ number_format($order->refunded_amount / 100, 2, ',', '.') }}</span></span>
                                    @endif
                                </td>
                                <td class="date">
                                    {{ $order->created_at->format('d-m-Y') }}<br>
                                    <small>{{ $order->created_at->format('H:i') }}</small>
                                </td>
                                <td>
                                    <div class="actions-grid">
                                    @if($order->pdf_path)
                                        <a href="/admin/orders/{{ $order->order_number }}/pdf" class="btn btn-secondary" title="Download originele PDF">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                                <polyline points="7 10 12 15 17 10"/>
                                                <line x1="12" y1="15" x2="12" y2="3"/>
                                            </svg>
                                            PDF
                                        </a>
                                    @endif
                                    @if($order->pdf_path && $order->status !== 'pending' && $order->status !== 'cancelled')
                                        <a href="/admin/orders/{{ $order->order_number }}/imposed" class="btn btn-primary" title="Download inslag PDF (drukklaar)">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                                <line x1="12" y1="3" x2="12" y2="21"/>
                                            </svg>
                                            Inslag
                                        </a>
                                    @endif
                                    <a href="/admin/orders/{{ $order->order_number }}/pakbon" class="btn btn-secondary" target="_blank" title="Pakbon">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                            <line x1="16" y1="13" x2="8" y2="13"/>
                                            <line x1="16" y1="17" x2="8" y2="17"/>
                                            <polyline points="10 9 9 9 8 9"/>
                                        </svg>
                                        Pakbon
                                    </a>
                                    @if($order->isPaid())
                                        @php $invoice = \App\Models\Invoice::where('order_id', $order->id)->first(); @endphp
                                        @if($invoice)
                                            <a href="/admin/orders/{{ $order->order_number }}/invoice" class="btn btn-secondary" target="_blank" title="Download factuur {{ $invoice->invoice_number }}">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                    <line x1="9" y1="15" x2="15" y2="15"/>
                                                </svg>
                                                Factuur
                                            </a>
                                            <button type="button" class="btn btn-secondary" onclick="resendInvoice('{{ $order->order_number }}', '{{ $invoice->invoice_number }}', '{{ $order->customer_email }}')" title="Factuur nogmaals mailen naar {{ $order->customer_email }}">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <line x1="22" y1="2" x2="11" y2="13"/>
                                                    <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                                                </svg>
                                            </button>
                                        @else
                                            <button type="button" class="btn btn-secondary btn-nieuw" onclick="createInvoice('{{ $order->order_number }}')" title="Factuur aanmaken voor deze bestelling">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                    <polyline points="14 2 14 8 20 8"/>
                                                    <line x1="12" y1="11" x2="12" y2="17"/>
                                                    <line x1="9" y1="14" x2="15" y2="14"/>
                                                </svg>
                                                + Factuur
                                            </button>
                                        @endif
                                    @endif
                                    @foreach($order->creditNotes as $creditNote)
                                        <a href="/admin/credit-notes/{{ $creditNote->credit_number }}" class="btn btn-secondary" target="_blank" title="Download creditnota {{ $creditNote->credit_number }} ({{ $creditNote->formatted_total }})">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                                <line x1="9" y1="15" x2="15" y2="15"/>
                                            </svg>
                                            Creditnota
                                        </a>
                                    @endforeach
                                    @if($order->status === 'paid' && !$order->archived_at)
                                        @if($order->delivery_type === 'pickup')
                                            <form method="POST" action="/admin/orders/{{ $order->order_number }}/ship" onsubmit="return confirm({{ \Illuminate\Support\Js::from($order->customer_name . ' krijgt een afhaalmail op ' . $order->customer_email . '. Doorgaan?') }})">
                                                @csrf
                                                <input type="hidden" name="status" value="shipped">
                                                <input type="hidden" name="pickup" value="1">
                                                <button type="submit" class="btn btn-success" title="Markeer als klaar voor afhalen">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                                        <polyline points="9 22 9 12 15 12 15 22"/>
                                                    </svg>
                                                    Klaar voor afhalen
                                                </button>
                                            </form>
                                        @else
                                            @php $postnl = $postnlEnabled && \App\Services\PostNLService::supports($order); @endphp
                                            <button type="button" class="btn btn-success" data-ship="{{ $order->order_number }}" onclick="openShipModal({{ \Illuminate\Support\Js::from([
                                                'orderNumber' => $order->order_number,
                                                'customer' => $order->customer_name,
                                                'postnl' => $postnl,
                                                'product' => $order->postnl_product ?? \App\Services\PostNLService::defaultProduct($order),
                                                'barcode' => $order->postnl_barcode,
                                                'labelUrl' => $postnl && $order->postnl_label_path ? route('admin.order.label', $order->order_number) : null,
                                            ]) }})" title="{{ $postnl ? 'Label maken en verzenden' : 'Markeer als verzonden' }}">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <rect x="1" y="3" width="15" height="13"/>
                                                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/>
                                                    <circle cx="5.5" cy="18.5" r="2.5"/>
                                                    <circle cx="18.5" cy="18.5" r="2.5"/>
                                                </svg>
                                                Verzenden
                                            </button>
                                        @endif
                                    @endif
                                    @if($order->canReship())
                                        @php $pending = $order->shipments->first(fn ($s) => !$s->shipped_at); @endphp
                                        <button type="button" class="btn btn-secondary" data-reship="{{ $order->order_number }}" onclick="openShipModal({{ \Illuminate\Support\Js::from([
                                            'orderNumber' => $order->order_number,
                                            'reship' => true,
                                            'pickup' => $order->delivery_type === 'pickup',
                                            'postnl' => $postnlEnabled && \App\Services\PostNLService::supports($order),
                                            'product' => $pending?->postnl_product ?? $order->postnl_product ?? \App\Services\PostNLService::defaultProduct($order),
                                            'barcode' => $pending?->track_trace,
                                            'labelUrl' => $pending?->postnl_label_path ? route('admin.order.shipment.label', [$order->order_number, $pending->sequence]) : null,
                                            'sequence' => $pending?->sequence ?? max(1, (int) $order->shipments->max('sequence')) + 1,
                                            'customer' => $order->customer_name,
                                        ]) }})" title="Herdruk, vervanging of nalevering versturen">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="1 4 1 10 7 10"/>
                                                <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
                                            </svg>
                                            Opnieuw verzenden
                                        </button>
                                    @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <form id="singleDeleteForm" method="POST" style="display:none;">
                    @csrf
                    @method('DELETE')
                </form>

                <form id="createInvoiceForm" method="POST" style="display:none;">
                    @csrf
                </form>

                <form id="resendInvoiceForm" method="POST" style="display:none;">
                    @csrf
                </form>

                @if($orders->hasPages())
                    <div class="pagination">
                        @if($orders->onFirstPage())
                            <span>← Vorige</span>
                        @else
                            <a href="{{ $orders->previousPageUrl() }}">← Vorige</a>
                        @endif
                        
                        @foreach($orders->getUrlRange(1, $orders->lastPage()) as $page => $url)
                            @if($page == $orders->currentPage())
                                <span class="current">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}">{{ $page }}</a>
                            @endif
                        @endforeach
                        
                        @if($orders->hasMorePages())
                            <a href="{{ $orders->nextPageUrl() }}">Volgende →</a>
                        @else
                            <span>Volgende →</span>
                        @endif
                    </div>
                @endif
            @else
                <div class="empty-state">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                        <path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    @if($archive)
                        <h3>Het archief is leeg</h3>
                        <p>Gearchiveerde bestellingen verschijnen hier, zonder PDF.</p>
                    @else
                        <h3>Geen actieve bestellingen</h3>
                        <p>Zodra er bestellingen binnenkomen, verschijnen ze hier.</p>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- Verzend Modal -->
    <div class="modal-overlay" id="shipModal">
        <div class="modal" id="shipModalBox">
            <h3><span id="shipTitle">📦 Bestelling verzenden</span> <span id="shipOrderNumber" style="color:#5f5e6b;font-weight:500;font-size:0.9rem;letter-spacing:0;"></span></h3>

            <form id="shipForm" method="POST" onsubmit="return confirmShip()">
                @csrf
                <input type="hidden" name="status" value="shipped">

            {{-- Opnieuw verzenden: reden en bericht komen in de mail aan de klant --}}
            <div class="reship-section" id="reshipSection" hidden>
                <div class="form-group">
                    <label>Reden</label>
                    <div class="choice">
                        @foreach(\App\Models\OrderShipment::REASONS as $key => $reason)
                            <label><input type="radio" name="reason" value="{{ $key }}" data-message="{{ $reason['message'] }}" onchange="applyReason(this)"> {{ $reason['label'] }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="form-group">
                    <label for="customerMessage">Bericht aan de klant</label>
                    <textarea id="customerMessage" name="customer_message" rows="4" maxlength="1000"></textarea>
                    <div class="field-hint">Komt bovenaan de mail en op niets anders. Pas gerust aan.</div>
                </div>
            </div>

            {{-- Label via PostNL; buitenland of een PostNL-storing: code hieronder handmatig invullen --}}
            <div class="postnl-section" id="postnlSection" hidden>
                <div class="form-group">
                    <label>Verzendvorm
                        @if(config('postnl.sandbox'))<span class="sandbox-badge" title="Testlabels: niet gebruiken voor echte zendingen">SANDBOX</span>@endif
                    </label>
                    <div class="choice">
                        @foreach(config('postnl.products') as $key => $product)
                            <label><input type="radio" name="postnl_product" value="{{ $key }}"> {{ $product['label'] }}</label>
                        @endforeach
                    </div>
                </div>
                <button type="button" class="btn btn-primary" id="labelButton" onclick="createLabel()">Label maken via PostNL</button>
                <div class="alert alert-error" id="labelError" style="margin:0.75rem 0 0;" hidden></div>

                <div id="labelPreview" hidden>
                    <iframe class="label-frame" id="labelFrame" title="PostNL-label"></iframe>
                    <div class="label-tools">
                        <button type="button" class="btn btn-primary" onclick="printLabel()">🖨️ Printen</button>
                        <a id="labelOpen" href="#" target="_blank">Openen in nieuw tabblad</a>
                        <button type="button" class="btn btn-secondary" style="margin-left:auto;" onclick="createLabel(true)">Nieuw label maken</button>
                    </div>
                </div>
            </div>

                <div class="form-group" id="trackTraceGroup">
                    <label for="track_trace" id="trackTraceLabel">Track & Trace code (optioneel)</label>
                    <input type="text" id="track_trace" name="track_trace" placeholder="3S...">
                </div>
                <a href="#" class="manual-link" id="manualLink" onclick="showManualTrackTrace(); return false;" hidden>Code handmatig invullen</a>

                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeShipModal()">Annuleren</button>
                    <button type="submit" class="btn btn-success" id="shipSubmit">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        <span>Verzenden</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function toggleMoney() {
            const hidden = document.documentElement.classList.toggle('hide-money');
            localStorage.setItem('pmp-admin-hide-money', hidden ? '1' : '0');
            syncMoneyToggle();
        }
        function syncMoneyToggle() {
            const button = document.getElementById('moneyToggle');
            if (!button) return;
            const hidden = document.documentElement.classList.contains('hide-money');
            button.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            button.textContent = hidden ? 'Bedragen tonen' : 'Bedragen verbergen';
        }
        syncMoneyToggle();

        let shipOrder = null;

        function openShipModal(order) {
            shipOrder = order;
            const base = '/admin/orders/' + order.orderNumber;
            document.getElementById('shipForm').action = base + (order.reship ? '/reship' : '/ship');
            document.getElementById('shipTitle').textContent = order.reship
                ? '🔁 Opnieuw verzenden · zending ' + order.sequence
                : '📦 Bestelling verzenden';
            document.getElementById('shipOrderNumber').textContent = order.orderNumber;
            document.getElementById('reshipSection').hidden = !order.reship;
            if (order.reship) {
                document.getElementById('customerMessage').value = '';
                const first = document.querySelector('input[name="reason"]');
                first.checked = true;
                applyReason(first);
            }
            document.getElementById('postnlSection').hidden = !order.postnl;
            document.getElementById('labelError').hidden = true;
            document.querySelectorAll('input[name="postnl_product"]').forEach(r => r.checked = r.value === order.product);

            if (order.postnl && order.labelUrl) {
                showLabel(order.labelUrl, order.barcode);
            } else {
                document.getElementById('labelPreview').hidden = true;
                document.getElementById('labelButton').hidden = false;
                document.getElementById('shipModalBox').classList.remove('wide');
                setTrackTrace(order.pickup ? 'none' : (order.postnl ? 'hidden' : 'manual'));
                setShipSubmit(order.pickup ? 'Afhaalmail versturen' : (order.postnl ? 'Zonder label verzenden' : 'Verzenden'));
            }
            document.getElementById('shipModal').classList.add('active');
        }

        // Standaardtekst bij de reden; een eigen tekst blijft staan
        let reasonMessage = '';
        function applyReason(radio) {
            const field = document.getElementById('customerMessage');
            if (field.value.trim() === '' || field.value === reasonMessage) {
                field.value = radio.dataset.message;
            }
            reasonMessage = radio.dataset.message;
        }

        // Zonder Track & Trace krijgt de klant niets om te volgen: eerst bevestigen
        function confirmShip() {
            if (shipOrder.reship) {
                const reason = document.querySelector('input[name="reason"]:checked')?.value;
                if (reason === 'anders' && document.getElementById('customerMessage').value.trim() === '') {
                    alert('Vul bij "Anders" een bericht voor de klant in.');
                    return false;
                }
            }
            if (shipOrder.pickup || document.getElementById('track_trace').value.trim() !== '') {
                return true;
            }
            const who = shipOrder.customer || 'De klant';
            return confirm(shipOrder.postnl
                ? 'Verzenden zonder PostNL-label?\n\n' + who + ' krijgt een verzendmail zonder Track & Trace en PostNL heeft deze zending niet.\n\nWeet je het zeker?'
                : 'Verzenden zonder Track & Trace?\n\n' + who + ' krijgt een verzendmail zonder code om het pakket te volgen.\n\nWeet je het zeker?');
        }

        // PostNL vult de code zelf in; handmatig alleen bij buitenland of een storing
        function setTrackTrace(mode) {
            const input = document.getElementById('track_trace');
            document.getElementById('trackTraceGroup').hidden = mode === 'hidden' || mode === 'none';
            document.getElementById('manualLink').hidden = mode === 'manual' || mode === 'none' || !shipOrder.postnl;
            document.getElementById('trackTraceLabel').textContent =
                mode === 'auto' ? 'Track & Trace (automatisch van PostNL)' : 'Track & Trace code (optioneel)';
            input.readOnly = mode === 'auto';
        }

        function showManualTrackTrace() {
            setTrackTrace('manual');
            document.getElementById('track_trace').focus();
        }

        function showLabel(url, barcode) {
            const src = url + '?t=' + Date.now();
            document.getElementById('labelFrame').src = src;
            document.getElementById('labelOpen').href = src;
            document.getElementById('labelPreview').hidden = false;
            document.getElementById('labelButton').hidden = true;
            document.getElementById('shipModalBox').classList.add('wide');
            document.getElementById('track_trace').value = barcode || '';
            setTrackTrace('auto');
            setShipSubmit('Bevestig verzending & mail klant');
        }

        function setShipSubmit(text) {
            document.querySelector('#shipSubmit span').textContent = text;
        }

        async function createLabel(replace = false) {
            if (replace && !confirm('Een nieuw label maken? Gebruik daarna alleen het nieuwe label; het oude vervalt.')) return;

            const button = document.getElementById('labelButton');
            const error = document.getElementById('labelError');
            const product = document.querySelector('input[name="postnl_product"]:checked')?.value;
            button.disabled = true;
            button.textContent = 'Label wordt gemaakt…';
            error.hidden = true;

            try {
                const response = await fetch('/admin/orders/' + shipOrder.orderNumber + (shipOrder.reship ? '/reship/label' : '/label'), {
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
                shipOrder.labelUrl = data.label_url;
                shipOrder.barcode = data.barcode;
                shipOrder.product = product;
                showLabel(data.label_url, data.barcode);
            } catch (e) {
                error.textContent = e.message + ' Je kunt de Track & Trace-code ook handmatig invullen.';
                error.hidden = false;
            } finally {
                button.disabled = false;
                button.textContent = 'Label maken via PostNL';
            }
        }

        function printLabel() {
            const frame = document.getElementById('labelFrame');
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                window.open(frame.src, '_blank');
            }
        }

        function closeShipModal() {
            // Met een label maar zonder bevestiging blijft de status staan en krijgt de klant geen mail
            const hasLabel = !!(shipOrder && shipOrder.labelUrl);
            if (hasLabel && !confirm('Het label is gemaakt, maar de verzending is nog niet bevestigd.\n\n'
                + (shipOrder.customer || 'De klant') + ' krijgt pas een verzendmail als je op "Bevestig verzending & mail klant" klikt.\n\nToch sluiten zonder te bevestigen?')) {
                return;
            }
            document.getElementById('shipModal').classList.remove('active');
            document.getElementById('track_trace').value = '';
            document.getElementById('labelFrame').removeAttribute('src');
            // Herladen: dan staat het label in de knop en de melding "niet bevestigd" in de rij
            if (hasLabel) location.reload();
        }
        
        document.getElementById('shipModal').addEventListener('click', function(e) {
            if (e.target === this) closeShipModal();
        });

        // Invoice creation
        function createInvoice(orderNumber) {
            const form = document.getElementById('createInvoiceForm');
            form.action = '/admin/orders/' + orderNumber + '/invoice';
            form.submit();
        }

        // Resend invoice email
        function resendInvoice(orderNumber, invoiceNumber, email) {
            if (confirm('Factuur ' + invoiceNumber + ' nogmaals versturen naar ' + email + '?')) {
                const form = document.getElementById('resendInvoiceForm');
                form.action = '/admin/orders/' + orderNumber + '/invoice/resend';
                form.submit();
            }
        }

        // Delete functionality
        function confirmDelete(orderNumber) {
            if (confirm('Weet je zeker dat je bestelling ' + orderNumber + ' wilt verwijderen?')) {
                const form = document.getElementById('singleDeleteForm');
                form.action = '/admin/orders/' + orderNumber;
                form.submit();
            }
        }

        // Bulk selection
        function toggleAll(source) {
            document.querySelectorAll('.order-checkbox').forEach(cb => cb.checked = source.checked);
            updateBulkBar();
        }

        function updateBulkBar() {
            const checked = document.querySelectorAll('.order-checkbox:checked');
            const bar = document.getElementById('bulkBar');
            const count = document.getElementById('selectedCount');
            const selectAll = document.getElementById('selectAll');
            const allBoxes = document.querySelectorAll('.order-checkbox');

            count.textContent = checked.length;
            bar.classList.toggle('active', checked.length > 0);
            selectAll.checked = allBoxes.length > 0 && checked.length === allBoxes.length;
            selectAll.indeterminate = checked.length > 0 && checked.length < allBoxes.length;
        }

        function clearSelection() {
            document.querySelectorAll('.order-checkbox').forEach(cb => cb.checked = false);
            document.getElementById('selectAll').checked = false;
            updateBulkBar();
        }

        function submitBulk(action, question) {
            const checked = document.querySelectorAll('.order-checkbox:checked');
            if (checked.length === 0) return;
            if (confirm(question.replace('{n}', checked.length))) {
                const form = document.getElementById('bulkForm');
                form.action = action;
                form.submit();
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
    </script>
</body>
</html>
