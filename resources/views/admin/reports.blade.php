@php
    use App\Services\Accounting\Money as M;
    use App\Services\Accounting\Period;
    $t = $data['totals'];
    $mollie = $data['mollie'];
    $oordeel = ['ok' => 'Goedgekeurd', 'warn' => 'Aandacht vereist', 'block' => 'Geblokkeerd'];
    $isFinal = (bool) $report?->isFinal();
    $status = $report === null ? 'Nog niet gemaakt' : ($stale ? 'Concept, gewijzigd sinds de controle' : $report->status_label);
    $canFinalize = $report && ! $isFinal && ! $stale && $report->status === \App\Models\FinancialReport::CHECKED;
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Maandrapportage - PrintMijnPDF Admin</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    @include('admin.partials.stijl')
    <style>
        .rij { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .rij .veld { width: auto; }
        .r, th.r { text-align: right; white-space: nowrap; }
        .naast { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 50px; align-items: start; }
        .naast .card-header { min-height: 30px; }
        .som td { font-weight: 800; }
        .toestand { margin-left: 8px; font-size: 16px; }
        .oordeel { font-weight: 700; }
        .oordeel.ok { color: var(--goed); }
        .oordeel.warn { color: #92400e; }
        .oordeel.block { color: var(--rood-diep); }
        .checks li { grid-template-columns: 12px minmax(0, 1fr); overflow-wrap: anywhere; }
        .stip { width: 12px; height: 12px; margin-top: 5px; border-radius: 3px; }
        .stip.ok { background: var(--goed); }
        .stip.warn { background: #d97706; }
        .stip.block { background: var(--rood-diep); }
        .checks ul { margin: 4px 0 0 18px; font-size: 13px; color: var(--grijs); }
        .checks ul li { display: list-item; padding: 0; border: 0; }
        .goed summary { cursor: pointer; font-weight: 600; padding: 12px 0; }
        .onder-tabel { padding-top: 14px; }
        @media (max-width: 1100px) { .naast { grid-template-columns: minmax(0, 1fr); } }
        @media (max-width: 700px) { th, td { padding-left: 6px; padding-right: 6px; } }
    </style>
</head>
<body>
    @include('admin.partials.kop', ['titel' => 'Maandrapportage', 'actief' => 'finance'])

    <main class="container">
        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif
        @if($needsCorrection)
            <div class="alert alert-off"><strong>Correctie noodzakelijk.</strong> Er is iets veranderd sinds deze maand definitief werd. Maak hieronder een correctierapportage; de definitieve versie blijft staan.</div>
        @endif

        <div class="card">
            <div class="card-header">
                <h2>{{ ucfirst($period->label()) }} <span class="badge toestand {{ $isFinal ? 'badge-paid' : 'badge-quoted' }}">{{ $status }}</span></h2>
                <form method="GET" action="{{ route('admin.reports') }}" class="rij">
                    <select class="veld" name="maand" aria-label="Maand">
                        @foreach(Period::monthNames() as $number => $name)
                            <option value="{{ $number }}" @selected($number === $period->month)>{{ ucfirst($name) }}</option>
                        @endforeach
                    </select>
                    <select class="veld" name="jaar" aria-label="Jaar">
                        @for($y = $currentYear; $y >= 2024; $y--)
                            <option value="{{ $y }}" @selected($y === $period->year)>{{ $y }}</option>
                        @endfor
                    </select>
                    <button class="btn">Tonen</button>
                    <a class="btn" href="{{ route('admin.accounting') }}">Boekhoudinstellingen</a>
                </form>
            </div>
            <div class="card-body">
                <dl class="facts">
                    <dt>Boekingsreferentie</dt><dd>{{ $data['booking_reference'] }}</dd>
                    <dt>Boekingsdatum</dt><dd>{{ \Carbon\Carbon::parse($data['booking_date'])->format('d-m-Y') }}</dd>
                    <dt>Omschrijving</dt><dd>{{ $data['description'] }}</dd>
                    <dt>Controle van de cijfers</dt><dd><span class="oordeel {{ $result }}">{{ $oordeel[$result] }}</span></dd>
                    @if($xmlResult)
                        <dt>Controle voor Exact XML</dt><dd><span class="oordeel {{ $xmlResult }}">{{ $oordeel[$xmlResult] }}</span></dd>
                    @endif
                    @if($isFinal)
                        <dt>Definitief sinds</dt><dd>{{ $report->finalized_at->format('d-m-Y H:i') }} door {{ $report->finalized_by }}</dd>
                    @endif
                </dl>
                @if($versions->count() > 1)
                    <p>Versies:
                        @foreach($versions as $version)
                            <a href="{{ route('admin.reports', ['jaar' => $period->year, 'maand' => $period->month, 'versie' => $version->version]) }}" @if($version->is($report)) aria-current="page" style="font-weight: 800;" @endif>{{ $version->booking_reference }} ({{ $version->status_label }})</a>@if(! $loop->last), @endif
                        @endforeach
                    </p>
                @endif

                <div class="actions">
                    <a class="btn" href="{{ $report ? route('admin.reports.pdf', $report) : route('admin.reports.preview', $period->key()) }}">PDF downloaden</a>
                    <form method="POST" action="{{ $report ? route('admin.reports.xml', $report) : '#' }}">
                        @csrf
                        <button class="btn" @disabled(! $xmlReady)>Exact XML downloaden</button>
                    </form>
                    <form method="POST" action="{{ $report ? route('admin.reports.zip', $report) : '#' }}">
                        @csrf
                        <button class="btn" @disabled(! $report)>Complete administratie downloaden</button>
                    </form>
                </div>
                <div class="actions">
                    @if(! $isFinal || $needsCorrection)
                        <form method="POST" action="{{ route('admin.reports.check', $period->key()) }}" class="rij">
                            @csrf
                            @if($needsCorrection || $data['kind'] === 'correctie')
                                <select class="veld" name="boekingsdatum" aria-label="Boekingsdatum van de correctie">
                                    <option value="oorspronkelijk">Boeken in {{ $period->label() }}</option>
                                    <option value="huidig" @selected($data['booking_date'] !== $period->end()->toDateString())>Boeken in de huidige maand</option>
                                </select>
                            @endif
                            <button class="btn {{ $canFinalize ? '' : 'btn-primary' }}">{{ $isFinal ? 'Correctierapportage maken' : 'Rapportage controleren' }}</button>
                        </form>
                    @endif
                    @if($report && ! $isFinal)
                        <form method="POST" action="{{ route('admin.reports.finalize', $report) }}" onsubmit="return confirm('Definitief maken? De cijfers en de PDF liggen daarna vast. Een wijziging kan dan alleen nog met een correctierapportage.')">
                            @csrf
                            <button class="btn btn-definitief" @disabled(! $canFinalize)>Rapportage definitief maken</button>
                        </form>
                    @endif
                    @if($isFinal && $report->processed_at === null)
                        <form method="POST" action="{{ route('admin.reports.processed', $report) }}" onsubmit="return confirm('{{ $report->exported_at ? 'Staat deze boeking in Exact?' : 'Let op: je hebt de XML nog niet gedownload, dus die staat ook nog niet in Exact. Klik op Annuleren en download eerst de XML. Klik alleen op OK als je deze maand op een andere manier in Exact hebt geboekt.' }}')">
                            @csrf
                            <button class="btn btn-primary">Markeren als verwerkt in Exact</button>
                        </form>
                    @endif
                    @if($isFinal && $report->processed_at !== null && $report->xml_path === null)
                        <form method="POST" action="{{ route('admin.reports.processed.undo', $report) }}" onsubmit="return confirm('Staat {{ $report->booking_reference }} echt nog NIET in Exact? Controleer dat eerst in het dagboek. Staat hij er al, klik dan op Annuleren; anders komt hij er dubbel in.')">
                            @csrf
                            @method('DELETE')
                            <button class="btn">Staat toch nog niet in Exact</button>
                        </form>
                    @endif
                    @if($trialReady)
                        <form method="POST" action="{{ route('admin.reports.trial', $period->key()) }}">
                            @csrf
                            <button class="btn">Proefbestand voor Exact</button>
                        </form>
                    @endif
                </div>
                @if(! $xmlReady)
                    <p class="muted" style="margin-top: 12px;">De XML komt vrij als de rapportage definitief is en de controles voor Exact groen of oranje zijn. De PDF werkt altijd.</p>
                @endif
            </div>
        </div>

        <div class="stats">
            <div class="stat-card"><div class="label">Netto-omzet incl. btw</div><div class="value">{{ M::euro($t['net']['incl']) }}</div></div>
            <div class="stat-card"><div class="label">Netto-omzet excl. btw</div><div class="value">{{ M::euro($t['net']['excl']) }}</div></div>
            <div class="stat-card"><div class="label">Af te dragen btw</div><div class="value">{{ M::euro($t['net']['vat']) }}</div></div>
            <div class="stat-card"><div class="label">Betaalde bestellingen</div><div class="value">{{ $t['orders'] }}</div></div>
        </div>

        <div class="naast">
            <div class="card">
                <div class="card-header"><h2>Omzet</h2></div>
                <div class="table-wrap"><table><tbody>
                    <tr><td>Gefactureerde bestellingen</td><td class="r">{{ $t['invoiced'] }}</td></tr>
                    <tr><td>Creditnota's</td><td class="r">{{ $t['credit_notes'] }}</td></tr>
                    <tr><td>Verkopen excl. btw</td><td class="r">{{ M::euro($t['sales']['excl']) }}</td></tr>
                    <tr><td>Creditnota's excl. btw</td><td class="r">{{ M::euro(-$t['credits']['excl']) }}</td></tr>
                    <tr class="som"><td>Netto-omzet excl. btw</td><td class="r">{{ M::euro($t['net']['excl']) }}</td></tr>
                    @foreach($data['rates'] as $rate)
                        <tr><td>Btw {{ M::rateLabel($rate['rate']) }} over {{ M::euro($rate['net']['excl']) }}</td><td class="r">{{ M::euro($rate['net']['vat']) }}</td></tr>
                    @endforeach
                    <tr class="som"><td>Totaal incl. btw</td><td class="r">{{ M::euro($t['net']['incl']) }}</td></tr>
                    @if($data['kind'] !== 'correctie')
                        <tr><td>Mollie-kosten</td><td class="r">{{ M::euro($t['fees'] === null ? null : -$t['fees']) }}</td></tr>
                        <tr class="som"><td>Berekende netto opbrengst</td><td class="r">{{ M::euro($t['proceeds']) }}</td></tr>
                    @endif
                </tbody></table></div>
            </div>

            <div class="card">
                <div class="card-header"><h2>Boeking in Exact</h2><span class="muted">Dagboek {{ $settings['journal_code'] ?: '?' }} – {{ $settings['journal_type'] }}</span></div>
                <div class="table-wrap"><table>
                    <thead><tr><th>Rekening</th><th>Omschrijving</th><th class="r">Debet</th><th class="r">Credit</th></tr></thead>
                    <tbody>
                        @forelse($data['booking']['lines'] as $line)
                            <tr><td>{{ $line['account'] ?: '?' }}</td><td>{{ $line['description'] }}</td><td class="r">{{ $line['debit'] ? M::euro($line['debit']) : '' }}</td><td class="r">{{ $line['credit'] ? M::euro($line['credit']) : '' }}</td></tr>
                        @empty
                            <tr><td colspan="4">Niets te boeken in deze periode.</td></tr>
                        @endforelse
                        <tr class="som"><td colspan="2">Totaal</td><td class="r">{{ M::euro($data['booking']['debit']) }}</td><td class="r">{{ M::euro($data['booking']['credit']) }}</td></tr>
                    </tbody>
                </table></div>
                <div class="card-body onder-tabel"><p class="muted">@if($settings['account_debtors'] !== '')Het totaal komt op {{ $settings['account_debtors'] }}. De overboeking naar {{ $settings['account_mollie'] }} is een aparte boeking. @endif De Mollie-kosten staan hier niet in. Boek die met de factuur van Mollie op {{ $settings['account_mollie_fees'] ?: 'de kostenrekening' }}.</p></div>
            </div>
        </div>

        @foreach(['Controles op de cijfers' => $checks, 'Controles voor de Exact XML' => $exact] as $title => $list)
            @continue($list === [])
            @php
                $open = array_filter($list, fn ($check) => $check['level'] !== 'ok');
                usort($open, fn ($a, $b) => strcmp($a['level'], $b['level'])); // block vóór warn
                $good = array_filter($list, fn ($check) => $check['level'] === 'ok');
            @endphp
            <div class="card">
                <div class="card-header"><h2>{{ $title }}</h2></div>
                <div class="card-body">
                    <ul class="checks">
                        @foreach($open as $check)
                            <li>
                                <span class="stip {{ $check['level'] }}" title="{{ $oordeel[$check['level']] }}"></span>
                                <span><strong>{{ $check['label'] }}</strong> <span class="muted">{{ $oordeel[$check['level']] }}</span><br>{{ $check['message'] }}
                                    @if($check['items'] !== [])
                                        <ul>
                                            @foreach(array_slice($check['items'], 0, 50) as $item)<li>{{ $item }}</li>@endforeach
                                            @if(count($check['items']) > 50)<li>en nog {{ count($check['items']) - 50 }}</li>@endif
                                        </ul>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if($good !== [])
                        <details class="goed">
                            <summary>{{ count($good) }} goedgekeurd</summary>
                            <ul class="checks">
                                @foreach($good as $check)
                                    <li><span class="stip ok" title="Goedgekeurd"></span><span><strong>{{ $check['label'] }}</strong><br><span class="muted">{{ $check['message'] }}</span></span></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            </div>
        @endforeach

        @if($data['kind'] !== 'correctie')
        <div class="card">
            <div class="card-header"><h2>Aansluiting Mollie</h2><span class="muted">{{ $mollie['synced_at'] ? 'Opgehaald op '.$mollie['synced_at'] : 'Nog niet opgehaald' }}</span></div>
            <div class="table-wrap"><table><tbody>
                @foreach([
                    'Beginsaldo' => $mollie['opening'], 'Ontvangsten' => $mollie['payments'], 'Terugbetalingen' => $mollie['refunds'],
                    'Ingehouden kosten' => $mollie['fees'], 'Chargebacks' => $mollie['chargebacks'], 'Overige mutaties' => $mollie['other'],
                    'Uitbetaald aan de bank' => $mollie['payouts'], 'Berekend eindsaldo' => $mollie['expected_closing'],
                    'Eindsaldo volgens Mollie' => $mollie['closing'], 'Verschil' => $mollie['difference'],
                ] as $label => $amount)
                    <tr class="{{ in_array($label, ['Berekend eindsaldo', 'Eindsaldo volgens Mollie', 'Verschil'], true) ? 'som' : '' }}"><td>{{ $label }}</td><td class="r">{{ M::euro($amount) }}</td></tr>
                @endforeach
                @foreach($mollie['payout_lines'] as $payout)
                    <tr><td class="muted">Uitbetaling {{ \Carbon\Carbon::parse($payout['date'])->format('d-m-Y') }} ({{ $payout['reference'] }})</td><td class="r muted">{{ M::euro($payout['amount']) }}</td></tr>
                @endforeach
                @foreach($mollie['invoices'] ?? [] as $invoice)
                    <tr><td>Factuur van Mollie {{ $invoice['reference'] }}: {{ M::euro($invoice['net']) }} + {{ M::euro($invoice['vat']) }} btw</td><td class="r">{{ M::euro($invoice['gross']) }}</td></tr>
                @endforeach
            </tbody></table></div>
            <div class="card-body onder-tabel">
                @foreach($mollie['errors'] as $part => $message)
                    <p class="muted">{{ ['transactions' => 'Mutaties', 'balance' => 'Saldo', 'invoices' => 'Facturen'][$part] ?? $part }}: {{ $message }}</p>
                @endforeach
                <p class="muted">Voor de Mollie-kosten en de btw daarover is de factuur van Mollie leidend.</p>
            </div>
        </div>
        @endif

        <div class="card">
            <div class="card-header"><h2>Los in Exact geboekte facturen</h2></div>
            <div class="card-body">
                <p class="muted">Staat een factuur al apart in Exact? Registreer hem hier, dan telt die omzet niet nog eens mee.</p>
                <form method="POST" action="{{ route('admin.reports.separate.store') }}" class="rij">
                    @csrf
                    <input class="veld" type="text" name="order_number" value="{{ old('order_number') }}" placeholder="Bestelnummer" aria-label="Bestelnummer" required maxlength="50">
                    <input class="veld" type="text" name="exact_reference" value="{{ old('exact_reference') }}" placeholder="Boekstuk in Exact" aria-label="Boekstuk in Exact" required maxlength="100">
                    <button class="btn">Registreren</button>
                </form>
            </div>
            @if($separate->isNotEmpty())
                <div class="table-wrap"><table>
                    <thead><tr><th>Bestelling</th><th>In Exact</th><th>Geregistreerd</th><th></th></tr></thead>
                    <tbody>
                        @foreach($separate as $booking)
                            <tr>
                                <td>{{ $booking->order_number }}</td><td>{{ $booking->exact_reference }}</td><td>{{ $booking->created_at->format('d-m-Y') }} door {{ $booking->registered_by }}</td>
                                <td class="r"><form method="POST" action="{{ route('admin.reports.separate.destroy', $booking) }}" onsubmit="return confirm('Deze bestelling telt daarna weer mee in de verzamelboeking. Doorgaan?')">@csrf @method('DELETE')<button class="btn btn-small">Verwijderen</button></form></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="card">
            <div class="card-header"><h2>Archief</h2></div>
            @if($archive->isEmpty())
                <div class="card-body"><p class="muted">Er is nog geen rapportage gemaakt.</p></div>
            @else
                <div class="table-wrap"><table>
                    <thead><tr><th>Periode</th><th class="r">Excl. btw</th><th class="r">Btw</th><th class="r">Incl. btw</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($archive as [$row, $net])
                            <tr>
                                <td><a href="{{ route('admin.reports', ['jaar' => $row->year, 'maand' => $row->month, 'versie' => $row->version]) }}">{{ ucfirst($row->period()->label()) }}{{ $row->isCorrection() ? ', correctie '.($row->version - 1) : '' }}</a></td>
                                <td class="r">{{ M::euro($net['excl']) }}</td><td class="r">{{ M::euro($net['vat']) }}</td><td class="r">{{ M::euro($net['incl']) }}</td>
                                <td>{{ $row->status_label }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        @if($events->isNotEmpty())
            <div class="card">
                <div class="card-header"><h2>Logboek van {{ $report->booking_reference }}</h2></div>
                <div class="table-wrap"><table><tbody>
                    @foreach($events as $event)
                        <tr><td style="white-space: nowrap;">{{ $event->created_at->format('d-m-Y H:i') }}</td><td>{{ ucfirst($event->event) }}</td><td>{{ $event->user ?: 'Planner' }}</td><td class="msg">{{ $event->details }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </div>
        @endif
    </main>
</body>
</html>
