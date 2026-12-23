{{-- Alles over één bestelling, voor het zijpaneel naast de lijst. Nodig: $order en $status (tekst) --}}
@php
    $nummer = $order->order_number;
    $afhalen = $order->delivery_type === 'pickup';
    $euro = fn (int $cent) => '€ ' . number_format($cent / 100, 2, ',', '.');
    $volgUrl = in_array($order->status, ['shipped', 'delivered'], true) ? $order->trackTraceUrl() : null;
    $extraZendingen = $order->shipments->filter(fn ($s) => $s->isReship() && $s->shipped_at);
    $herkomst = $order->attribution;
    $factuur = $order->isPaid() ? $order->invoice : null;
    $archiefVraag = $order->archived_at
        ? '1 bestelling(en) terugzetten uit het archief? De PDF komt niet terug.'
        : "1 bestelling(en) archiveren? De ordergegevens en facturen blijven bewaard, de PDF's worden verwijderd.";
@endphp
<article data-paneel="{{ $nummer }}" hidden>
    <header class="paneel-kop">
        <div>
            <h2 tabindex="-1">{{ $order->customer_name }}</h2>
            <span>{{ $nummer }}, {{ $order->created_at->format('d-m-Y') }} om {{ $order->created_at->format('H:i') }}</span>
        </div>
        <button type="button" class="paneel-sluit" onclick="sluitPaneel()" aria-label="Sluiten">×</button>
    </header>
    <div class="paneel-in">
        @if($order->creditNotes->isNotEmpty())
            <p class="alert alert-error"><strong>{{ $order->refunded_amount >= $order->price_total ? 'Volledig' : 'Deels' }} terugbetaald: <span class="money">{{ $euro($order->refunded_amount) }}</span></strong>@if(in_array($order->status, ['paid', 'processing'], true) && !$order->archived_at)<br>Controleer eerst of deze bestelling nog gemaakt moet worden.@endif</p>
        @endif
        @if($order->status === 'paid' && !$order->archived_at && $afhalen)
            <section class="stap stap-afhalen">
                <h3>Klaar voor afhalen</h3>
                <p>{{ $order->customer_name }} krijgt een afhaalmail op {{ $order->customer_email }}.</p>
                <form id="afhaal-{{ $nummer }}" method="POST" action="/admin/orders/{{ $nummer }}/ship" onsubmit="return confirm({{ \Illuminate\Support\Js::from($order->customer_name . ' krijgt een afhaalmail op ' . $order->customer_email . '. Doorgaan?') }})">
                    @csrf
                    <input type="hidden" name="status" value="shipped">
                    <input type="hidden" name="pickup" value="1">
                    <button type="submit" class="btn btn-definitief">Afhaalmail versturen</button>
                </form>
            </section>
        @endif
        @if($order->hasUnconfirmedLabel())
            <p class="alert alert-off">Label gemaakt, niet bevestigd. Het PostNL-label bestaat, maar de klant heeft nog geen verzendmail. {{ $order->canReship() ? 'Klik op Opnieuw verzenden en bevestig.' : 'Bevestig hieronder; dan krijgt de klant de verzendmail.' }}</p>
        @endif
        {{-- Hier komt het gedeelde verzendformulier te staan zodra dit paneel opengaat --}}
        <div data-verzendplek></div>

        <dl class="facts">
            <dt>Status</dt>
            <dd>{{ $status }}@if($volgUrl)<br><a href="{{ $volgUrl }}" target="_blank" rel="noopener">Volg pakket {{ $order->latest_track_trace }}</a>@endif</dd>
            <dt>Levering</dt>
            <dd>{{ $afhalen ? 'Afhalen' : 'Verzenden' }}</dd>
            <dt>E-mail</dt>
            <dd>{{ $order->customer_email }}</dd>
            <dt>Bestand</dt>
            <dd>{{ $order->pdf_original_name }}</dd>
            @if($order->isCustomQuote())
                <dt>Maatwerk</dt>
                <dd>{{ $order->custom_description }}</dd>
            @endif
            <dt>Uitvoering</dt>
            <dd>
                {{ $order->format_label }}, {{ $order->bleed_label }}<br>
                {{ $order->pages_label }} pag., {{ $order->quantity ?? 1 }}×,
                {{ $order->binding_type === 'booklet' ? 'geniet' : 'losbladig ' . ($order->print_side === 'double' ? '(2-zijdig)' : '(1-zijdig)') }}
            </dd>
            <dt>Totaal</dt>
            <dd><span class="money">{{ $euro($order->price_total) }}</span></dd>
            @if($order->creditNotes->isNotEmpty())
                <dt>Terugbetaling</dt>
                <dd>Terugbetaald <span class="money">{{ $euro($order->refunded_amount) }}</span></dd>
            @endif
            @if(session('admin_role') === 'owner')
                @if($order->mollie_fee !== null)
                    @php $refundFee = (int) $order->creditNotes->sum('mollie_fee'); @endphp
                    <dt>Mollie-kosten</dt>
                    <dd>
                        <span class="money">Mollie − {{ $order->formatted_mollie_fee }}</span>
                        <small class="toelichting">Incl. btw, ingehouden op de balance: <span class="money">betaling {{ $euro($order->mollie_fee) }}</span>@if($refundFee > 0) + <span class="money">terugstorting {{ $euro($refundFee) }}</span>@endif</small>
                    </dd>
                @elseif($order->isPaid() && $order->mollie_payment_id)
                    <dt>Mollie</dt>
                    <dd>Mollie-kosten volgen<small class="toelichting">Nog niet opgehaald; wordt dagelijks bijgewerkt via mollie:sync-fees</small></dd>
                @endif
            @endif
            <dt>Herkomst</dt>
            <dd data-herkomst="{{ $herkomst['basis'] }}">
                {{ $herkomst['label'] }}@if($herkomst['landing_page']) · instap {{ $herkomst['landing_page'] }}@endif
                @foreach($herkomst['notes'] as $note)
                    <small class="toelichting">{{ $note }}</small>
                @endforeach
                @if($herkomst['raw'])
                    <details class="toelichting">
                        <summary>Vastgelegde gegevens</summary>
                        @foreach($herkomst['raw'] as $sleutel => $waarde){{ $sleutel }}={{ $waarde }}<br>@endforeach
                    </details>
                @else
                    <small class="toelichting">Geen herkomstgegevens vastgelegd</small>
                @endif
            </dd>
            @foreach($extraZendingen as $zending)
                <dt>Zending {{ $zending->sequence }}</dt>
                <dd>
                    {{ $zending->title }}, {{ $zending->shipped_at->format('d-m-Y') }}
                    <span class="regel-links">
                        @if($zending->track_trace && $order->trackTraceUrl($zending->track_trace))
                            <a href="{{ $order->trackTraceUrl($zending->track_trace) }}" target="_blank" rel="noopener">Volgen</a>
                        @endif
                        @if($zending->postnl_label_path)
                            <a href="{{ route('admin.order.shipment.label', [$nummer, $zending->sequence]) }}" target="_blank">Label</a>
                        @endif
                        <a href="/admin/orders/{{ $nummer }}/pakbon?zending={{ $zending->sequence }}" target="_blank">Pakbon</a>
                    </span>
                </dd>
            @endforeach
        </dl>

        <div class="paneel-knoppen">
            @if($order->canReship())
                <button type="button" class="btn btn-primary breed" data-reship="{{ $nummer }}" onclick="toonVerzendformulier('{{ $nummer }}')">Opnieuw verzenden</button>
            @endif
            @if($order->pdf_path)
                <a href="/admin/orders/{{ $nummer }}/pdf" class="btn">PDF downloaden</a>
            @endif
            @if($order->pdf_path && !in_array($order->status, ['pending', 'cancelled'], true))
                <a href="/admin/orders/{{ $nummer }}/imposed" class="btn">Inslag downloaden</a>
            @endif
            <a href="/admin/orders/{{ $nummer }}/pakbon" class="btn" target="_blank">Pakbon</a>
            @if($factuur)
                <a href="/admin/orders/{{ $nummer }}/invoice" class="btn" target="_blank" title="Download factuur {{ $factuur->invoice_number }}">Factuur</a>
                <form method="POST" action="/admin/orders/{{ $nummer }}/invoice/resend" onsubmit="return confirm({{ \Illuminate\Support\Js::from("Factuur {$factuur->invoice_number} nogmaals versturen naar {$order->customer_email}?") }})">
                    @csrf
                    <button type="submit" class="btn">Factuur mailen</button>
                </form>
            @elseif($order->isPaid())
                <form method="POST" action="/admin/orders/{{ $nummer }}/invoice">
                    @csrf
                    <button type="submit" class="btn" title="Factuur aanmaken en mailen naar {{ $order->customer_email }}">Factuur aanmaken</button>
                </form>
            @endif
            @foreach($order->creditNotes as $creditNote)
                <a href="/admin/credit-notes/{{ $creditNote->credit_number }}" class="btn" target="_blank">Creditnota {{ $creditNote->credit_number }}</a>
            @endforeach
            <form method="POST" action="{{ route($order->archived_at ? 'admin.orders.bulk-unarchive' : 'admin.orders.bulk-archive') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($archiefVraag) }})">
                @csrf
                <input type="hidden" name="order_numbers[]" value="{{ $nummer }}">
                <button type="submit" class="btn">{{ $order->archived_at ? 'Terugzetten' : 'Archiveren' }}</button>
            </form>
        </div>
    </div>
</article>
