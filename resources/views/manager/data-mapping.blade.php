@extends('layouts.area')
@section('title', 'Colonne del file')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<p><a class="ef-link" href="{{ route('manager.data', $spec['area']) }}">← Indietro</a></p>
<h1>Quali colonne usare?</h1>
<p class="ef-muted">{{ $spec['title'] }} · file: {{ $pending['name'] }}. Le scelte si ricordano per il prossimo file.</p>
<form class="ef-card" method="post" action="{{ route('manager.data.import', $kind) }}" data-once>@csrf
    <div class="ef-cols3">
        @foreach ($spec['fields'] as $key => [$label, $required])
            @php
                $current = old('map.'.$key, $saved[$key] ?? null);
            @endphp
            <div class="ef-field"><label for="map-{{ $key }}">{{ $label }}@if ($required) *@endif</label>
                <select class="ef-input" id="map-{{ $key }}" name="map[{{ $key }}]" @required($required)>
                    <option value="">— non presente —</option>
                    @foreach ($pending['headers'] as $i => $h)<option value="{{ $i }}" @selected($current !== null && $current !== '' && (int) $current === $i)>{{ $h !== '' ? $h : 'Colonna '.($i + 1) }}</option>@endforeach
                </select></div>
        @endforeach
        @if ($kind === 'sharers')
            <div class="ef-field"><label for="vat">Gli importi del file sono</label><select class="ef-input" id="vat" name="vat">
                <option value="esclusa">IVA esclusa (imponibile)</option><option value="inclusa" @selected(old('vat') === 'inclusa')>IVA compresa (la tolgo io)</option></select></div>
        @endif
    </div>
    <button class="ef-btn" type="submit">Importa</button>
</form>
@endsection
