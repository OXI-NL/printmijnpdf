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
            flex-wrap: wrap;
            gap: 1rem;
        }
        .header h1 { font-size: 1.5rem; font-weight: 700; }
        .header-right { display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap; }
        .header a { color: white; text-decoration: none; opacity: 0.9; }
        .header a:hover { opacity: 1; }
        .header .user-info { font-size: 14px; opacity: 0.9; }
        .container { max-width: 1000px; margin: 0 auto; padding: 2rem; }
        .card { background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 1.5rem; overflow: hidden; }
        .card-header { padding: 1rem 1.5rem; border-bottom: 1px solid #e9ecef; }
        .card-header h2 { font-size: 1.1rem; font-weight: 600; }
        .card-body { padding: 1.25rem 1.5rem; }
        .card-body p { margin-bottom: 0.75rem; }
        .card-body p:last-child { margin-bottom: 0; }
        .facts { display: grid; grid-template-columns: max-content 1fr; gap: 0.35rem 1.5rem; margin-bottom: 1rem; }
        .facts dt { color: #6c757d; font-size: 14px; }
        .facts dd { font-weight: 500; overflow-wrap: anywhere; }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 1rem; }
        .btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 10px 16px; border-radius: 8px; border: none; cursor: pointer;
            font-family: inherit; font-size: 14px; font-weight: 600; text-decoration: none;
        }
        .btn-primary { background: #e63946; color: white; }
        .btn-primary:hover { background: #d62839; }
        .btn-secondary { background: #f8f9fa; color: #1a1a2e; border: 1px solid #dee2e6; }
        .btn-secondary:hover { background: #e9ecef; }
        .btn[disabled] { opacity: 0.5; cursor: not-allowed; }
        .alert { padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-off { background: #fff3cd; color: #664d03; border: 1px solid #ffe69c; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 0.6rem 1.5rem; border-bottom: 1px solid #f1f3f5; vertical-align: top; }
        th { color: #6c757d; font-weight: 600; font-size: 13px; white-space: nowrap; }
        td.msg { color: #6c757d; overflow-wrap: anywhere; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .badge-succeeded { background: #d4edda; color: #155724; }
        .badge-failed { background: #f8d7da; color: #721c24; }
        .badge-running, .badge-requested { background: #e7f1ff; color: #084298; }
        .checks { list-style: none; }
        .checks li { padding: 0.6rem 0; border-bottom: 1px solid #f1f3f5; display: grid; grid-template-columns: 5.5rem 1fr; gap: 0.75rem; }
        .checks li:last-child { border-bottom: none; }
        .checks .hint { color: #6c757d; font-size: 14px; }
        .muted { color: #6c757d; font-size: 14px; }
        code { background: #f1f3f5; padding: 1px 6px; border-radius: 4px; font-size: 13px; }
        @media (max-width: 700px) {
            .container { padding: 1rem; }
            .facts { grid-template-columns: 1fr; gap: 0; }
            .facts dd { margin-bottom: 0.5rem; }
            th, td { padding: 0.6rem 0.75rem; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Back-up naar Dropbox</h1>
        <div class="header-right">
            <span class="user-info">Ingelogd als: {{ session('admin_username', 'Admin') }}</span>
            <a href="{{ route('admin.orders') }}">← Bestellingen</a>
        </div>
    </div>

    <div class="container">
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
                        <button type="submit" class="btn btn-secondary">Test back-up</button>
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

        <div class="card">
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

        <div class="card">
            <div class="card-header"><h2>Wat erin zit en hoe je iets terughaalt</h2></div>
            <div class="card-body">
                <p>In één ZIP met wachtwoord (AES-256): de database, de facturen, creditnota's en verzendlabels, het bestand <code>.env</code> en de PDF's van orders die nog gemaakt moeten worden. Is een order verzonden, afgeleverd of geannuleerd, dan gaat de PDF van de klant niet meer mee.</p>
                <p>Openen op een Mac lukt niet met dubbelklikken: gebruik Keka of The Unarchiver. <strong>Pak de ZIP nooit uit in de Dropbox-map zelf.</strong> Uitgepakt staan de klantgegevens en de sleutels van de site onversleuteld in Dropbox. Kopieer hem eerst naar je eigen computer.</p>
                <p class="muted">De volledige uitleg, ook voor het opbouwen op een nieuwe server, staat in <code>docs/back-up.md</code> in de repository.</p>
            </div>
        </div>
    </div>
</body>
</html>
