{{-- Kop en menu van elke adminpagina: $actief (orders, quotes, finance of backup) en eventueel $titel, dan staat de paginatitel eronder --}}
@php
    // Teller in het menu; telt wat je na klikken bovenaan ziet staan. Vóór de migratie bestaat de tabel nog niet
    try {
        $nieuweAanvragen = \App\Models\QuoteRequest::notArchived()->where('status', \App\Models\QuoteRequest::STATUS_NEW)->count();
    } catch (\Illuminate\Database\QueryException) {
        $nieuweAanvragen = 0;
    }
@endphp
    <header class="top">
        <div class="top-in">
            <a class="merk" href="{{ route('admin.orders') }}"><img src="/PMP_beeldmerk.png" alt="" width="34" height="40"><span>Print<span>Mijn</span>PDF</span></a>
            <nav class="top-nav" aria-label="Admin">
                @foreach([
                    'orders' => ['Bestellingen', 'admin.orders'],
                    'quotes' => ['Aanvragen', 'admin.quotes'],
                    ...(session('admin_role') === 'owner' ? ['finance' => ['Financieel', 'admin.finance']] : []),
                    'backup' => ['Back-up', 'admin.backup'],
                ] as $deel => [$naam, $route])
                    <a href="{{ route($route) }}" @class(['actief' => $actief === $deel]) @if($actief === $deel) aria-current="page" @endif>{{ $naam }}@if($deel === 'quotes' && $nieuweAanvragen > 0) <span class="quote-count">{{ $nieuweAanvragen }}</span>@endif</a>
                @endforeach
            </nav>
            <div class="top-rest">
                <span class="user-info">Ingelogd als: {{ session('admin_username', 'Admin') }}</span>
                <a href="/">Site bekijken</a>
                <form action="{{ route('admin.logout') }}" method="POST">
                    @csrf
                    <button type="submit">Uitloggen</button>
                </form>
            </div>
        </div>
    </header>
    @isset($titel)
        <div class="container" style="padding-bottom: 0;">
            <div class="streep"></div>
            <h1 class="paginakop">{{ $titel }}</h1>
        </div>
    @endisset
