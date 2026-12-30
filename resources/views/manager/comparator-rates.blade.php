@extends('layouts.area')
@section('title', 'Area manager: prezzi del comparatore')
@push('styles')<link rel="stylesheet" href="{{ asset('css/comparatore.css') }}?v={{ filemtime(public_path('css/comparatore.css')) }}">@endpush
@section('nav')@include('partials.manager-nav')@endsection

@php
    $R = \App\Services\ComparatorRates::class;
    $v = $rates['values'];
@endphp

@section('content')
<div class="cr-head">
    <h1>Prezzi del comparatore bollette</h1>
    @include('comparator.tabs')
</div>
<p class="ef-muted">Quello che salvi qui vale da subito nel comparatore di dealer e agenti. I confronti già salvati restano con i prezzi di allora.@if ($rates['updated_at']) Ultima modifica: {{ \Illuminate\Support\Carbon::parse($rates['updated_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}.@endif</p>

@if ($outdated)
    <div class="ef-alert ef-alert--warn"><strong>Manca il PUN o il PSV di {{ $R::monthLabel(now()->startOfMonth()->subMonth()->format('Y-m')) }}.</strong> Finché non lo inserisci, il comparatore propone i mesi precedenti.</div>
@endif

<form class="ef-card ef-block" method="post" action="{{ route('manager.comparator.indexes') }}" data-once>@csrf
    <h2 class="ef-h2-small">PUN e PSV, mese per mese</h2>
    <p class="ef-muted">PUN in €/kWh e PSV in €/Smc. Se trovi il PUN in €/MWh dividilo per 1000: 248,85 diventa 0,24885. Lascia vuoto un mese che non ha ancora il dato.</p>
    <div class="ef-table-wrap"><table class="ef-table bc-rates">
        <thead><tr><th>Mese</th><th>PUN (€/kWh)</th><th>PSV (€/Smc)</th></tr></thead>
        <tbody>
        @foreach ($months as $m)
            <tr>
                <td>{{ ucfirst($R::monthLabel($m)) }}</td>
                @foreach (array_keys($R::INDEXES) as $key)
                    <td><input class="ef-input ef-input--num" type="text" inputmode="decimal" name="{{ $key }}[{{ $m }}]" value="{{ old("$key.$m", isset($rates[$key][$m]) ? $R::plain($rates[$key][$m]) : '') }}" autocomplete="off" aria-label="{{ strtoupper($key) }} {{ $R::monthLabel($m) }}"></td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <button class="ef-btn" type="submit" style="margin-top:16px">Salva PUN e PSV</button>
</form>

<form class="ef-card ef-block" method="post" action="{{ route('manager.comparator.values') }}" data-once>@csrf
    <h2 class="ef-h2-small">Tariffe delle offerte</h2>
    <p class="ef-muted">Da cambiare solo quando cambiano le offerte. Importi IVA esclusa.</p>
    <div class="ef-field" style="max-width:260px"><label for="valid_from">Offerta valida dal</label><input class="ef-input" id="valid_from" type="date" name="valid_from" value="{{ old('valid_from', $rates['valid_from']) }}" required></div>
    @foreach ($R::FIELDS as $group => $fields)
        <fieldset class="ef-fieldset"><legend>{{ $group }}</legend>
            <div class="ef-cols3">
                @foreach ($fields as $key => [$label, $unit])
                    <div class="ef-field"><label for="v-{{ $key }}">{{ $label }} <span class="ef-muted">({{ $unit }})</span></label>
                        <input class="ef-input" id="v-{{ $key }}" type="text" inputmode="decimal" name="values[{{ $key }}]" value="{{ old("values.$key", $R::plain($v[$key])) }}" autocomplete="off" required></div>
                @endforeach
            </div>
        </fieldset>
    @endforeach
    <button class="ef-btn" type="submit">Salva le tariffe</button>
</form>
@endsection
