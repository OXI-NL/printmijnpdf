@php
    use App\Services\FinanceSummaryService as F;
    $maanden = ['januari','februari','maart','april','mei','juni','juli','augustus','september','oktober','november','december'];
    $kort = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec'];
    $focusNaam = $maanden[$focusMonth - 1];
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Financieel - PrintMijnPDF Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif; background: #f8f9fa; min-height: 100vh; color: #1a1a2e; line-height: 1.6; }
        .header { background: linear-gradient(135deg, #e63946 0%, #d62839 100%); color: white; padding: 1.5rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .header h1 { font-size: 1.5rem; font-weight: 700; }
        .header-right { display: flex; align-items: center; gap: 1.5rem; }
        .header a { color: white; text-decoration: none; opacity: 0.9; }
        .header a:hover { opacity: 1; }
        .header .user-info { font-size: 14px; opacity: 0.9; }
        .header .logout-btn { background: rgba(255,255,255,0.2); border: none; color: white; padding: 8px 16px; border-radius: 8px; font-family: inherit; font-size: 14px; cursor: pointer; }
        .header .logout-btn:hover { background: rgba(255,255,255,0.3); }
        .container { max-width: 1400px; margin: 0 auto; padding: 2rem; }
        .alert { padding: 1rem 1.25rem; border-radius: 10px; margin-bottom: 1.5rem; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; gap: 1rem; flex-wrap: wrap; }
        .lock-note { font-size: 13px; color: #6c757d; background: #eef0f2; padding: 4px 12px; border-radius: 999px; }
        .years { display: flex; gap: 6px; }
        .years a { padding: 6px 12px; border-radius: 8px; background: white; color: #1a1a2e; text-decoration: none; font-size: 14px; font-weight: 500; box-shadow: 0 1px 4px rgba(0,0,0,0.06); }
        .years a.active { background: #1a1a2e; color: white; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .stat-card { background: white; border-radius: 12px; padding: 1.25rem; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .stat-card.highlight { border-left: 4px solid #e63946; }
        .stat-card .label { font-size: 13px; color: #6c757d; margin-bottom: 4px; }
        .stat-card .value { font-size: 28px; font-weight: 700; }
        .stat-card .sub { font-size: 13px; color: #6c757d; }
        .grid2 { display: grid; grid-template-columns: 1.6fr 1fr; gap: 1.25rem; margin-bottom: 1.5rem; }
        @media (max-width: 1000px) { .grid2 { grid-template-columns: 1fr; } }
        .card { background: white; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 1.5rem; }
        .grid2 .card { margin-bottom: 0; }
        .card-header { padding: 1.1rem 1.5rem; border-bottom: 1px solid #e9ecef; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .card-header h2 { font-size: 1.1rem; font-weight: 600; }
        .bars { display: flex; align-items: flex-end; gap: 10px; height: 220px; padding: 1.25rem 1.5rem 0.75rem; }
        .bar { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; gap: 6px; }
        .bar .fill { width: 100%; background: #fca5a5; border-radius: 6px 6px 0 0; min-height: 2px; }
        .bar.focus .fill { background: #e63946; }
        .bar .amount { font-size: 11px; color: #6c757d; white-space: nowrap; }
        .bar .name { font-size: 12px; color: #6c757d; }
        .kv { padding: 0.5rem 1.5rem 1.25rem; }
        .kv div { display: flex; justify-content: space-between; padding: 0.6rem 0; border-bottom: 1px dashed #e9ecef; font-size: 15px; }
        .kv div:last-child { border-bottom: none; font-weight: 700; }
        .hint { font-size: 12px; color: #b45309; padding: 0 1.5rem 1rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 0.65rem 1.5rem; text-align: right; white-space: nowrap; font-size: 14px; }
        th:first-child, td:first-child { text-align: left; }
        th { background: #f8f9fa; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; }
        tr { border-bottom: 1px solid #e9ecef; }
        tr.focus td { background: #fff5f5; font-weight: 600; }
        tfoot td { font-weight: 700; border-top: 2px solid #e9ecef; }
        .muted { color: #adb5bd; }
        select { padding: 6px 10px; border: 2px solid #e9ecef; border-radius: 8px; font-family: inherit; font-size: 14px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border: none; border-radius: 8px; font-family: inherit; font-size: 14px; font-weight: 600; cursor: pointer; background: #e63946; color: white; }
        .footnote { font-size: 13px; color: #6c757d; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Financieel</h1>
        <div class="header-right">
            <span class="user-info">Ingelogd als: {{ session('admin_username', 'Admin') }}</span>
            <a href="{{ route('admin.orders') }}">← Bestellingen</a>
            <form action="{{ route('admin.logout') }}" method="POST" style="margin: 0;">
                @csrf
                <button type="submit" class="logout-btn">Uitloggen</button>
            </form>
        </div>
    </div>

    <div class="container">
        @if(session('error'))
            <div class="alert alert-error">{{ session('error') }}</div>
        @endif

        <div class="toolbar">
            <nav class="years" aria-label="Jaar">
                @for($y = $currentYear; $y >= 2024; $y--)
                    <a href="{{ route('admin.finance', ['jaar' => $y]) }}" class="{{ $y === $year ? 'active' : '' }}">{{ $y }}</a>
                @endfor
            </nav>
            <span class="lock-note">🔒 Na {{ config('admin.owner_idle_minutes', 15) }} minuten zonder activiteit log je automatisch uit</span>
        </div>

        <div class="stats">
            <div class="stat-card highlight">
                <div class="label">Omzet {{ $focusNaam }} {{ $year }}</div>
                <div class="value">{{ F::euro($focus['gross'] - $focus['credits'], 0) }}</div>
                <div class="sub">{{ $focus['orders'] }} {{ $focus['orders'] === 1 ? 'bestelling' : 'bestellingen' }} · {{ $focusNaam }} {{ $year - 1 }}: {{ F::euro($focusLastYear['gross'] - $focusLastYear['credits'], 0) }}</div>
            </div>
            <div class="stat-card">
                <div class="label">Omzet {{ $year }}@if($year === $currentYear) t/m {{ $focusNaam }}@endif</div>
                <div class="value">{{ F::euro($yearToDate['gross'] - $yearToDate['credits'], 0) }}</div>
                <div class="sub">{{ $year - 1 }} t/m {{ $focusNaam }}: {{ F::euro($previousYearToDate['gross'] - $previousYearToDate['credits'], 0) }}</div>
            </div>
            <div class="stat-card">
                <div class="label">Gem. bestelwaarde {{ $year }}</div>
                <div class="value">{{ $yearTotal['orders'] > 0 ? F::euro(intdiv($yearTotal['gross'], $yearTotal['orders'])) : '—' }}</div>
                <div class="sub">{{ $yearTotal['orders'] }} betaalde bestellingen</div>
            </div>
            <div class="stat-card">
                <div class="label">Omzet sinds de start</div>
                <div class="value">{{ F::euro($allTime, 0) }}</div>
                <div class="sub">min creditnota's</div>
            </div>
        </div>

        <div class="grid2">
            <div class="card">
                <div class="card-header"><h2>Omzet per maand {{ $year }}</h2></div>
                <div class="bars">
                    @foreach($months as $m => $row)
                        @php $omzet = $row['gross'] - $row['credits']; @endphp
                        <div class="bar {{ $m === $focusMonth ? 'focus' : '' }}" title="{{ ucfirst($maanden[$m - 1]) }}: {{ F::euro($omzet) }}">
                            <span class="amount">{{ $omzet > 0 ? F::euro($omzet, 0) : '' }}</span>
                            <div class="fill" style="height: {{ max(0, round($omzet / $maxGross * 100)) }}%"></div>
                            <span class="name">{{ $kort[$m - 1] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h2>{{ ucfirst($focusNaam) }} {{ $year }} in cijfers</h2></div>
                <div class="kv">
                    <div><span>Betaalde bestellingen</span><span>{{ F::euro($focus['gross']) }}</span></div>
                    <div><span>Creditnota's</span><span>{{ F::euro(-$focus['credits']) }}</span></div>
                    <div><span>Mollie-kosten</span><span>{{ F::euro(-$focus['mollie']) }}</span></div>
                    <div><span>Netto ontvangen</span><span>{{ F::euro($focus['net']) }}</span></div>
                </div>
                @if($focus['missing_fees'] > 0)
                    <p class="hint">Van {{ $focus['missing_fees'] }} {{ $focus['missing_fees'] === 1 ? 'betaling zijn' : 'betalingen zijn' }} de Mollie-kosten nog niet bekend.</p>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Maanden {{ $year }}</h2></div>
            <table>
                <thead>
                    <tr><th>Maand</th><th>Bestellingen</th><th>Betaald</th><th>Creditnota's</th><th>Omzet</th><th>Mollie-kosten</th><th>Netto</th></tr>
                </thead>
                <tbody>
                    @foreach($months as $m => $row)
                        @continue($year === $currentYear && $m > $focusMonth)
                        <tr class="{{ $m === $focusMonth ? 'focus' : '' }}">
                            <td>{{ ucfirst($maanden[$m - 1]) }}</td>
                            <td>{{ $row['orders'] ?: '' }}</td>
                            <td>{!! $row['gross'] ? e(F::euro($row['gross'])) : '<span class="muted">—</span>' !!}</td>
                            <td>{{ $row['credits'] ? F::euro(-$row['credits']) : '' }}</td>
                            <td>{{ F::euro($row['gross'] - $row['credits']) }}</td>
                            <td>{{ $row['mollie'] ? F::euro(-$row['mollie']) : '' }}@if($row['missing_fees'] > 0) <span class="muted" title="Kosten van {{ $row['missing_fees'] }} betaling(en) nog onbekend">*</span>@endif</td>
                            <td>{{ F::euro($row['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>Totaal</td>
                        <td>{{ $yearTotal['orders'] }}</td>
                        <td>{{ F::euro($yearTotal['gross']) }}</td>
                        <td>{{ F::euro(-$yearTotal['credits']) }}</td>
                        <td>{{ F::euro($yearTotal['gross'] - $yearTotal['credits']) }}</td>
                        <td>{{ F::euro(-$yearTotal['mollie']) }}</td>
                        <td>{{ F::euro($yearTotal['net']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Maandoverzicht facturen</h2>
                <form method="GET" action="{{ route('admin.invoices.monthly') }}" target="_blank" style="display: flex; gap: 10px; align-items: center;">
                    <select name="month">
                        @foreach($maanden as $i => $maand)
                            <option value="{{ $i + 1 }}" {{ $focusMonth === $i + 1 ? 'selected' : '' }}>{{ ucfirst($maand) }}</option>
                        @endforeach
                    </select>
                    <select name="year">
                        @for($y = $currentYear; $y >= 2024; $y--)
                            <option value="{{ $y }}" {{ $y === $year ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                    <button type="submit" class="btn">Overzicht genereren</button>
                </form>
            </div>
        </div>

        <p class="footnote">Bedragen incl. btw. Een bestelling telt in de maand waarin ze betaald is, een terugbetaling in de maand van de creditnota; net als in het maandoverzicht. Mollie-kosten zoals ingehouden op de balance.</p>
    </div>
</body>
</html>
