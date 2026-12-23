@php
    $rates = old('vat_rates', array_merge($settings['vat_rates'], [['rate' => '', 'code' => '', 'account' => '', 'vat_account' => '']]));
    $sections = [
        'Bedrijfsgegevens' => [
            'company_name' => 'Bedrijfsnaam', 'trade_name' => 'Handelsnaam', 'kvk_number' => 'KvK-nummer', 'btw_id' => 'Btw-id',
            'address' => 'Adres', 'postcode' => 'Postcode', 'city' => 'Plaats', 'currency' => 'Valuta',
        ],
        'Exact' => [
            'exact_product' => 'Exact-product en versie', 'exact_administration' => 'Administratienummer',
            'journal_code' => 'Dagboeknummer', 'journal_type' => 'Soort dagboek', 'debtor_code' => 'Verzameldebiteur',
            'account_revenue' => 'Rekening omzet', 'account_debtors' => 'Rekening debiteuren (dagboek)', 'account_mollie' => 'Rekening Mollie-ontvangsten', 'account_mollie_fees' => 'Rekening Mollie-kosten',
            'account_rounding' => 'Rekening afrondingsverschillen', 'cost_center' => 'Kostenplaats',
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Boekhoudinstellingen - PrintMijnPDF Admin</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    @include('admin.partials.stijl')
    <style>
        .velden { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); align-items: end; gap: 14px 18px; }
        .velden label, .los { display: block; font-weight: 600; }
        .velden .veld, .los .veld { margin-top: 4px; font-weight: 400; }
        /* Een leeg boekhoudveld: wit zoals elk veld, met een gele rand en het woord leeg */
        .veld.leeg { border-left: 6px solid #facc15; }
        .leeg-teken { color: #92400e; font-size: 13px; }
        .los { margin-bottom: 14px; max-width: 640px; }
        .vink { display: flex; align-items: center; gap: 10px; min-height: 40px; cursor: pointer; }
        .vink input { flex: none; width: 20px; height: 20px; accent-color: var(--blauw); }
        .tarieven { min-width: 620px; }
        input[type=file].veld { padding: 9px 12px; }
        @media (max-width: 900px) { .velden { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 700px) { .velden { grid-template-columns: minmax(0, 1fr); } }
    </style>
</head>
<body>
    @include('admin.partials.kop', ['titel' => 'Boekhoudinstellingen', 'actief' => 'finance'])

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

        <form method="POST" action="{{ route('admin.accounting.update') }}" enctype="multipart/form-data">
            @csrf
            @foreach($sections as $title => $fields)
                <div class="card">
                    <div class="card-header"><h2>{{ $title }}</h2>@if($title === 'Exact')<span class="muted">Geel is nog leeg. Laat leeg wat je niet zeker weet.</span>@endif</div>
                    <div class="card-body">
                        <div class="velden">
                            @foreach($fields as $key => $label)
                                <label>{{ $label }}@if($settings[$key] === '') <span class="leeg-teken">nog leeg</span>@endif<input type="text" name="{{ $key }}" value="{{ old($key, $settings[$key]) }}" @class(['veld', 'leeg' => $settings[$key] === ''])></label>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="card">
                <div class="card-header"><h2>Btw</h2><a class="muted" href="{{ route('admin.reports') }}">Naar de maandrapportage</a></div>
                <div class="card-body">
                    <p class="muted">Welke btw-code hoort in Exact bij welk tarief. Dit verandert nooit iets aan het tarief of de btw van een bestelling.</p>
                </div>
                <div class="table-wrap"><table class="tarieven">
                    <thead><tr><th>Tarief (%)</th><th>Btw-code in Exact</th><th>Btw-rekening</th><th>Eigen omzetrekening (mag leeg)</th></tr></thead>
                    <tbody>
                        @foreach(array_values($rates) as $i => $rate)
                            <tr>
                                @foreach(['rate' => 'Tarief', 'code' => 'Btw-code', 'vat_account' => 'Btw-rekening', 'account' => 'Omzetrekening'] as $key => $label)
                                    <td><input class="veld" type="text" name="vat_rates[{{ $i }}][{{ $key }}]" value="{{ $rate[$key] ?? '' }}" aria-label="{{ $label }} {{ $i + 1 }}"></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>

            <div class="card">
                <div class="card-header"><h2>XML voor Exact</h2></div>
                <div class="card-body">
                    <label class="los">XML-importformaat
                        <select class="veld" name="xml_format">
                            <option value="">Nog niet bekend</option>
                            @foreach($formats as $key => $format)
                                <option value="{{ $key }}" @selected(old('xml_format', $settings['xml_format']) === $key)>{{ $format->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="los">Hoe komt het totaal op de Mollie-rekening?
                        <select class="veld" name="mollie_settlement">
                            <option value="">Nog niet bekend</option>
                            @foreach($settlements as $key => $label)
                                <option value="{{ $key }}" @selected(old('mollie_settlement', $settings['mollie_settlement']) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="los">XML-schema (XSD) uit Exact
                        <input class="veld" type="file" name="xsd" accept=".xsd,.xml">
                    </label>
                    <p class="muted">{{ $settings['xsd_name'] !== '' ? 'Nu in gebruik: '.$settings['xsd_name'].'.' : 'Nog geen schema geüpload. Zonder schema komt er geen XML.' }}</p>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <label class="los">Geldt vanaf
                        <input class="veld" type="date" name="effective_from" value="{{ old('effective_from', $effectiveFrom) }}" required>
                    </label>
                    <p class="muted">Telt voor rapportages met een boekingsdatum op of na deze dag. Kies de eerste dag van de oudste maand die je hiermee wilt boeken. Definitieve rapportages houden de instellingen van toen.</p>
                    <button class="btn btn-primary">Opslaan</button>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="card-header"><h2>Proefimport in Exact</h2><span class="badge {{ $trial ? 'badge-succeeded' : 'badge-expired' }}">{{ $trial ? 'Bevestigd op '.$trial->created_at->format('d-m-Y') : 'Nog niet bevestigd' }}</span></div>
            <div class="card-body">
                <p>Importeer het proefbestand van de maandrapportage eerst in een testadministratie. Vink daarna aan wat je in Exact hebt gezien. Zonder deze bevestiging blijft de XML geblokkeerd.</p>
                <form method="POST" action="{{ route('admin.accounting.trial') }}">
                    @csrf
                    <label class="vink"><input type="checkbox" name="omzet" value="1"> De omzet staat op de juiste rekening</label>
                    <label class="vink"><input type="checkbox" name="btw" value="1"> De btw staat goed en komt in de juiste btw-aangifte</label>
                    <label class="vink"><input type="checkbox" name="mollie" value="1"> Het totaal staat op de Mollie-rekening, of ik weet hoe ik het overboek</label>
                    <label class="vink"><input type="checkbox" name="posten" value="1"> Er staan geen onverwachte openstaande posten</label>
                    <label class="vink"><input type="checkbox" name="vat_amount_kept" value="1"> Exact nam het btw-bedrag tot op de cent over (nodig als er een afrondingsverschil is)</label>
                    <label class="los" style="margin-top: 10px;">Opmerking<input class="veld" type="text" name="note" maxlength="500" value="{{ old('note') }}"></label>
                    <button class="btn" @disabled(! $trialPossible)>Proefimport bevestigen</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2>Eerdere versies</h2></div>
            @if($history->isEmpty())
                <div class="card-body"><p class="muted">Nog niets opgeslagen. Nu gelden de standaardwaarden hierboven.</p></div>
            @else
                <div class="table-wrap"><table>
                    <thead><tr><th>Geldt vanaf</th><th>Opgeslagen</th><th>Door</th><th>Dagboek, omzet, Mollie</th><th>Formaat</th></tr></thead>
                    <tbody>
                        @foreach($history as $row)
                            <tr><td>{{ $row->effective_from->format('d-m-Y') }}</td><td>{{ $row->created_at->format('d-m-Y H:i') }}</td><td>{{ $row->created_by }}</td>
                                <td>{{ implode(', ', array_filter([$row->data['journal_code'], $row->data['account_revenue'], $row->data['account_mollie']])) }}</td>
                                <td>{{ isset($formats[$row->data['xml_format']]) ? $formats[$row->data['xml_format']]->label() : 'Nog niet bekend' }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
    </main>
</body>
</html>
