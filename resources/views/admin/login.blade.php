<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin Login | PrintMijnPDF</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    @include('admin.partials.stijl')
    <style>
        .inloggen { width: 100%; max-width: 400px; margin: 0 auto; padding: clamp(32px, 14vh, 140px) 16px 40px; }
        .inloggen .merk { margin: 0 0 22px; }
        .inloggen h1 { padding-top: 22px; border-top: 4px solid var(--blauw); }
        .inloggen > p { margin: 4px 0 20px; color: var(--grijs); }
        .inloggen label { display: block; margin-bottom: 4px; font-weight: 700; }
        .inloggen .veld { margin-bottom: 16px; }
        .inloggen .btn { width: 100%; min-height: 48px; }
        .inloggen .terug { margin-top: 24px; color: var(--grijs); font-size: 14px; }
    </style>
</head>
<body>
    <main class="inloggen">
        <a class="merk" href="/"><img src="/PMP_beeldmerk.png" alt="" width="34" height="40"><span>Print<span>Mijn</span>PDF</span></a>
        <h1>Admin Login</h1>
        <p>Log in om bestellingen te beheren</p>

        @if($errors->has('login'))
            <div class="alert alert-error" role="alert">{{ $errors->first('login') }}</div>
        @endif

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <label for="username">Gebruikersnaam</label>
            <input class="veld" type="text" id="username" name="username" value="{{ old('username') }}" placeholder="Voer je gebruikersnaam in" required autocomplete="username">

            <label for="password">Wachtwoord</label>
            <input class="veld" type="password" id="password" name="password" placeholder="Voer je wachtwoord in" required autocomplete="current-password">

            <button type="submit" class="btn btn-primary">Inloggen</button>
        </form>

        <p class="terug"><a href="/">← Terug naar PrintMijnPDF.nl</a></p>
    </main>
</body>
</html>
