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
            <dd>{{ $quote->pdf_original_name }}</dd>
            <dt>Pagina's</dt>
            <dd>{{ $quote->page_count ?? 'niet te tellen' }}</dd>
            <dt>Gemeten formaat</dt>
            <dd>{{ $quote->detected_size_label ?? 'niet te bepalen' }}</dd>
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
            @else
                <span class="muted">PDF niet meer aanwezig</span>
            @endif
        </div>

        @unless($quote->isPaid() || $quote->isArchived())
            @php $fout = fn (string $veld) => $errors->has($veld) ? 'aria-invalid=true aria-describedby=fout_' . $veld : ''; @endphp
            <section class="blok">
                <h3>{{ $quote->isNew() ? 'Prijsvoorstel maken' : 'Prijsvoorstel aanpassen en opnieuw versturen' }}</h3>
                <form method="POST" action="{{ route('admin.quotes.propose', $quote) }}" id="proposalForm">
                    @csrf
                    <div class="field">
                        <label for="description">Omschrijving
                            <span class="hint">Staat in de mail, op de factuur en op de pakbon. Bijvoorbeeld: Boekje 21 × 21 cm, 24 pagina's, geniet</span>
                        </label>
                        <input class="veld" type="text" id="description" name="description" maxlength="120" value="{{ old('description', $defaults['description']) }}" required {{ $fout('description') }}>
                        @error('description')<div class="error" id="fout_description">{{ $message }}</div>@enderror
                    </div>

                    <div class="row">
                        <div class="field">
                            <label for="pages">Pagina's</label>
                            <input class="veld" type="number" id="pages" name="pages" min="1" value="{{ old('pages', $defaults['pages']) }}" required {{ $fout('pages') }}>
                            @error('pages')<div class="error" id="fout_pages">{{ $message }}</div>@enderror
                        </div>
                        <div class="field">
                            <label for="quantity">Aantal exemplaren</label>
                            <input class="veld" type="number" id="quantity" name="quantity" min="1" value="{{ old('quantity', $defaults['quantity']) }}" required {{ $fout('quantity') }}>
                            @error('quantity')<div class="error" id="fout_quantity">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row">
                        <div class="field">
                            <label for="binding_type">Afwerking</label>
                            <select class="veld" id="binding_type" name="binding_type">
                                <option value="loose" @selected(old('binding_type', $defaults['binding_type']) === 'loose')>Losse pagina's</option>
                                <option value="booklet" @selected(old('binding_type', $defaults['binding_type']) === 'booklet')>Geniet boekje</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="print_side">Bedrukking
                                <span class="hint">Een boekje is altijd dubbelzijdig</span>
                            </label>
                            <select class="veld" id="print_side" name="print_side">
                                <option value="double" @selected(old('print_side', $defaults['print_side']) === 'double')>Dubbelzijdig</option>
                                <option value="single" @selected(old('print_side', $defaults['print_side']) === 'single')>Enkelzijdig</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="field">
                            <label for="price_print">Prijs drukwerk, incl. btw
                                <span class="hint">Alle exemplaren samen</span>
                            </label>
                            <div class="euro"><span>€</span><input class="veld" type="text" id="price_print" name="price_print" inputmode="decimal" placeholder="45,00" value="{{ old('price_print', $defaults['price_print']) }}" required {{ $fout('price_print') }}></div>
                            @error('price_print')<div class="error" id="fout_price_print">{{ $message }}</div>@enderror
                        </div>
                        <div class="field">
                            <label for="price_shipping">Verzendkosten, incl. btw
                                <span class="hint">Vervalt als de klant kiest voor afhalen in Delft</span>
                            </label>
                            <div class="euro"><span>€</span><input class="veld" type="text" id="price_shipping" name="price_shipping" inputmode="decimal" value="{{ old('price_shipping', $defaults['price_shipping']) }}" required {{ $fout('price_shipping') }}></div>
                            @error('price_shipping')<div class="error" id="fout_price_shipping">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="field">
                        <label for="admin_message">Persoonlijk bericht aan de klant
                            <span class="hint">Optioneel. Staat bovenaan de mail, bijvoorbeeld een tip over de opmaak.</span>
                        </label>
                        <textarea class="veld" id="admin_message" name="admin_message" rows="3" maxlength="2000" {{ $fout('admin_message') }}>{{ old('admin_message', $defaults['admin_message']) }}</textarea>
                        @error('admin_message')<div class="error" id="fout_admin_message">{{ $message }}</div>@enderror
                    </div>

                    <p class="total-line">Totaal bij verzenden: <strong id="totalShipping">vul eerst een prijs in</strong><br>Bij afhalen: <strong id="totalPickup">vul eerst een prijs in</strong></p>

                    <button type="submit" class="btn btn-definitief">
                        <span>{{ $quote->isNew() ? 'Verstuur prijsvoorstel' : 'Verstuur aangepast voorstel' }} naar {{ $quote->customer_email }}</span>
                    </button>
                    <p class="muted" style="margin-top: 8px;">De klant krijgt een mail met de prijs en een knop om te bestellen en te betalen. Het voorstel is {{ \App\Models\QuoteRequest::VALID_DAYS }} dagen geldig.</p>
                </form>
            </section>
        @endunless

        @unless($quote->isNew() || $quote->isArchived())
            <section class="blok">
                <h3>Betaallink van de klant</h3>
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

<script>
    (function () {
        var paneel = document.getElementById('paneel');
        // Bij foute invoer naar het eerste foute veld, anders naar de kop van het paneel
        (paneel.querySelector('[aria-invalid]') || paneel.querySelector('h2')).focus();
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { paneel.querySelector('.paneel-sluit').click(); }
        });

        var form = document.getElementById('proposalForm');
        if (form) {
            var cents = function (id) {
                var v = (document.getElementById(id).value || '').replace(/[€\s]/g, '').replace(',', '.');
                return /^\d+(\.\d{1,2})?$/.test(v) ? Math.round(parseFloat(v) * 100) : null;
            };
            var euro = function (c) {
                return '€ ' + (c / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            };
            var leeg = 'vul eerst een prijs in';
            var update = function () {
                var print = cents('price_print'), ship = cents('price_shipping');
                document.getElementById('totalShipping').textContent = print === null || ship === null ? leeg : euro(print + ship);
                document.getElementById('totalPickup').textContent = print === null ? leeg : euro(print);
            };
            var binding = document.getElementById('binding_type'), side = document.getElementById('print_side');
            var syncSide = function () {
                if (binding.value === 'booklet') { side.value = 'double'; side.disabled = true; } else { side.disabled = false; }
            };
            ['price_print', 'price_shipping'].forEach(function (id) { document.getElementById(id).addEventListener('input', update); });
            binding.addEventListener('change', syncSide);

            // Wie met een half ingevuld voorstel weggaat, krijgt eerst een vraag van de browser
            var gewijzigd = false;
            form.addEventListener('input', function () { gewijzigd = true; });
            window.addEventListener('beforeunload', function (e) { if (gewijzigd) { e.preventDefault(); } });

            // Een uitgeschakeld veld gaat niet mee; de server zet een boekje toch op dubbelzijdig
            form.addEventListener('submit', function () { side.disabled = false; gewijzigd = false; });
            update();
            syncSide();
        }

        var copy = document.getElementById('copyUrl');
        if (copy) {
            copy.addEventListener('click', function () {
                var input = document.getElementById('quoteUrl');
                input.select();
                (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).then(
                    function () { copy.textContent = 'Gekopieerd'; },
                    function () { document.execCommand('copy'); copy.textContent = 'Gekopieerd'; }
                );
            });
        }
    })();
</script>
