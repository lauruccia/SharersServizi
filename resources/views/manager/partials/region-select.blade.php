{{-- Regione a scelta da elenco. $value = valore salvato: se non è una regione riconosciuta resta in elenco, così salvando non si perde. --}}
@php
    $current = \App\Support\Region::clean($value ?? null);
@endphp
<select class="ef-input" @isset($id) id="{{ $id }}" @endisset name="region" @required($required ?? false)>
    <option value="">—</option>
    @if ($current !== null && ! in_array($current, \App\Support\Region::ALL, true))<option value="{{ $current }}" selected>{{ $current }} (da correggere)</option>@endif
    @foreach (\App\Support\Region::ALL as $r)<option value="{{ $r }}" @selected($current === $r)>{{ $r }}</option>@endforeach
</select>
