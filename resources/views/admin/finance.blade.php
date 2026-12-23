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
    @include('admin.partials.stijl')
    <style>
        .top { padding-bottom: 0; }
        .top::before { -webkit-mask: linear-gradient(#000 50px, transparent 152px); mask: linear-gradient(#000 50px, transparent 152px); }
        .container { margin-top: 22px; }
        .held { background: var(--inkt); color: white; }
        .held-in { position: relative; max-width: var(--breed); margin: 0 auto; padding: 0 24px; }
        .years { position: absolute; right: 24px; top: -42px; display: flex; gap: 2px; background: var(--inkt); padding: 4px; border-radius: 99px; }
        .years a { padding: 6px 14px; border-radius: 99px; text-decoration: none; font-size: 14px; font-weight: 700; }
        .years a:hover { background: #3a3a58; }
        .years a.active { background: white; color: var(--inkt); }
        .held-rij { display: grid; grid-template-columns: 330px 1fr; gap: 44px; align-items: end; padding-top: 34px; }
        .maand .label { font-size: 17px; font-weight: 600; }
        .maand .value { font-size: clamp(56px, 6.4vw, 92px); font-weight: 900; letter-spacing: -.06em; line-height: 1; margin: 4px 0 12px; white-space: nowrap; }
        .maand .sub { font-size: 14px; color: #cfcee0; padding-bottom: 40px; }
        .bars { display: flex; align-items: flex-end; gap: 9px; height: 304px; padding-bottom: 14px; }
        .bar { flex: 1; min-width: 0; text-align: center; font-size: 12.5px; font-weight: 600; }
        .bar .amount { display: block; margin-bottom: 6px; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .bar .fill { height: calc(var(--h) * 2.3px); min-height: 3px; border-radius: 7px 7px 0 0; background: white; transform-origin: bottom; animation: groei .8s cubic-bezier(.2,.9,.25,1) both; animation-delay: calc(var(--i) * 45ms); transition: background .2s; }
        .bar:hover .fill { background: var(--cyaan); }
        .bar.focus .fill { background: var(--geel); }
        .bar .name { display: block; margin-top: 8px; }
        .bar.focus .name { color: var(--geel); font-weight: 800; }
        @keyframes groei { from { transform: scaleY(0); } }
        .stats { grid-template-columns: repeat(3, 1fr); }
        .stat-card .value { font-size: 44px; }

        .naast { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 22px; align-items: start; margin-bottom: 22px; }
        .naast .card { margin-bottom: 0; }
        .bon { background: white; padding: 24px 24px 34px; -webkit-mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 18px 100%; mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 18px 100%; }
        .bon h2 { font-size: 22px; font-weight: 800; letter-spacing: -.02em; margin-bottom: 8px; }
        .kv div { display: flex; justify-content: space-between; gap: 12px; padding: 11px 0; border-bottom: 2px dotted #cfcdc5; font-size: 15px; }
        .kv div span:last-child { font-family: 'DM Mono', ui-monospace, monospace; white-space: nowrap; }
        .kv div:last-child { display: block; border-bottom: 0; padding: 16px 0 0; }
        .kv div:last-child span:last-child { display: block; font-family: inherit; font-size: 42px; font-weight: 900; letter-spacing: -.045em; line-height: 1.15; color: var(--rood-diep); }
        .hint { font-size: 13px; color: #8a4500; padding-top: 10px; }

        th, td { text-align: right; padding: 9px 14px; white-space: nowrap; font-variant-numeric: tabular-nums; }
        th:first-child, td:first-child { text-align: left; padding-left: 22px; font-weight: 700; }
        th:last-child, td:last-child { padding-right: 22px; }
        tbody tr.focus td, tbody tr.focus:hover td { background: var(--geel); font-weight: 700; }
        tbody tr.focus .muted { color: inherit; }
        tfoot td { background: var(--inkt); color: white; font-weight: 700; padding-top: 13px; padding-bottom: 13px; }
        select { padding: 9px 12px; border: 1px solid var(--lijn); border-radius: 10px; background: white; font-family: inherit; font-size: 14px; font-weight: 600; }
        .lock-note, .footnote { font-size: 13px; color: var(--grijs); max-width: 80ch; }
        .lock-note { display: block; margin-bottom: 8px; }
        @media (max-width: 1100px) {
            .held-rij, .naast { grid-template-columns: 1fr; gap: 14px; }
            .maand .sub { padding-bottom: 8px; }
            .stats { grid-template-columns: 1fr; }
        }
        @media (max-width: 700px) {
            .held-in { padding: 0 14px; }
            .held-in { padding-top: 12px; }
            .years { position: static; width: max-content; }
            .bars { gap: 3px; }
            .bar { font-size: 9px; }
        }
    </style>
</head>
<body>
    @include('admin.partials.kop', ['titel' => 'Financieel', 'actief' => 'finance'])

    <section class="held" aria-label="Omzet per maand {{ $year }}">
        <div class="held-in">
            <nav class="years" aria-label="Jaar">
                @for($y = $currentYear; $y >= 2024; $y--)
                    <a href="{{ route('admin.finance', ['jaar' => $y]) }}" class="{{ $y === $year ? 'active' : '' }}">{{ $y }}</a>
                @endfor
            </nav>
            <div class="held-rij">
                <div class="maand">
                    <div class="label">Omzet {{ $focusNaam }} {{ $year }}</div>
                    <div class="value">{{ F::euro($focus['gross'] - $focus['credits'], 0) }}</div>
                    <div class="sub">{{ $focus['orders'] }} {{ $focus['orders'] === 1 ? 'bestelling' : 'bestellingen' }} · {{ $focusNaam }} {{ $year - 1 }}: {{ F::euro($focusLastYear['gross'] - $focusLastYear['credits'], 0) }}</div>
                </div>
                <div class="bars">
                    @foreach($months as $m => $row)
                        @php $omzet = $row['gross'] - $row['credits']; @endphp
                        <div class="bar {{ $m === $focusMonth ? 'focus' : '' }}" title="{{ ucfirst($maanden[$m - 1]) }}: {{ F::euro($omzet) }}">
                            <span class="amount">{{ $omzet > 0 ? F::euro($omzet, 0) : '' }}</span>
                            <div class="fill" style="--h: {{ max(0, round($omzet / $maxGross * 100)) }}; --i: {{ $m }}"></div>
                            <span class="name">{{ $kort[$m - 1] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <div class="container">
        @if(session('error'))
            <div class="alert alert-error">{{ session('error') }}</div>
        @endif

        <div class="stats">
            <div class="stat-card rood">
                <div class="label">Omzet {{ $year }}@if($year === $currentYear) t/m {{ $focusNaam }}@endif</div>
                <div class="value">{{ F::euro($yearToDate['gross'] - $yearToDate['credits'], 0) }}</div>
                <div class="sub">{{ $year - 1 }} t/m {{ $focusNaam }}: {{ F::euro($previousYearToDate['gross'] - $previousYearToDate['credits'], 0) }}</div>
            </div>
            <div class="stat-card cyaan">
                <div class="label">Gem. bestelwaarde {{ $year }}</div>
                <div class="value">{{ $yearTotal['orders'] > 0 ? F::euro(intdiv($yearTotal['gross'], $yearTotal['orders'])) : '—' }}</div>
                <div class="sub">{{ $yearTotal['orders'] }} betaalde bestellingen</div>
            </div>
            <div class="stat-card inkt">
                <div class="label">Omzet sinds de start</div>
                <div class="value">{{ F::euro($allTime, 0) }}</div>
                <div class="sub">min creditnota's</div>
            </div>
        </div>

        <div class="naast">
            <section class="bon">
                <h2>{{ ucfirst($focusNaam) }} {{ $year }} in cijfers</h2>
                <div class="kv">
                    <div><span>Betaalde bestellingen</span><span>{{ F::euro($focus['gross']) }}</span></div>
                    <div><span>Creditnota's</span><span>{{ F::euro(-$focus['credits']) }}</span></div>
                    <div><span>Mollie-kosten</span><span>{{ F::euro(-$focus['mollie']) }}</span></div>
                    <div><span>Netto ontvangen</span><span>{{ F::euro($focus['net']) }}</span></div>
                </div>
                @if($focus['missing_fees'] > 0)
                    <p class="hint">Van {{ $focus['missing_fees'] }} {{ $focus['missing_fees'] === 1 ? 'betaling zijn' : 'betalingen zijn' }} de Mollie-kosten nog niet bekend.</p>
                @endif
            </section>

        <div class="card">
            <div class="card-header"><h2>Maanden {{ $year }}</h2></div>
            <div class="table-wrap">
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
        </div>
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
                    <button type="submit" class="btn btn-primary">Overzicht genereren</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Boekhouding</h2>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="{{ route('admin.accounting') }}" class="btn">Boekhoudinstellingen</a>
                    <a href="{{ route('admin.reports') }}" class="btn btn-primary">Maandrapportage voor Exact</a>
                </div>
            </div>
        </div>

        <span class="lock-note">🔒 Na {{ config('admin.owner_idle_minutes', 15) }} minuten zonder activiteit log je automatisch uit</span>
        <p class="footnote">Bedragen incl. btw. Een bestelling telt in de maand waarin ze betaald is, een terugbetaling in de maand van de creditnota; net als in het maandoverzicht. Mollie-kosten zoals ingehouden op de balance.</p>
    </div>
</body>
</html>
