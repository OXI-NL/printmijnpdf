{{-- Kop en menu van elke adminpagina: $titel en $actief (orders, quotes, finance of backup) --}}
    <header class="top">
        <div class="top-in">
            <div class="top-rij">
                <div class="merk"><img src="/PMP_beeldmerk_wit.png" alt="" height="34">PrintMijnPDF</div>
                <span class="user-info">Ingelogd als: {{ session('admin_username', 'Admin') }}</span>
                <nav class="top-nav" aria-label="Admin">
                    <a href="{{ route('admin.orders') }}" @class(['actief' => $actief === 'orders'])>Bestellingen</a>
                    <a href="{{ route('admin.quotes') }}" @class(['actief' => $actief === 'quotes'])>Aanvragen @if(($newQuoteCount ?? 0) > 0)<span class="quote-count">{{ $newQuoteCount }}</span>@endif</a>
                    @if(session('admin_role') === 'owner')
                        <a href="{{ route('admin.finance') }}" @class(['actief' => $actief === 'finance'])>Financieel</a>
                    @endif
                    <a href="{{ route('admin.backup') }}" @class(['actief' => $actief === 'backup'])>Back-up</a>
                    <a href="/">Site bekijken</a>
                    <form action="{{ route('admin.logout') }}" method="POST">
                        @csrf
                        <button type="submit">Uitloggen</button>
                    </form>
                </nav>
            </div>
            <h1>{{ $titel }}</h1>
        </div>
    </header>
