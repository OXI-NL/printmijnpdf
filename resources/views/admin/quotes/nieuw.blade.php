{{-- Telefonische aanvraag invoeren, in het paneel naast de lijst. Nodig: $defaults en $lijstUrl --}}
@php $fout = fn (string $veld) => $errors->has($veld) ? 'aria-invalid=true aria-describedby=fout_' . $veld : ''; @endphp
<aside class="paneel" id="paneel" aria-label="Nieuwe aanvraag">
    <div class="paneel-kop">
        <div>
            <h2 tabindex="-1">Nieuwe aanvraag</h2>
            <span>Voor een klant die belt</span>
        </div>
        <a class="paneel-sluit" href="{{ $lijstUrl }}" aria-label="Sluiten">×</a>
    </div>
    <div class="paneel-in">
        @if(session('error'))
            <div class="alert alert-error" role="alert">{{ session('error') }}</div>
        @endif
        <div class="alert alert-info">De klant krijgt je voorstel per mail en uploadt daarna zelf de PDF. Jij controleert de PDF en geeft hem vrij. Pas dan kan de klant betalen.</div>

        <form method="POST" action="{{ route('admin.quotes.store') }}" id="proposalForm">
            @csrf
            <h3 class="paneel-tussenkop">Klant</h3>
            <div class="field">
                <label for="customer_name">Naam</label>
                <input class="veld" type="text" id="customer_name" name="customer_name" maxlength="100" value="{{ old('customer_name') }}" autocomplete="off" required {{ $fout('customer_name') }}>
                @error('customer_name')<div class="error" id="fout_customer_name">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="customer_email">E-mailadres
                    <span class="hint">Hier gaat het voorstel naartoe. Laat de klant het spellen.</span>
                </label>
                <input class="veld" type="email" id="customer_email" name="customer_email" maxlength="255" value="{{ old('customer_email') }}" autocomplete="off" required {{ $fout('customer_email') }}>
                @error('customer_email')<div class="error" id="fout_customer_email">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="customer_phone">Telefoonnummer
                    <span class="hint">Optioneel</span>
                </label>
                <input class="veld" type="tel" id="customer_phone" name="customer_phone" maxlength="20" value="{{ old('customer_phone') }}" autocomplete="off" {{ $fout('customer_phone') }}>
                @error('customer_phone')<div class="error" id="fout_customer_phone">{{ $message }}</div>@enderror
            </div>

            <section class="blok">
                <h3>Prijsvoorstel</h3>
                @include('admin.quotes.voorstelvelden')
                <button type="submit" class="btn btn-definitief">Verstuur voorstel naar de klant</button>
                <p class="muted" style="margin-top: 8px;">Het voorstel is {{ \App\Models\QuoteRequest::VALID_DAYS }} dagen geldig.</p>
            </section>
        </form>
    </div>
</aside>
@include('admin.quotes.paneel-script')
<script>
    // Verzendkosten volgen het aantal zoals op de site, tot je zelf een bedrag typt
    (function () {
        var aantal = document.getElementById('quantity'), kosten = document.getElementById('price_shipping');
        var tarief = {{ \Illuminate\Support\Js::from([
            'grens' => (int) config('pricing.shipping_large_above', 100),
            'gewoon' => number_format(\App\Models\Order::shippingCost(1) / 100, 2, ',', ''),
            'groot' => number_format(\App\Models\Order::shippingCost(PHP_INT_MAX) / 100, 2, ',', ''),
        ]) }};
        aantal.addEventListener('input', function () {
            if (kosten.value !== tarief.gewoon && kosten.value !== tarief.groot) { return; }
            kosten.value = parseInt(aantal.value, 10) > tarief.grens ? tarief.groot : tarief.gewoon;
            kosten.dispatchEvent(new Event('input', { bubbles: true }));
        });
    })();
</script>
