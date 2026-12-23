@php
    use App\Services\FinanceSummaryService as F;
    $maanden = ['januari','februari','maart','april','mei','juni','juli','augustus','september','oktober','november','december'];
    $kort = ['jan','feb','mrt','apr','mei','jun','jul','aug','sep','okt','nov','dec'];
    $focusNaam = $maanden[$focusMonth - 1];
    $naarMaand = fn (int $jaar, int $maand) => route('admin.finance', ['jaar' => $jaar, 'maand' => $maand]);
    $inKort = 8; // zoveel bestellingen staan er eerst in de lijst
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Financieel - PrintMijnPDF Admin</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    @include('admin.partials.stijl')
    <style>
        /* Omzet van de gekozen maand met de maandbalken */
        .omzet { background: var(--blauw); color: #fff; padding: 24px var(--marge) 0; }
        .omzet-in { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 20px 50px; max-width: var(--breed); margin: 0 auto; }
        .maand { flex: 1 1 250px; align-self: stretch; display: flex; flex-direction: column; }
        .maand h1 { font-size: 20px; font-weight: 700; letter-spacing: 0; }
        .maand .value { font-size: clamp(44px, 5vw, 66px); font-weight: 800; letter-spacing: -.045em; line-height: 1.1; white-space: nowrap; }
        .maand .sub { font-size: 16px; color: #d5dcec; }
        .years { display: flex; flex-wrap: wrap; gap: 8px; margin: auto 0 24px; padding-top: 20px; }
        .years a { display: flex; align-items: center; min-height: 44px; padding: 0 16px; border: 1px solid #8fa0c8; border-radius: 6px; color: #fff; font-weight: 700; text-decoration: none; transition: background .15s; }
        .years a:hover { background: var(--blauw-licht); }
        .years a[aria-current] { background: #fff; color: var(--inkt); }
        .bars-vak { flex: 3 1 560px; min-width: 0; overflow-x: auto; }
        .bars { display: grid; grid-template-columns: repeat(12, minmax(46px, 1fr)); gap: 8px; min-width: 640px; }
        .bar { display: flex; flex-direction: column; justify-content: flex-end; height: 250px; color: #fff; text-align: center; text-decoration: none; }
        .bar:hover { color: #fff; }
        .bar .amount { margin-bottom: 5px; font-size: 14px; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .bar .fill { height: calc(var(--h) * 1.7px); min-height: 2px; background: #9eb0dc; transform-origin: bottom; animation: groei .5s ease-out; transition: background .15s; }
        a.bar:hover .fill { background: #fff; }
        .bar .name { padding: 9px 0; font-weight: 700; }
        span.bar .name { color: #9eb0dc; }
        .bar[aria-current] .fill { background: var(--rood); }
        .bar[aria-current] .name { background: #fff; color: var(--inkt); }
        .omzet a:focus-visible { outline-color: #fff; outline-offset: -3px; }
        .omzet .bar[aria-current]:focus-visible { outline-color: #7dd3fc; }
        @keyframes groei { from { transform: scaleY(0); } }

        .financieel { padding-top: 26px; }
        .naast { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 34px 50px; margin-bottom: 46px; }
        .cijfers { flex: 1 1 290px; min-width: 0; }
        .lijst { flex: 3 1 560px; min-width: 0; }
        .lijst h2, .alle h2 { margin-bottom: 8px; }
        .lijst .table-wrap + h2 { margin-top: 34px; }
        .maandkop { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .bladeren { display: flex; }
        .bladeren > * { display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; border: 1px solid var(--rand); font-weight: 700; text-decoration: none; }
        .bladeren > :first-child { border-radius: 6px 0 0 6px; }
        .bladeren > :last-child { border-left: 0; border-radius: 0 6px 6px 0; }
        .bladeren a:hover { background: var(--blauw); color: #fff; }
        .bladeren span { color: #c3c9d4; }
        .kv { margin: 12px 0 20px; font-size: 16px; font-variant-numeric: tabular-nums; }
        .kv div { display: flex; justify-content: space-between; gap: 12px; padding: 9px 0; border-bottom: 1px solid var(--lijn); }
        .kv dd { white-space: nowrap; }
        .kv div:nth-last-child(2) { border-bottom: 2px solid var(--blauw); }
        .kv div:last-child { padding: 11px 0; border-bottom: 0; font-size: 18px; font-weight: 800; }
        .cijfers .alert { font-size: 14px; }
        .onder-elkaar { display: flex; flex-direction: column; gap: 8px; }
        .onder-elkaar .btn { justify-content: flex-start; min-height: 46px; }

        .r { text-align: right; white-space: nowrap; }
        .regels { min-width: 560px; }
        .regels .klant { font-weight: 600; overflow-wrap: anywhere; }
        .regels small { display: block; color: var(--grijs); font-size: 13px; font-weight: 400; }
        .regels .bedrag { font-weight: 600; }
        .regels .levering { display: flex; align-items: center; gap: 8px; font-weight: 600; }
        .regels .afhalen { color: var(--goed); }
        .regels .verzenden { color: var(--verzenden-inkt); }
        .regels .docs { white-space: nowrap; }
        .regels .docs a { display: inline-block; padding: 4px 0; margin-right: 14px; font-weight: 600; }
        .regels.ingekort tbody tr:nth-child(n+{{ $inKort + 1 }}) { display: none; }
        tfoot td { border-top: 2px solid var(--blauw); border-bottom: 0; font-weight: 700; }
        .meer { margin-top: 12px; }
        .alle table { min-width: 760px; }
        .alle tbody a { display: block; font-weight: 700; text-decoration: none; }
        .alle tbody a:hover { text-decoration: underline; }
        .alle .omzet-kolom { font-weight: 700; }
        .overzicht { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 36px 0; }
        .overzicht .veld { width: auto; }
        .overzicht span { margin-right: 6px; font-weight: 700; }
        .footnote { max-width: 80ch; color: var(--grijs); font-size: 13px; }
        @media (max-width: 700px) {
            .omzet { padding-top: 18px; }
            .overzicht span { width: 100%; }
            /* Elke regel een blokje: klant en bedrag boven, datum, levering en documenten eronder */
            .regels, .regels tbody, .regels tfoot { display: block; min-width: 0; }
            .regels thead { display: none; }
            .regels tbody { border-top: 2px solid var(--blauw); }
            .regels tr { display: grid; grid-template-columns: 48px minmax(0, 1fr) auto; gap: 2px 12px; padding: 11px 0; border-bottom: 1px solid var(--lijn); }
            .regels td { padding: 0; border: 0; }
            .regels .klant { order: -2; grid-column: 1 / 3; }
            .regels .bedrag { order: -1; }
            .regels .docs { text-align: right; }
            .regels .docs a { margin: 0 0 0 14px; }
            .regels tfoot tr { grid-template-columns: 1fr auto; border: 0; }
            .regels tfoot td:last-child { display: none; }
        }
    </style>
</head>
<body>
    @include('admin.partials.kop', ['actief' => 'finance'])

    <section class="omzet" aria-label="Omzet per maand {{ $year }}">
        <div class="omzet-in">
            <div class="maand">
                <h1>Omzet {{ $focusNaam }} {{ $year }}</h1>
                <div class="value">{{ F::euro($focus['gross'] - $focus['credits'], 0) }}</div>
                <div class="sub">{{ $focus['orders'] }} {{ $focus['orders'] === 1 ? 'bestelling' : 'bestellingen' }} · {{ $focusNaam }} {{ $year - 1 }}: {{ F::euro($focusLastYear['gross'] - $focusLastYear['credits'], 0) }}</div>
                <nav class="years" aria-label="Jaar">
                    @for($y = $currentYear; $y >= 2024; $y--)
                        <a href="{{ route('admin.finance', ['jaar' => $y]) }}" @if($y === $year) aria-current="true" @endif>{{ $y }}</a>
                    @endfor
                </nav>
            </div>
            <nav class="bars-vak" aria-label="Maand">
                <div class="bars">
                    @foreach($months as $m => $row)
                        @php
                            $omzet = $row['gross'] - $row['credits'];
                            $toekomst = $m > $lastMonth;
                            $label = ucfirst($maanden[$m - 1]) . ' ' . $year . ': ' . F::euro($omzet);
                        @endphp
                        @if($toekomst)<span class="bar">@else<a class="bar" href="{{ $naarMaand($year, $m) }}" aria-label="{{ $label }}" title="{{ $label }}" @if($m === $focusMonth) aria-current="true" @endif>@endif
                            <span class="amount">{{ $omzet !== 0 ? F::euro($omzet, 0) : '' }}</span>
                            <span class="fill" style="--h: {{ max(0, round($omzet / $maxGross * 100)) }}"></span>
                            <span class="name">{{ $kort[$m - 1] }}</span>
                        @if($toekomst)</span>@else</a>@endif
                    @endforeach
                </div>
            </nav>
        </div>
    </section>

    <main class="container financieel">
        @if(session('error'))
            <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif

        <div class="naast">
            <section class="cijfers">
                <div class="maandkop">
                    <h2>{{ ucfirst($focusNaam) }} {{ $year }}</h2>
                    <nav class="bladeren" aria-label="Vorige en volgende maand">
                        @foreach([['‹', 'Vorige maand', $previous], ['›', 'Volgende maand', $next]] as [$teken, $label, $doel])
                            @if($doel)
                                <a href="{{ $naarMaand(...$doel) }}" aria-label="{{ $label }}">{{ $teken }}</a>
                            @else
                                <span aria-hidden="true">{{ $teken }}</span>
                            @endif
                        @endforeach
                    </nav>
                </div>
                <dl class="kv">
                    <div><dt>Betaalde bestellingen</dt><dd>{{ F::euro($focus['gross']) }}</dd></div>
                    <div><dt>Creditnota's</dt><dd>{{ F::euro(-$focus['credits']) }}</dd></div>
                    <div><dt>Mollie-kosten</dt><dd>{{ F::euro(-$focus['mollie']) }}</dd></div>
                    <div><dt>Netto ontvangen</dt><dd>{{ F::euro($focus['net']) }}</dd></div>
                </dl>
                @if($focus['missing_fees'] > 0)
                    <p class="alert alert-off">Van {{ $focus['missing_fees'] }} {{ $focus['missing_fees'] === 1 ? 'betaling zijn' : 'betalingen zijn' }} de Mollie-kosten nog niet bekend.</p>
                @endif
                <div class="onder-elkaar">
                    <a href="{{ route('admin.reports', ['jaar' => $year, 'maand' => $focusMonth]) }}" class="btn btn-primary">Maandrapportage voor Exact</a>
                    <a href="{{ route('admin.invoices.monthly', ['month' => $focusMonth, 'year' => $year]) }}" class="btn" target="_blank">Facturen van {{ $focusNaam }}</a>
                    <a href="{{ route('admin.accounting') }}" class="btn">Boekhoudinstellingen</a>
                </div>
            </section>

            <section class="lijst">
                <h2>Bestellingen in {{ $focusNaam }}</h2>
                @if($sales->isEmpty())
                    <p>In {{ $focusNaam }} {{ $year }} zijn er geen betaalde bestellingen.</p>
                @else
                    <div class="table-wrap">
                        <table @class(['regels', 'ingekort' => $sales->count() > $inKort]) id="bestellingen">
                            <thead>
                                <tr><th scope="col">Betaald op</th><th scope="col">Klant</th><th scope="col">Levering</th><th scope="col" class="r">Bedrag</th><th scope="col">Documenten</th></tr>
                            </thead>
                            <tbody>
                                @foreach($sales as $order)
                                    @php $afhalen = $order->delivery_type === 'pickup'; @endphp
                                    <tr>
                                        <td>{{ $order->paid_at->day }} {{ $kort[$focusMonth - 1] }}</td>
                                        <td class="klant">{{ $order->customer_name }}<small>{{ $order->order_number }}@if(in_array($order->status, ['cancelled', 'refunded'], true)), {{ $order->status === 'cancelled' ? 'geannuleerd' : 'terugbetaald' }}@endif</small></td>
                                        <td class="{{ $afhalen ? 'afhalen' : 'verzenden' }}">@include('admin.partials.levering')</td>
                                        <td class="r bedrag">{{ F::euro((int) $order->price_total) }}</td>
                                        <td class="docs">
                                            @if($order->invoice)<a href="{{ route('admin.order.invoice.download', $order->order_number) }}" target="_blank">Factuur</a>@endif
                                            <a href="{{ route('admin.order.pakbon', $order->order_number) }}" target="_blank">Pakbon</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td colspan="3">Totaal van {{ $sales->count() }} {{ $sales->count() === 1 ? 'bestelling' : 'bestellingen' }}</td><td class="r">{{ F::euro((int) $sales->sum('price_total')) }}</td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    @if($sales->count() > $inKort)
                        <button type="button" class="btn meer" id="meer" data-alle="Toon alle {{ $sales->count() }}" aria-expanded="false" aria-controls="bestellingen">Toon alle {{ $sales->count() }}</button>
                    @endif
                @endif

                @if($credits->isNotEmpty())
                    <h2 style="margin-top: 34px;">Creditnota's in {{ $focusNaam }}</h2>
                    <div class="table-wrap">
                        <table class="regels">
                            <thead>
                                <tr><th scope="col">Datum</th><th scope="col">Klant</th><th scope="col">Bestelling</th><th scope="col" class="r">Bedrag</th><th scope="col">Documenten</th></tr>
                            </thead>
                            <tbody>
                                @foreach($credits as $credit)
                                    <tr>
                                        <td>{{ $credit->credit_date->day }} {{ $kort[$focusMonth - 1] }}</td>
                                        <td class="klant">{{ $credit->order->customer_name }}</td>
                                        <td>{{ $credit->order->order_number }}</td>
                                        <td class="r bedrag">{{ F::euro(-(int) $credit->amount_incl_btw) }}</td>
                                        <td class="docs"><a href="{{ route('admin.credit-note.download', $credit->credit_number) }}" target="_blank">Creditnota</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td colspan="3">Totaal</td><td class="r">{{ F::euro(-(int) $credits->sum('amount_incl_btw')) }}</td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="stats">
            <div class="stat-card">
                <div class="label">Omzet {{ $year }}@if($year === $currentYear) t/m {{ $maanden[$lastMonth - 1] }}@endif</div>
                <div class="value">{{ F::euro($yearToDate['gross'] - $yearToDate['credits'], 0) }}</div>
                <div class="sub">{{ $year - 1 }} t/m {{ $maanden[$lastMonth - 1] }}: {{ F::euro($previousYearToDate['gross'] - $previousYearToDate['credits'], 0) }}</div>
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

        <section class="alle">
            <h2>Alle maanden van {{ $year }}</h2>
            <div class="table-wrap">
                <table class="klikbaar">
                    <thead>
                        <tr><th scope="col">Maand</th><th scope="col" class="r">Bestellingen</th><th scope="col" class="r">Betaald</th><th scope="col" class="r">Creditnota's</th><th scope="col" class="r">Omzet</th><th scope="col" class="r">Mollie-kosten</th><th scope="col" class="r">Netto</th></tr>
                    </thead>
                    <tbody>
                        @foreach(array_reverse($months, true) as $m => $row)
                            @continue($m > $lastMonth)
                            <tr @class(['gekozen' => $m === $focusMonth])>
                                <td><a href="{{ $naarMaand($year, $m) }}" @if($m === $focusMonth) aria-current="true" @endif>{{ ucfirst($maanden[$m - 1]) }}</a></td>
                                <td class="r">{{ $row['orders'] ?: '' }}</td>
                                <td class="r">{!! $row['gross'] ? e(F::euro($row['gross'])) : '<span class="muted">—</span>' !!}</td>
                                <td class="r">{{ $row['credits'] ? F::euro(-$row['credits']) : '' }}</td>
                                <td class="r omzet-kolom">{{ F::euro($row['gross'] - $row['credits']) }}</td>
                                <td class="r">{{ $row['mollie'] ? F::euro(-$row['mollie']) : '' }}@if($row['missing_fees'] > 0) <span class="muted" title="Kosten van {{ $row['missing_fees'] }} betaling(en) nog onbekend">*</span>@endif</td>
                                <td class="r">{{ F::euro($row['net']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Totaal</td>
                            <td class="r">{{ $yearTotal['orders'] }}</td>
                            <td class="r">{{ F::euro($yearTotal['gross']) }}</td>
                            <td class="r">{{ F::euro(-$yearTotal['credits']) }}</td>
                            <td class="r">{{ F::euro($yearTotal['gross'] - $yearTotal['credits']) }}</td>
                            <td class="r">{{ F::euro(-$yearTotal['mollie']) }}</td>
                            <td class="r">{{ F::euro($yearTotal['net']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <form class="overzicht" method="GET" action="{{ route('admin.invoices.monthly') }}" target="_blank">
            <span>Maandoverzicht facturen</span>
            <select class="veld" name="month" aria-label="Maand">
                @foreach($maanden as $i => $maand)
                    <option value="{{ $i + 1 }}" {{ $focusMonth === $i + 1 ? 'selected' : '' }}>{{ ucfirst($maand) }}</option>
                @endforeach
            </select>
            <select class="veld" name="year" aria-label="Jaar">
                @for($y = $currentYear; $y >= 2024; $y--)
                    <option value="{{ $y }}" {{ $y === $year ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>
            <button type="submit" class="btn">Overzicht genereren</button>
        </form>

        <p class="footnote" style="margin-bottom: 8px;">Na {{ config('admin.owner_idle_minutes', 15) }} minuten zonder activiteit log je automatisch uit.</p>
        <p class="footnote">Bedragen incl. btw. Een bestelling telt in de maand waarin ze betaald is, een terugbetaling in de maand van de creditnota; net als in het maandoverzicht. Mollie-kosten zoals ingehouden op de balance.</p>
    </main>

    <script>
        // De gekozen maand in beeld, ook als de balken op een smal scherm niet allemaal passen
        (function () {
            var vak = document.querySelector('.bars-vak'), balk = vak.querySelector('[aria-current]');
            vak.scrollLeft = balk.offsetLeft - vak.offsetLeft - (vak.clientWidth - balk.offsetWidth) / 2;
        })();

        var meer = document.getElementById('meer');
        meer?.addEventListener('click', function () {
            var ingekort = document.getElementById('bestellingen').classList.toggle('ingekort');
            meer.setAttribute('aria-expanded', String(!ingekort));
            meer.textContent = ingekort ? meer.dataset.alle : 'Toon minder';
        });

        // Een klik op de hele regel doet hetzelfde als de link met de maand
        document.querySelector('.klikbaar tbody').addEventListener('click', function (e) {
            if (e.target.closest('a') || getSelection().toString()) return;
            e.target.closest('tr').querySelector('a').click();
        });
    </script>
</body>
</html>
