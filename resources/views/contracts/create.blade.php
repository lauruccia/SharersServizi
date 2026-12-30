@extends('layouts.area')
@section('title', 'Invio documenti per contratti')

@php
    $C = \App\Models\ContractRequest::class;
    $services = (array) old('services', $comparison?->services() ?? []);
    $business = old('kind', $comparison && $comparison->segment !== 'priv' ? 'business' : null) === 'business';
@endphp

@section('content')
<div class="ef-form-page">
<p><a class="ef-link" href="{{ route('contracts.index') }}">← Le tue pratiche</a></p>
<h1>Invio documenti per contratti</h1>
<p>Compila i dati del cliente e allega i documenti: il back office riceve la pratica e la carica su Optimaster.</p>

<form class="ef-card" method="post" action="{{ route('contracts.store') }}" enctype="multipart/form-data" data-once data-contract-form>
    @csrf
    <input type="hidden" name="draft" value="{{ $draft }}">
    @if ($comparison)
        <input type="hidden" name="confronto" value="{{ $comparison->id }}">
        <div class="ef-alert">Dal confronto del {{ $comparison->created_at->format('d/m/Y') }}: {{ collect($comparison->result['rows'])->map(fn ($r) => $r['offer'] ?: $r['title'])->unique()->implode(', ') }}. Servizi e dati del cliente sono già riportati, controllali.</div>
    @endif

    <fieldset class="ef-fieldset"><legend>1. Cliente</legend>
        <p class="ef-muted">Negozio: <strong>{{ $dealer->business_name }}</strong></p>
        <div class="ef-field"><label for="kind">Tipo di contratto</label>
            <select class="ef-input" id="kind" name="kind">
                <option value="consumer">Consumer (privato)</option>
                <option value="business" @selected($business)>Business (azienda o partita IVA)</option>
            </select></div>
        <div class="ef-cols2">
            <div class="ef-field"><label for="customer_name">Nome e cognome, o ragione sociale</label><input class="ef-input" id="customer_name" name="customer_name" maxlength="190" value="{{ old('customer_name', $comparison?->customer_name) }}" autocomplete="off" required></div>
            <div class="ef-field" data-when="business"><label for="sdi_code">Codice SDI (7 caratteri)</label><input class="ef-input" id="sdi_code" name="sdi_code" maxlength="7" value="{{ old('sdi_code') }}" autocomplete="off" required></div>
            <div class="ef-field"><label for="phone">Telefono del cliente</label><input class="ef-input" id="phone" type="tel" name="phone" maxlength="40" value="{{ old('phone', $comparison?->customer_phone) }}" autocomplete="off" required></div>
            <div class="ef-field"><label for="email">Email del cliente</label><input class="ef-input" id="email" type="email" name="email" maxlength="190" value="{{ old('email') }}" autocomplete="off" required></div>
        </div>
    </fieldset>

    <fieldset class="ef-fieldset"><legend>2. Servizi da attivare</legend>
        @foreach ($C::SERVICES as $key => $label)
            <label class="ef-check"><input type="checkbox" name="services[]" value="{{ $key }}" @checked(in_array($key, $services, true))><span>{{ $label }}</span></label>
            @php
                $options = match ($key) { 'luce', 'gas' => $C::ENERGY_TYPES, 'sim' => $C::SIM_TYPES, default => $C::VOICE_TYPES };
            @endphp
            <div class="ef-field" data-when="{{ $key === 'fibra' ? 'voce' : $key }}"><label for="type_{{ $key }}">{{ $key === 'fibra' ? 'Fibra con luce o gas: chiamate' : ($key === 'sim' ? 'SIM: portabilità o nuovo numero' : $label.': tipo di attivazione') }}</label>
                <select class="ef-input" id="type_{{ $key }}" name="type_{{ $key }}" required><option value="">Scegli</option>
                    @foreach ($options as $o)<option value="{{ $o }}" @selected(old('type_'.$key) === $o)>{{ $o }}</option>@endforeach</select></div>
        @endforeach
        <details class="ef-details"><summary>Switch, voltura, subentro: qual è quello giusto?</summary>
            <p><strong>Switch</strong>: cambio fornitore, l'intestatario resta lo stesso.<br><strong>Switch con voltura</strong>: cambio fornitore e cambio intestatario.<br>
            <strong>Subentro</strong>: il cliente accende il contatore ma non c'è corrente o gas.<br><strong>Prima attivazione</strong>: il POD o PDR non è mai stato attivato.</p></details>
    </fieldset>

    <fieldset class="ef-fieldset"><legend>3. Pagamento</legend>
        <div class="ef-field"><label for="payment">Come paga il cliente</label>
            <select class="ef-input" id="payment" name="payment" required>
                @foreach ($C::PAYMENTS as $k => $label)<option value="{{ $k }}" @selected(old('payment') === $k)>{{ $label }}</option>@endforeach
            </select><div class="ef-muted" data-when="business">I contratti business si pagano solo con IBAN.</div></div>
        <div class="ef-field" data-when="iban"><label for="iban">IBAN del cliente</label><input class="ef-input" id="iban" name="iban" maxlength="40" value="{{ old('iban') }}" autocomplete="off" spellcheck="false" placeholder="IT…" required></div>
    </fieldset>

    <fieldset class="ef-fieldset"><legend>4. Documenti</legend>
        <div class="ef-field"><label for="identity_document">Documento d'identità del cliente (dell'amministratore, se business)</label>
            <select class="ef-input" id="identity_document" name="identity_document" required>
                @foreach ($C::IDENTITY as $k => $label)<option value="{{ $k }}" @selected(old('identity_document') === $k)>{{ $label }}</option>@endforeach
            </select></div>
        @foreach ($C::DOCUMENTS as $type => [$label, $hint])
            <div class="ef-field" data-when="doc-{{ $type }}">
                <label for="doc-{{ $type }}">{{ $label }} @if (isset($kept[$type]))<span class="ef-badge ef-badge--ok">già caricato</span>@endif</label>
                <input class="ef-input" id="doc-{{ $type }}" type="file" name="documents[{{ $type }}][]" accept=".pdf,.jpg,.jpeg,.png" multiple @required($type !== 'altro' && ! isset($kept[$type]))>
                <div class="ef-muted">{{ ucfirst($hint) }}.@if (isset($kept[$type])) Conservati: {{ implode(', ', array_column($kept[$type], 'name')) }}. Scegli altri file solo se vuoi cambiarli.@endif</div>
            </div>
        @endforeach
        <p class="ef-muted">PDF, JPG o PNG, fino a {{ \App\Services\ContractDrafts::MAX_FILES }} file per documento e {{ intdiv((int) config('effepi.upload_max_kb'), 1024) }} MB per file. Le foto devono essere intere, nitide e senza riflessi.</p>
    </fieldset>

    <fieldset class="ef-fieldset"><legend>5. Chiamata QCC</legend>
        <p class="ef-muted">Il cliente sceglie giorno e ora. Prima data utile: <strong>{{ $earliest->translatedFormat('l j F') }} alle {{ $earliest->format('H:i') }}</strong> (48 ore lavorative da adesso).</p>
        <div class="ef-cols2">
            <div class="ef-field"><label for="call_day">Giorno</label><select class="ef-input" id="call_day" name="call_day" required data-first="{{ $earliest->toDateString() }}" data-first-time="{{ $earliest->format('H:i') }}">
                @foreach ($days as $d)<option value="{{ $d->toDateString() }}" @selected(old('call_day') === $d->toDateString())>{{ $d->translatedFormat('l j F') }}</option>@endforeach</select></div>
            <div class="ef-field"><label for="call_time">Ora</label><select class="ef-input" id="call_time" name="call_time" required>
                @foreach ($slots as $s)<option value="{{ $s }}" @selected(old('call_time') === $s)>{{ $s }}</option>@endforeach</select></div>
        </div>
        <div class="ef-field"><label for="notes">Note per il back office (facoltative)</label><textarea class="ef-input" id="notes" name="notes" maxlength="2000">{{ old('notes') }}</textarea></div>
    </fieldset>

    <label class="ef-check"><input type="checkbox" name="informed" value="1" @checked(old('informed')) required><span><strong>Ho informato il cliente</strong>: riceverà la chiamata del back office, l'email di Optima per firmare il contratto con il codice OTP e, se attiva una SIM, l'SMS con il codice.</span></label>
    <label class="ef-check"><input type="checkbox" name="authorized" value="1" @checked(old('authorized')) required><span><strong>Autorizzo il caricamento su Optimaster</strong>: Effepi Telefonia può accedere a Optimaster con le mie credenziali per inserire questa pratica. Non scrivere qui la password.</span></label>
    <button class="ef-btn" type="submit">Invia al back office</button>
</form>
</div>
<script>
(function () {
    var f = document.querySelector('[data-contract-form]');
    if (!f) return;
    var val = function (n) { return f.elements[n].value; };
    var on = function (s) { return !!f.querySelector('input[name="services[]"][value="' + s + '"]:checked'); };
    // Mostra solo i campi che servono; quelli nascosti si disattivano, così non bloccano l'invio.
    function sync() {
        var business = val('kind') === 'business', id = val('identity_document');
        if (business) f.elements.payment.value = 'iban';
        f.elements.payment.querySelector('[value="bollettino"]').disabled = business;
        var mnp = on('sim') && val('type_sim').indexOf('MNP') === 0;
        var show = {
            business: business, luce: on('luce'), gas: on('gas'), sim: on('sim'),
            voce: !business && on('fibra') && (on('luce') || on('gas')), iban: val('payment') === 'iban',
            'doc-identita': true, 'doc-altro': true, 'doc-tessera_sanitaria': id !== 'carta_identita',
            'doc-fattura_luce': on('luce'), 'doc-fattura_gas': on('gas'), 'doc-fattura_fibra': on('fibra'),
            'doc-sim_optima': on('sim'), 'doc-sim_vecchia': mnp, 'doc-visura': business
        };
        f.querySelectorAll('[data-when]').forEach(function (box) {
            var ok = !!show[box.getAttribute('data-when')];
            box.hidden = !ok;
            box.querySelectorAll('input,select').forEach(function (el) { el.disabled = !ok; });
        });
        var day = f.elements.call_day, time = f.elements.call_time, first = day.value === day.dataset.first;
        Array.prototype.forEach.call(time.options, function (o) { o.disabled = first && o.value < day.dataset.firstTime; });
        if (time.selectedOptions[0] && time.selectedOptions[0].disabled) {
            var free = Array.prototype.find.call(time.options, function (o) { return !o.disabled; });
            if (free) time.value = free.value;
        }
    }
    f.addEventListener('change', sync);
    sync();

    // Le foto del telefono si rimpiccioliscono prima dell'invio (lato lungo 2200 px): si leggono bene e il caricamento è rapido.
    f.addEventListener('change', function (e) {
        var input = e.target;
        if (input.type !== 'file' || !window.DataTransfer || !window.createImageBitmap) return;
        var submit = f.querySelector('button[type="submit"]');
        submit.disabled = true;
        Promise.all(Array.prototype.map.call(input.files, function (file) {
            if (!/^image\/(jpeg|png)$/.test(file.type) || file.size < 1500000) return file;
            return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (img) {
                var k = Math.min(1, 2200 / Math.max(img.width, img.height)), c = document.createElement('canvas');
                c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                return new Promise(function (done) {
                    c.toBlob(function (b) { done(b && b.size < file.size ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.85);
                });
            }).catch(function () { return file; });
        })).then(function (files) {
            var dt = new DataTransfer();
            files.forEach(function (x) { dt.items.add(x); });
            input.files = dt.files;
        }).catch(function () {}).then(function () { submit.disabled = false; });
    });
})();
</script>
@endsection
