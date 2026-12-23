<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin - Aanvragen | PrintMijnPDF</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon.png">
    @include('admin.partials.quote-styles')
</head>
<body class="smal">
    @include('admin.partials.kop', ['titel' => 'Aanvragen afwijkend formaat', 'actief' => 'quotes'])

    <div class="container">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        <div class="card">
            <div class="card-header">
                <h2>
                    @if($archief)
                        Archief
                    @else
                        Aanvragen @if($newCount > 0)<span class="badge badge-new">{{ $newCount }} nieuw</span>@endif
                    @endif
                </h2>
                <span class="muted">
                    @if($archief)
                        <a href="{{ route('admin.quotes') }}">← Terug naar de aanvragen</a>
                    @else
                        Nieuwe aanvragen staan bovenaan
                        @if($archivedCount > 0)
                            · <a href="{{ route('admin.quotes', ['archief' => 1]) }}">Archief ({{ $archivedCount }})</a>
                        @endif
                    @endif
                </span>
            </div>
            @if($quotes->isEmpty())
                <div class="empty">
                    @if($archief)
                        Het archief is leeg.
                    @else
                        Nog geen aanvragen. Ze komen hier binnen zodra een klant een PDF instuurt die de site niet zelf kan verwerken.
                    @endif
                </div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Ontvangen</th>
                                <th>Klant</th>
                                <th>Bestand</th>
                                <th>Status</th>
                                <th>Prijs</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($quotes as $quote)
                                @php($badge = $quote->isPaid() ? 'paid' : ($quote->isNew() ? 'new' : ($quote->isExpired() ? 'expired' : 'quoted')))
                                <tr>
                                    <td>
                                        {{ $quote->created_at->format('d-m-Y') }}<br>
                                        <span class="muted">{{ $quote->created_at->format('H:i') }} · <span class="mono">{{ $quote->reference }}</span></span>
                                    </td>
                                    <td>
                                        {{ $quote->customer_name }}<br>
                                        <span class="muted">{{ $quote->customer_email }}</span>
                                    </td>
                                    <td>
                                        {{ \Illuminate\Support\Str::limit($quote->pdf_original_name, 40) }}<br>
                                        <span class="muted">
                                            {{ $quote->page_count ? $quote->page_count . ' pag.' : 'pagina\'s onbekend' }}
                                            @if($quote->detected_size_label) · {{ $quote->detected_size_label }}@endif
                                            @if($quote->requested_quantity) · {{ $quote->requested_quantity }}×@endif
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-{{ $badge }}">{{ $quote->status_label }}</span>
                                        @if($quote->isPaid() && $quote->order)
                                            <br><span class="muted mono">{{ $quote->order->order_number }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($quote->price_print !== null)
                                            {{ \App\Models\QuoteRequest::euro($quote->total()) }}
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a class="btn {{ $quote->isNew() && ! $quote->isArchived() ? 'btn-primary' : 'btn-secondary' }} btn-small" href="{{ route('admin.quotes.show', $quote) }}">
                                            {{ $quote->isNew() && ! $quote->isArchived() ? 'Prijs invullen' : 'Openen' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{ $quotes->links() }}
    </div>
</body>
</html>
