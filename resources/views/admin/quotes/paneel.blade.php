{{-- Eén aanvraag met het prijsvoorstel, in het paneel naast de lijst. Nodig: $quote, $defaults, $pdfExists, $orders en $lijstUrl --}}
<aside class="paneel" id="paneel" aria-label="Aanvraag {{ $quote->reference }}">
    <div class="paneel-kop">
        <div>
            <h2 tabindex="-1">{{ $quote->customer_name }}</h2>
            <span>{{ $quote->status_label }}, aanvraag {{ $quote->reference }}</span>
        </div>
        <a class="paneel-sluit" href="{{ $lijstUrl }}" aria-label="Sluiten">×</a>
    </div>
    <div class="paneel-in">
        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif

        @if($quote->isArchived())
            <div class="alert alert-info">
                <strong>Gearchiveerd</strong> op {{ $quote->archived_at->format('d-m-Y H:i') }}.
                De klant kan niet meer betalen en de ingestuurde PDF is verwijderd.
            </div>
        @endif

        @if($quote->isPaid())
            <div class="alert alert-success">
                <strong>Betaald</strong> op {{ $quote->paid_at?->format('d-m-Y H:i') }}.
                @if($quote->order)
                    Order <span class="mono">{{ $quote->order->order_number }}</span> staat bij de
                    <a href="{{ route('admin.orders') }}">bestellingen</a>, met het label Maatwerk.
                @endif
            </div>
        @elseif($quote->isChecking() && ! $quote->isArchived())
            <div class="alert alert-off">
                <strong>De klant heeft de PDF geüpload.</strong> Bekijk hem en geef hem hieronder vrij. De klant kan pas daarna betalen.
                @if($quote->page_count !== $quote->quoted_pages)
                    <br><strong>Let op:</strong> de PDF heeft {{ $quote->page_count ?? 'een onbekend aantal' }} pagina's, in je voorstel staan er {{ $quote->quoted_pages }}.
                @endif
            </div>
        @elseif($quote->isAwaitingPdf() && ! $quote->isArchived())
            <div class="alert {{ $quote->isExpired() ? 'alert-error' : 'alert-info' }}">
                Prijsvoorstel verstuurd op {{ $quote->quoted_at?->format('d-m-Y H:i') }}.
                @if($quote->isExpired())
                    <strong>Verlopen</strong> op {{ $quote->expires_at->format('d-m-Y') }}: de klant kan geen PDF meer uploaden. Stuur het voorstel opnieuw om het weer 14 dagen geldig te maken.
                @else
                    De klant moet nog een PDF uploaden en kan dat tot en met {{ $quote->expires_at?->format('d-m-Y') }}. Je krijgt een mail zodra hij binnen is.
                @endif
            </div>
        @elseif(! $quote->isNew() && ! $quote->isArchived())
            <div class="alert {{ $quote->isExpired() ? 'alert-error' : 'alert-info' }}">
                Prijsvoorstel verstuurd op {{ $quote->quoted_at?->format('d-m-Y H:i') }}.
                @if($quote->isExpired())
                    <strong>Verlopen</strong> op {{ $quote->expires_at->format('d-m-Y') }}: de klant kan niet meer betalen. Stuur het voorstel opnieuw om het weer 14 dagen geldig te maken.
                @else
                    Geldig tot en met {{ $quote->expires_at?->format('d-m-Y') }}.
                @endif
            </div>
        @endif

        <h3 class="paneel-tussenkop">Wat de klant instuurde</h3>
        <dl class="facts">
            <dt>Bestand</dt>
            <dd>{{ $quote->pdf_original_name !== '' ? $quote->pdf_original_name : 'nog geen PDF ontvangen' }}</dd>
            <dt>Pagina's</dt>
            <dd>{{ $quote->page_count ?? ($quote->isAwaitingPdf() ? 'nog niet bekend' : 'niet te tellen') }}</dd>
            <dt>Gemeten formaat</dt>
            <dd>{{ $quote->detected_size_label ?? ($quote->isAwaitingPdf() ? 'nog niet bekend' : 'niet te bepalen') }}</dd>
            <dt>Gewenst aantal</dt>
            <dd>{{ $quote->requested_quantity ?? 'niet ingevuld' }}</dd>
            <dt>Waarom de site hem niet nam</dt>
            <dd>{{ $quote->rejection_reason ?? 'Geen reden vastgelegd: de site las het bestand nu wel. Mogelijk is het eerder afgekeurd door een fout die inmiddels is opgelost.' }}</dd>
            <dt>Ontvangen</dt>
            <dd>{{ $quote->created_at->format('d-m-Y H:i') }}</dd>
            <dt>Klant</dt>
            <dd>{{ $quote->customer_name }}</dd>
            <dt>E-mail</dt>
            <dd><a href="mailto:{{ $quote->customer_email }}">{{ $quote->customer_email }}</a></dd>
            <dt>Telefoon</dt>
            <dd>@if($quote->customer_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $quote->customer_phone) }}">{{ $quote->customer_phone }}</a>@else niet ingevuld @endif</dd>
        </dl>
        @if($quote->customer_note)
            <p><strong>Toelichting</strong></p>
            <p class="note">{{ $quote->customer_note }}</p>
        @endif
        <div class="actions">
            @if($pdfExists)
                <a class="btn" href="{{ route('admin.quotes.pdf', $quote) }}" target="_blank" rel="noopener">PDF bekijken</a>
            @elseif(! $quote->isAwaitingPdf())
                <span class="muted">PDF niet meer aanwezig</span>
            @endif
        </div>

        @unless($quote->isPaid() || $quote->isArchived())
            <section class="blok">
                <h3>{{ $quote->isChecking() ? 'PDF vrijgeven' : ($quote->isNew() ? 'Prijsvoorstel maken' : 'Prijsvoorstel aanpassen en opnieuw versturen') }}</h3>
                @if($quote->isChecking())
                    <p class="muted">Kijk of het voorstel nog klopt met de PDF en pas het zo nodig aan.</p>
                @endif
                <form method="POST" action="{{ route('admin.quotes.propose', $quote) }}" id="proposalForm">
                    @csrf
                    @if($quote->isChecking())
                        <input type="hidden" name="pdf_bekeken" value="1">
                    @endif
                    @include('admin.quotes.voorstelvelden')

                    <button type="submit" class="btn btn-definitief">
                        <span>{{ $quote->isChecking() ? 'PDF is goed, mail betaallink' : ($quote->isNew() ? 'Verstuur prijsvoorstel' : 'Verstuur aangepast voorstel') }} naar {{ $quote->customer_email }}</span>
                    </button>
                    <p class="muted" style="margin-top: 8px;">{{ $quote->isAwaitingPdf() ? 'De klant krijgt een mail met de prijs en een knop om de PDF te uploaden.' : 'De klant krijgt een mail met de prijs en een knop om te bestellen en te betalen.' }} Het voorstel is {{ \App\Models\QuoteRequest::VALID_DAYS }} dagen geldig.</p>
                </form>
            </section>
        @endunless

        @if($quote->isChecking() && ! $quote->isArchived())
            <section class="blok">
                <h3>PDF is niet goed</h3>
                <form method="POST" action="{{ route('admin.quotes.new-pdf', $quote) }}"
                      onsubmit="return confirm('Een nieuwe PDF vragen? De geüploade PDF wordt verwijderd en de klant krijgt een mail met je uitleg.');">
                    @csrf
                    <div class="field">
                        <label for="pdf_uitleg">Wat moet er anders?
                            <span class="hint">Komt in de mail aan de klant. Bijvoorbeeld: de PDF heeft 20 pagina's in plaats van 24.</span>
                        </label>
                        <textarea class="veld" id="pdf_uitleg" name="pdf_uitleg" rows="3" maxlength="2000" required @error('pdf_uitleg') aria-invalid="true" aria-describedby="fout_pdf_uitleg" @enderror>{{ old('pdf_uitleg') }}</textarea>
                        @error('pdf_uitleg')<div class="error" id="fout_pdf_uitleg">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn">Vraag een nieuwe PDF</button>
                </form>
            </section>
        @endif

        @unless($quote->isNew() || $quote->isArchived())
            <section class="blok">
                <h3>{{ $quote->isAwaitingPdf() ? 'Uploadlink van de klant' : ($quote->isChecking() ? 'Link van de klant' : 'Betaallink van de klant') }}</h3>
                <p class="muted">Dezelfde link als in de mail. Handig als de klant de mail niet kan vinden.</p>
                <div class="link-box">
                    <input class="veld" type="text" id="quoteUrl" value="{{ $quote->url() }}" aria-label="Betaallink" readonly>
                    <button type="button" class="btn" id="copyUrl">Kopieer</button>
                    <a class="btn" href="{{ $quote->url() }}" target="_blank" rel="noopener">Openen</a>
                </div>
            </section>
        @endunless

        @if($orders->isNotEmpty())
            <section class="blok">
                <h3>Betaalpogingen</h3>
                <div class="table-wrap">
                    <table class="pogingen">
                        <thead><tr><th>Order</th><th>Gestart</th><th>Bedrag</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($orders as $order)
                                <tr>
                                    <td>{{ $order->order_number }}</td>
                                    <td>{{ $order->created_at->format('d-m-Y H:i') }}</td>
                                    <td>{{ $order->formatted_total }}</td>
                                    <td>{{ $order->status_label }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="blok">
            <h3>{{ $quote->isArchived() ? 'Terug in de lijst' : 'Archiveren' }}</h3>
            @if($quote->isArchived())
                <p class="muted">Deze aanvraag staat in het archief. Je kunt hem terughalen, maar de ingestuurde PDF is bij het archiveren verwijderd en komt niet terug.</p>
                <form method="POST" action="{{ route('admin.quotes.unarchive', $quote) }}">
                    @csrf
                    <button type="submit" class="btn">Terug in de lijst zetten</button>
                </form>
            @else
                <p class="muted">Haal een testaanvraag, een dubbele of een aanvraag waar je niets mee doet uit de lijst. De klant kan daarna niet meer betalen en de ingestuurde PDF wordt verwijderd.</p>
                <form method="POST" action="{{ route('admin.quotes.archive', $quote) }}"
                      onsubmit="return confirm('Aanvraag {{ $quote->reference }} archiveren? De ingestuurde PDF wordt verwijderd en komt niet terug.');">
                    @csrf
                    <button type="submit" class="btn">Archiveren</button>
                </form>
            @endif
        </section>
    </div>
</aside>

@include('admin.quotes.paneel-script')
