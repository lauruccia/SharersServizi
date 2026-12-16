@extends('layouts.area')
@section('title', 'Colonne del file: '.$operator->name)
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<p><a class="ef-link" href="{{ route('manager.compensation-operators.show', $operator) }}">← {{ $operator->name }}</a></p>
<h1>Quali colonne usare?</h1>
<p class="ef-muted">File: {{ $pending['name'] }}. Scegli la colonna giusta per ogni dato. Dealer e data di stipula servono sempre; per il prodotto scegli la colonna oppure indica che tutto il file è di un solo prodotto.</p>
@error('map')<div class="ef-alert ef-alert--warn">{{ $message }}</div>@enderror
<form class="ef-card" method="post" action="{{ route('manager.compensation-operators.import', $operator) }}">@csrf
    <div class="ef-cols3">
        @foreach ($fields as $key => $label)
            @php($current = old("map.$key", $saved[$key] ?? null))
            <div class="ef-field"><label for="map-{{ $key }}">{{ $label }}@if (in_array($key, ['dealer', 'signed_at'], true)) *@endif</label>
                <select class="ef-input" id="map-{{ $key }}" name="map[{{ $key }}]">
                    <option value="">— non presente —</option>
                    @foreach ($pending['headers'] as $i => $h)<option value="{{ $i }}" @selected($current !== null && (int) $current === $i)>{{ $h !== '' ? $h : 'Colonna '.($i + 1) }}</option>@endforeach
                </select>
                @error("map.$key")<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror
            </div>
        @endforeach
        <div class="ef-field"><label for="product_fixed">Tutto il file è di un solo prodotto</label>
            <select class="ef-input" id="product_fixed" name="product_fixed"><option value="">— no, uso la colonna —</option>
                @foreach (\App\Models\CompensationOperator::PRODUCTS as $k => $label)<option value="{{ $k }}" @selected(old('product_fixed', $saved['product_fixed'] ?? null) === $k)>{{ $label }}</option>@endforeach
            </select></div>
    </div>
    <p class="ef-muted">Il prodotto si riconosce dal testo della colonna: "luce"/"energia" → Luce, "gas" → Gas, "fibra"/"adsl"/"ftth" → Fibra, "sim"/"mobile" → SIM, il resto → Altro.</p>
    <button class="ef-btn" type="submit">Importa</button>
</form>
@endsection
