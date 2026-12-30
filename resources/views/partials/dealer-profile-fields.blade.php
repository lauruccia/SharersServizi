{{-- Titolare, linee di business e competitor. Variabili: $v (valore di un campo), $lines (linee spuntate), $required, $uid (per gli id dei campi). --}}
@php
    $birth = $v('owner_birth_date');
    $birth = $birth instanceof \DateTimeInterface ? $birth->format('Y-m-d') : $birth;
    $competitors = $v('competitors');
    $competitors = is_array($competitors) ? implode("\n", $competitors) : $competitors;
@endphp
<fieldset class="ef-fieldset">
    <legend>Titolare e negozio</legend>
    <div class="ef-cols3">
        <div class="ef-field"><label for="owner_name-{{ $uid }}">Nome e cognome del titolare</label><input class="ef-input" id="owner_name-{{ $uid }}" type="text" name="owner_name" maxlength="190" value="{{ $v('owner_name') }}" @required($required)></div>
        <div class="ef-field"><label for="owner_birth_date-{{ $uid }}">Data di nascita del titolare</label><input class="ef-input" id="owner_birth_date-{{ $uid }}" type="date" name="owner_birth_date" max="{{ now()->subDay()->toDateString() }}" value="{{ $birth }}" @required($required)></div>
        <div class="ef-field"><label for="employees_count-{{ $uid }}">Numero di dipendenti</label><input class="ef-input" id="employees_count-{{ $uid }}" type="number" name="employees_count" min="0" step="1" value="{{ $v('employees_count') }}" @required($required)></div>
    </div>
    <div class="ef-label">Linee di business attivate</div>
    <input type="hidden" name="business_lines_present" value="1">
    <div class="ef-actions">
        @foreach (\App\Models\Dealer::BUSINESS_LINES as $key => $label)
            <label class="ef-check" style="margin-bottom:0"><input type="checkbox" name="business_lines[]" value="{{ $key }}" @checked(in_array($key, $lines, true))> <span>{{ $label }}</span></label>
        @endforeach
    </div>
</fieldset>
<fieldset class="ef-fieldset">
    <legend>Competitor</legend>
    <div class="ef-field"><label for="competitors-{{ $uid }}">Con quali altri operatori o fornitori lavora</label><textarea class="ef-input" id="competitors-{{ $uid }}" name="competitors" rows="3" maxlength="2000" placeholder="Un nome per riga">{{ $competitors }}</textarea></div>
    <div class="ef-label">Attivazioni totali al mese con i competitor</div>
    <div class="ef-cols3">
        @foreach (\App\Support\DealerProfile::COMPETITOR_VOLUMES as $name => $label)
            <div class="ef-field"><label for="{{ $name }}-{{ $uid }}">{{ $label }}</label><input class="ef-input" id="{{ $name }}-{{ $uid }}" type="number" name="{{ $name }}" min="0" step="1" value="{{ $v($name) }}"></div>
        @endforeach
    </div>
</fieldset>
