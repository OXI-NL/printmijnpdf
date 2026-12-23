{{-- De velden van een prijsvoorstel, voor een bestaande en een telefonische aanvraag. Nodig: $defaults --}}
@php $fout = fn (string $veld) => $errors->has($veld) ? 'aria-invalid=true aria-describedby=fout_' . $veld : ''; @endphp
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
