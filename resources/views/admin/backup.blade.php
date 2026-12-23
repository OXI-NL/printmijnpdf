<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin - Back-up | PrintMijnPDF</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    @include('admin.partials.stijl')
    <style>
        .naast { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 0 50px; }
        .stand { flex: 1 1 340px; min-width: 0; }
        .laatste { flex: 3 1 560px; min-width: 0; }
        .laatste td, .laatste th { padding-left: 8px; padding-right: 8px; }
        .laatste table { min-width: 620px; }
        .uitleg { max-width: 90ch; }
    </style>
</head>
<body>
    @include('admin.partials.kop', ['titel' => 'Back-up naar Dropbox', 'actief' => 'backup'])

    <main class="container">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-error">{{ session('error') }}</div>
        @endif

        @if($missing !== [])
            <div class="alert alert-off">
                <strong>De back-up staat uit.</strong>
                Er wordt 's nachts niets naar Dropbox gestuurd. Nog leeg in de Environment: {{ implode(', ', $missing) }}.
            </div>
        @elseif($notice)
            <div class="alert alert-error"><strong>{{ $notice['text'] }}</strong></div>
        @endif

        <div class="naast">
        <div class="stand">
        <div class="card">
            <div class="card-header"><h2>Stand</h2></div>
            <div class="card-body">
                <dl class="facts">
                    <dt>Laatste gelukte back-up</dt>
                    <dd>
                        @if($lastSucceeded)
                            {{ $lastSucceeded->finished_at->format('d-m-Y H:i') }}
                            ({{ $lastSucceeded->sizeLabel() }}, {{ $lastSucceeded->file_count }} bestanden)
                        @else
                            Nog geen
                        @endif
                    </dd>
                    @if($lastSucceeded)
                        <dt>Staat in Dropbox als</dt>
                        <dd>{{ $lastSucceeded->remote_path }}</dd>
                    @endif
                    <dt>Elke nacht om</dt>
                    <dd>{{ $time }}{{ $missing !== [] ? ' (staat uit)' : '' }}</dd>
                    <dt>Map in Dropbox</dt>
                    <dd>{{ $folder }}</dd>
                    <dt>Blijven staan</dt>
                    <dd>De laatste {{ $keep }} back-ups</dd>
                    <dt>Database</dt>
                    <dd>{{ $driver ?: 'onbekend' }}</dd>
                </dl>

                @if($active)
                    <p class="muted">
                        Er is een back-up {{ $active->status === \App\Models\BackupRun::RUNNING ? 'bezig' : 'aangevraagd' }}
                        (sinds {{ ($active->started_at ?? $active->created_at)->format('H:i') }}). Ververs deze pagina om de uitkomst te zien.
                    </p>
                @endif

                <div class="actions">
                    <form method="POST" action="{{ route('admin.backup.test') }}">
                        @csrf
                        <button type="submit" class="btn">Test back-up</button>
                    </form>
                    <form method="POST" action="{{ route('admin.backup.request') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary" @disabled($missing !== [] || $active)>Nu een back-up maken</button>
                    </form>
                </div>
                <p class="muted" style="margin-top: 0.75rem;">
                    <em>Test back-up</em> controleert de instellingen, de server en de verbinding met Dropbox en verstuurt niets.
                    <em>Nu een back-up maken</em> start binnen een minuut; je kunt doorwerken.
                </p>
            </div>
        </div>

        @if(is_array($checks))
            <div class="card">
                <div class="card-header"><h2>Uitkomst van de test</h2></div>
                <div class="card-body">
                    <ul class="checks">
                        @foreach($checks as $check)
                            <li>
                                <span><span class="badge {{ $check['ok'] ? 'badge-succeeded' : 'badge-failed' }}">{{ $check['ok'] ? 'In orde' : 'Niet in orde' }}</span></span>
                                <span>
                                    <strong>{{ $check['label'] }}</strong><br>
                                    {{ $check['detail'] }}
                                    @if($check['hint'])
                                        <br><span class="hint">{{ $check['hint'] }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        </div>
        <div class="card laatste">
            <div class="card-header"><h2>Laatste back-ups</h2></div>
            @if($runs->isEmpty())
                <div class="card-body"><p class="muted">Er is nog geen back-up gemaakt.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Wanneer</th><th>Uitkomst</th><th>Omvang</th><th>Door</th><th>Opmerking</th></tr>
                        </thead>
                        <tbody>
                            @foreach($runs as $run)
                                <tr>
                                    <td style="white-space: nowrap;">{{ ($run->started_at ?? $run->created_at)->format('d-m-Y H:i') }}</td>
                                    <td><span class="badge badge-{{ $run->status }}">{{ $run->status_label }}</span></td>
                                    <td style="white-space: nowrap;">{{ $run->size_bytes ? $run->sizeLabel() : '' }}</td>
                                    <td>{{ $run->requested_by ?: 'Planner' }}</td>
                                    <td class="msg">
                                        {{ $run->message }}
                                        @if($run->pruned > 0)
                                            {{ $run->pruned }} oude opgeruimd.
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        </div>

        <div class="card uitleg">
            <div class="card-header"><h2>Wat erin zit en hoe je iets terughaalt</h2></div>
            <div class="card-body">
                <p>In één ZIP met wachtwoord (AES-256): de database, de facturen, creditnota's en verzendlabels, het bestand <code>.env</code> en de PDF's van orders die nog gemaakt moeten worden. Is een order verzonden, afgeleverd of geannuleerd, dan gaat de PDF van de klant niet meer mee.</p>
                <p>Openen op een Mac lukt niet met dubbelklikken: gebruik Keka of The Unarchiver. <strong>Pak de ZIP nooit uit in de Dropbox-map zelf.</strong> Uitgepakt staan de klantgegevens en de sleutels van de site onversleuteld in Dropbox. Kopieer hem eerst naar je eigen computer.</p>
                <p class="muted">De volledige uitleg, ook voor het opbouwen op een nieuwe server, staat in <code>docs/back-up.md</code> in de repository.</p>
            </div>
        </div>
    </main>
</body>
</html>
