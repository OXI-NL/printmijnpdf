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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f8f9fa;
            min-height: 100vh;
            color: #1a1a2e;
            line-height: 1.6;
        }
        .header {
            background: linear-gradient(135deg, #e63946 0%, #d62839 100%);
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 { font-size: 1.5rem; font-weight: 700; }
        .header-right { display: flex; align-items: center; gap: 1.5rem; }
        .header a { color: white; text-decoration: none; opacity: 0.9; }
        .header a:hover { opacity: 1; }
        .header .user-info { font-size: 14px; opacity: 0.9; }
        .header .logout-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            font-family: inherit;
            font-size: 14px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s;
        }
        .header .logout-btn:hover { background: rgba(255,255,255,0.3); }
        .header .logout-btn svg { width: 16px; height: 16px; }
        .container { max-width: 1400px; margin: 0 auto; padding: 2rem; }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1.25rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        .stat-card .label { font-size: 13px; color: #6c757d; margin-bottom: 4px; }
        .stat-card .value { font-size: 28px; font-weight: 700; color: #1a1a2e; }
        .stat-card.highlight .value { color: #e63946; }
        .card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            overflow: hidden;
        }
        .card-header {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-header h2 { font-size: 1.1rem; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 0.75rem 0.75rem; text-align: left; white-space: nowrap; }
        th {
            background: #f8f9fa;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #6c757d;
        }
        tr { border-bottom: 1px solid #e9ecef; }
        tr:hover { background: #f8f9fa; }
        tr:last-child { border-bottom: none; }
        .order-number {
            font-weight: 600;
            color: #e63946;
            font-family: monospace;
            font-size: 13px;
            display: inline-block;
            line-height: 1.35;
        }
        .customer-name { font-weight: 500; }
        .customer-email { font-size: 13px; color: #6c757d; }
        td.customer { white-space: normal; min-width: 200px; max-width: 240px; overflow-wrap: anywhere; }
        .file-info { font-size: 13px; white-space: normal; }
        .file-name { 
            max-width: 200px; 
            overflow: hidden; 
            text-overflow: ellipsis; 
            white-space: nowrap;
            display: block;
        }
        .file-meta { color: #6c757d; font-size: 12px; }
        .price { font-weight: 600; color: #1a1a2e; }
        .status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .status.paid { background: #d4edda; color: #155724; }
        .status.processing { background: #fff3cd; color: #856404; }
        .status.shipped { background: #cce5ff; color: #004085; }
        .status.delivered { background: #e2e3e5; color: #383d41; }
        .status.cancelled { background: #f8d7da; color: #721c24; }
        .status.pending { background: #ffeeba; color: #856404; }
        .mollie-fee { font-weight: 400; font-size: 11px; color: #6c757d; white-space: nowrap; }
        a.status { text-decoration: none; }
        a.status:hover { text-decoration: underline; }
        .shipment-history { margin-top: 6px; font-size: 11px; color: #6c757d; line-height: 1.5; }
        .shipment-history a { color: #495057; }
        .shipment-entry + .shipment-entry { margin-top: 4px; }
        .shipment-title, .shipment-links { display: block; }
        .unconfirmed-badge { display: inline-block; margin-top: 4px; padding: 2px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; background: #fff3cd; color: #856404; }
        .refund-badge { display: inline-block; margin-top: 4px; padding: 2px 8px; border-radius: 20px; font-size: 11px; font-weight: 600; background: #f8d7da; color: #721c24; }
        .checkbox-cell { width: 40px; text-align: center; overflow: visible; text-overflow: clip; }
        .checkbox-cell input[type="checkbox"] {
            width: 18px; height: 18px; cursor: pointer; accent-color: #e63946;
        }
        .bulk-bar {
            display: none;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 1.5rem;
            background: #fff3cd;
            border-bottom: 1px solid #ffc107;
            font-size: 14px;
        }
        .bulk-bar.active { display: flex; }
        .bulk-bar .count { font-weight: 600; }
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        .btn-danger:hover { background: #c82333; }
        .btn-danger-outline {
            background: transparent;
            color: #dc3545;
            border: 1px solid #dc3545;
        }
        .btn-danger-outline:hover { background: #dc3545; color: white; }
        /* Acties in rijen van drie, zodat de tabel ook op een 15-inch scherm past */
        .actions-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            width: 250px;
        }
        .actions-grid form { display: contents; }
        /* Vangnet: past de tabel toch niet, dan horizontaal scrollen in plaats van wegvallen */
        .table-wrap { overflow-x: auto; }
        .tabs { display: flex; gap: 4px; }
        .tabs a {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            color: #495057;
            text-decoration: none;
        }
        .tabs a:hover { background: #f8f9fa; }
        .tabs a.active { background: #e63946; color: white; }
        .btn-archive {
            background: #495057;
            color: white;
        }
        .btn-archive:hover { background: #343a40; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .btn-primary {
            background: #e63946;
            color: white;
        }
        .btn-primary:hover { background: #d62839; }
        .btn-secondary {
            background: #f8f9fa;
            color: #495057;
            border: 1px solid #dee2e6;
        }
        .btn-secondary:hover { background: #e9ecef; }
        .btn-success {
            background: #40c057;
            color: white;
        }
        .btn-success:hover { background: #37a34a; }
        .btn svg { width: 16px; height: 16px; }
        .date { font-size: 13px; color: #6c757d; }
        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            padding: 1.5rem;
        }
        .pagination a, .pagination span {
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 14px;
            text-decoration: none;
        }
        .pagination a { background: #f8f9fa; color: #495057; }
        .pagination a:hover { background: #e9ecef; }
        .pagination .current { background: #e63946; color: white; }
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: #6c757d;
        }
        .empty-state svg { width: 64px; height: 64px; margin-bottom: 1rem; opacity: 0.5; }
        .alert {
            padding: 1rem 1.25rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }
        .modal {
            background: white;
            border-radius: 16px;
            padding: 2rem;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
        }
        .modal h3 { font-size: 1.25rem; margin-bottom: 1rem; }
        .modal .form-group { margin-bottom: 1rem; }
        .modal label { display: block; font-size: 14px; font-weight: 500; margin-bottom: 6px; }
        .modal input, .modal select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-family: inherit;
            font-size: 15px;
        }
        .modal input:focus, .modal select:focus {
            outline: none;
            border-color: #e63946;
        }
        .modal [hidden] { display: none !important; }
        .modal.wide { max-width: 520px; max-height: 92vh; overflow-y: auto; }
        .modal .choice { display: flex; flex-wrap: wrap; gap: 8px; }
        .modal .choice label {
            flex: 1;
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            padding: 10px 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            cursor: pointer;
        }
        .modal .choice input { width: auto; }
        .modal .choice label:has(input:checked) { border-color: #e63946; }
        .postnl-section { border-bottom: 1px solid #e9ecef; padding-bottom: 1rem; margin-bottom: 1rem; }
        .postnl-section .btn, .label-tools .btn { font-size: 14px; padding: 10px 14px; }
        .sandbox-badge { font-size: 11px; background: #fff3cd; color: #856404; border-radius: 4px; padding: 2px 6px; vertical-align: middle; }
        .label-frame { width: 100%; height: max(320px, 48vh); border: 1px solid #dee2e6; border-radius: 8px; margin: 0.75rem 0; }
        .label-tools { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .label-tools a, .manual-link { font-size: 13px; color: #495057; }
        .modal input[readonly] { background: #f8f9fa; color: #495057; }
        .modal textarea { width: 100%; padding: 10px 14px; border: 2px solid #e9ecef; border-radius: 8px; font-family: inherit; font-size: 14px; line-height: 1.5; resize: vertical; }
        .modal textarea:focus { outline: none; border-color: #e63946; }
        .reship-section { border-bottom: 1px solid #e9ecef; padding-bottom: 0.5rem; margin-bottom: 1rem; }
        .reship-section .choice label { flex: 1 1 45%; font-size: 13px; padding: 8px 10px; }
        .field-hint { font-size: 12px; color: #6c757d; margin-top: 4px; }
        .modal-actions { display: flex; gap: 10px; margin-top: 1.5rem; }
        .modal-actions .btn { flex: 1; justify-content: center; }
        @media (max-width: 1024px) {
            .container { padding: 1rem; }
            th, td { padding: 0.75rem; }
        }
        .quote-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 4px; border-radius: 999px; background: white; color: #e63946; font-size: 12px; font-weight: 700; text-align: center; line-height: 20px; }
        .money-toggle { margin-left: auto; margin-right: 1rem; background: white; border: 1px solid #dee2e6; color: #1a1a2e; padding: 6px 12px; border-radius: 8px; font-family: inherit; font-size: 13px; cursor: pointer; }
        .money-toggle:hover { background: #f8f9fa; }
        .money-toggle[aria-pressed="true"] { background: #1a1a2e; color: white; border-color: #1a1a2e; }
        .hide-money .money { filter: blur(6px); user-select: none; }
        .maatwerk-badge { display: inline-block; padding: 1px 8px; border-radius: 999px; background: #ede9fe; color: #6d28d9; font-size: 11px; font-weight: 700; margin-right: 4px; }
    </style>
    <script>
        // Per apparaat onthouden; staat vóór de pagina getekend wordt, dus geen flits
        if (localStorage.getItem('pmp-admin-hide-money') === '1') document.documentElement.classList.add('hide-money');
    </script>
</head>
<body>
    <div class="header">
        <h1>📦 Bestellingen</h1>
        <div class="header-right">
            <span class="user-info">Ingelogd als: {{ session('admin_username', 'Admin') }}</span>
            <a href="{{ route('admin.quotes') }}">Aanvragen @if(($newQuoteCount ?? 0) > 0)<span class="quote-count">{{ $newQuoteCount }}</span>@endif</a>
            @if(session('admin_role') === 'owner')
                <a href="{{ route('admin.finance') }}">Financieel</a>
            @endif
            <a href="{{ route('admin.backup') }}">Back-up</a>
            <a href="/">← Site bekijken</a>
            <form action="{{ route('admin.logout') }}" method="POST" style="margin: 0;">
                @csrf
                <button type="submit" class="logout-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <polyline points="16 17 21 12 16 7"/>
                        <line x1="21" y1="12" x2="9" y2="12"/>
                    </svg>
                    Uitloggen
                </button>
            </form>
        </div>
    </div>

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
            <div class="stat-card highlight">
                <div class="label">Te printen</div>
                <div class="value">{{ $toPrintCount }}</div>
            </div>
            <div class="stat-card">
                <div class="label">Verzonden vandaag</div>
                <div class="value">{{ $shippedTodayCount }}</div>
            </div>
            <div class="stat-card">
                <div class="label">Nieuwe aanvragen</div>
                <div class="value">{{ $newQuoteCount }}</div>
            </div>
            <div class="stat-card">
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
                <table>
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
                            <tr>
                                <td class="checkbox-cell">
                                    <input type="checkbox" form="bulkForm" name="order_numbers[]" value="{{ $order->order_number }}" class="order-checkbox" onchange="updateBulkBar()">
                                </td>
                                <td>
                                    <span class="order-number" title="{{ $order->order_number }}">{!! collect(explode('-', $order->order_number))->map(fn ($part) => e($part))->join('<br>') !!}</span>
                                </td>
                                <td class="customer">
                                    <div class="customer-name">{{ $order->customer_name }}</div>
                                    <div class="customer-email">{{ $order->customer_email }}</div>
                                    @php $herkomst = $order->attribution; @endphp
                                    <div class="customer-email" data-herkomst="{{ $herkomst['basis'] }}"
                                         style="color: {{ $herkomst['basis'] === 'onbekend' ? '#9ca3af' : '#6366f1' }};"
                                         title="{{ $herkomst['raw'] ? collect($herkomst['raw'])->map(fn ($v, $k) => $k . '=' . $v)->implode("\n") : 'Geen herkomstgegevens vastgelegd' }}">
                                        {{ $herkomst['label'] }}@if($herkomst['landing_page']) · instap {{ $herkomst['landing_page'] }}@endif
                                        @foreach($herkomst['notes'] as $note)
                                            <br><span style="font-size: 0.85em; color: #9ca3af;">{{ $note }}</span>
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
                                        • 
                                        @if($order->delivery_type === 'pickup')
                                            <span style="color: #0369a1;">🏪 Afhalen</span>
                                        @else
                                            📦 Verzenden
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
                                            <button type="button" class="btn btn-secondary" onclick="createInvoice('{{ $order->order_number }}')" title="Factuur aanmaken voor deze bestelling" style="border: 1px dashed #6c757d;">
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
            <h3><span id="shipTitle">📦 Bestelling verzenden</span> <span id="shipOrderNumber" style="color:#6c757d;font-weight:400;font-size:0.9rem;"></span></h3>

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
