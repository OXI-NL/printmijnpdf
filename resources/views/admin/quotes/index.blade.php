{{-- Lijst met aanvragen. Op /admin/aanvragen/{quote} is $quote gevuld en staat die aanvraag in het paneel ernaast --}}
@php
    $lijstUrl = $quotes->currentPage() > 1 ? $quotes->url($quotes->currentPage()) : route('admin.quotes', $archief ? ['archief' => 1] : []);
    $bladzijde = $quotes->currentPage() > 1 ? ['page' => $quotes->currentPage()] : [];
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin - {{ $quote ? $quote->reference : 'Aanvragen' }} | PrintMijnPDF</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    @include('admin.partials.stijl')
    <style>
        .onderkop { margin: -14px 0 14px; color: var(--grijs); }
        .nieuwe-aanvraag { float: right; margin: -30px 0 14px 14px; }
        .aanvragen { min-width: 900px; }
        .aanvragen td small { display: block; color: var(--grijs); font-size: 13px; }
        .aanvragen .klant { max-width: 260px; overflow-wrap: anywhere; }
        .aanvragen .klant strong { font-size: 16px; }
        .aanvragen .bestand { max-width: 340px; overflow-wrap: anywhere; font-weight: 600; }
        .aanvragen .bestand small { font-weight: 400; }
        .aanvragen .prijs { text-align: right; font-weight: 700; white-space: nowrap; }
        .aanvragen .btn { white-space: nowrap; }

        .blok { margin-top: 24px; padding-top: 20px; border-top: 2px solid var(--blauw); }
        .blok h3 { margin-bottom: 10px; }
        .blok > p { margin-bottom: 12px; }
        .field { margin-bottom: 14px; }
        .field label { display: block; margin-bottom: 4px; font-weight: 700; }
        .field .hint { display: block; color: var(--grijs); font-size: 13px; font-weight: 400; }
        .row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; gap: 0 14px; }
        .field:has(.error) { align-self: start; }
        .euro { position: relative; }
        .euro span { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--grijs); }
        .euro .veld { padding-left: 28px; }
        .veld[aria-invalid] { border: 2px solid var(--rood-diep); }
        .error { margin-top: 4px; color: var(--rood-diep); font-size: 13px; font-weight: 600; }
        .total-line { margin-bottom: 16px; font-size: 17px; font-variant-numeric: tabular-nums; }
        .link-box { display: flex; flex-wrap: wrap; gap: 8px; }
        .link-box .veld { flex: 1 1 100%; font-size: 14px; }
        .pogingen th, .pogingen td { padding-left: 0; padding-right: 8px; font-size: 13px; }

        @media (max-width: 700px) {
            .nieuwe-aanvraag { float: none; display: flex; margin: 0 0 24px; }
        }
        @media (max-width: 900px) {
            .aanvragen, .aanvragen tbody { display: block; min-width: 0; }
            .aanvragen thead { display: none; }
            .aanvragen tbody { border-top: 2px solid var(--blauw); }
            .aanvragen tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 12px; padding: 14px 0; border-bottom: 1px solid var(--lijn); }
            .aanvragen td { padding: 0; border: 0; }
            .aanvragen .klant, .aanvragen .bestand { grid-column: 1 / -1; max-width: none; }
            .aanvragen .klant, .aanvragen .bestand { order: -1; }
            .aanvragen .prijs { text-align: right; }
            .aanvragen td:first-child { grid-column: 1; grid-row: 4; }
            .aanvragen .actie { grid-column: 2; grid-row: 4; align-self: end; text-align: right; }
        }
    </style>
</head>
<body>
    @include('admin.partials.kop', ['titel' => 'Aanvragen afwijkend formaat', 'actief' => 'quotes'])

    <main class="container">
        @unless($quote)
            @if(session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-error" role="alert">{{ session('error') }}</div>
            @endif
        @endunless

        @unless($archief)
            <a class="btn btn-primary nieuwe-aanvraag" href="{{ route('admin.quotes.create') }}">Nieuwe aanvraag</a>
        @endunless
        <p class="onderkop">
            @if($archief)
                <strong>Archief</strong> · <a href="{{ route('admin.quotes') }}">← Terug naar de aanvragen</a>
            @else
                @if($newCount > 0)<strong class="badge-new">{{ $newCount }} nieuw</strong> · @endif
                Nieuwe aanvragen staan bovenaan
                @if($archivedCount > 0)
                    · <a href="{{ route('admin.quotes', ['archief' => 1]) }}">Archief ({{ $archivedCount }})</a>
                @endif
            @endif
        </p>

        @if($quotes->isEmpty())
            <p class="empty">
                @if($archief)
                    Het archief is leeg.
                @else
                    Nog geen aanvragen. Ze komen hier binnen zodra een klant een PDF instuurt die de site niet zelf kan verwerken.
                @endif
            </p>
        @else
            <div class="table-wrap">
                <table class="aanvragen klikbaar">
                    <thead>
                        <tr>
                            <th scope="col">Ontvangen</th>
                            <th scope="col">Klant</th>
                            <th scope="col">Bestand</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="prijs">Prijs</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($quotes as $rij)
                            @php
                                $badge = $rij->isPaid() ? 'paid' : ($rij->isNew() || $rij->isChecking() ? 'new' : ($rij->isExpired() ? 'expired' : 'quoted'));
                                $invullen = $rij->isNew() && ! $rij->isArchived();
                                $controleren = $rij->isChecking() && ! $rij->isArchived();
                            @endphp
                            <tr @class(['gekozen' => $rij->is($quote)])>
                                <td>{{ $rij->created_at->format('d-m-Y H:i') }}<small>{{ $rij->reference }}</small></td>
                                <td class="klant"><strong>{{ $rij->customer_name }}</strong><small>{{ $rij->customer_email }}</small></td>
                                <td class="bestand">
                                    {{ $rij->pdf_original_name !== '' ? \Illuminate\Support\Str::limit($rij->pdf_original_name, 40) : 'Nog geen PDF' }}
                                    <small>
                                        {{ $rij->isAwaitingPdf() ? $rij->description : ($rij->page_count ? $rij->page_count . ' pag.' : 'pagina\'s onbekend') }}
                                        @if($rij->detected_size_label) · {{ $rij->detected_size_label }}@endif
                                        @if($rij->requested_quantity) · {{ $rij->requested_quantity }}×@endif
                                    </small>
                                </td>
                                <td class="status">
                                    <span class="badge badge-{{ $badge }}">{{ $rij->status_label }}</span>
                                    @if($rij->isPaid() && $rij->order)<small>{{ $rij->order->order_number }}</small>@endif
                                </td>
                                <td class="prijs">@if($rij->price_print !== null){{ \App\Models\QuoteRequest::euro($rij->total()) }}@endif</td>
                                <td class="actie">
                                    <a class="btn {{ $invullen || $controleren ? 'btn-primary' : '' }} btn-small" href="{{ route('admin.quotes.show', [$rij] + $bladzijde) }}" @if($rij->is($quote)) aria-current="page" @endif>{{ $invullen ? 'Prijs invullen' : ($controleren ? 'PDF controleren' : 'Openen') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($quotes->hasPages())
                @include('admin.partials.paginering', ['lijst' => $quotes])
            @endif
        @endif
    </main>

    @if($quote)
        @include('admin.quotes.paneel')
    @elseif($nieuw ?? false)
        @include('admin.quotes.nieuw')
    @endif

    <script>
        // Een klik op de hele regel doet hetzelfde als de knop in die regel; nog een klik sluit het paneel weer
        document.querySelector('.aanvragen tbody')?.addEventListener('click', e => {
            const knop = e.target.closest('a');
            if (e.metaKey || e.ctrlKey || e.shiftKey || (!knop && getSelection().toString())) return;
            const rij = e.target.closest('tr');
            e.preventDefault();
            if (e.detail > 1) return; // een dubbelklik telt als één klik
            location.href = (rij.matches('.gekozen') ? document.querySelector('.paneel-sluit') : rij.querySelector('a')).href;
        });
    </script>
</body>
</html>
