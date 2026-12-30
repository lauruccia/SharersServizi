@extends('layouts.area')
@section('title', 'Area manager: piano compensi del Master')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $bands = \App\Services\MasterPlan::BANDS;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $monthLabel = fn (string $ym) => ucfirst(\Illuminate\Support\Carbon::createFromFormat('Y-m-d', $ym.'-01')->translatedFormat('F Y'));
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<p><a class="ef-link" href="{{ route('manager.master-earnings') }}">← Guadagni del Master</a></p>
<div class="ef-dash__head">
    <div>
        <div class="cr-head">
            <h1>Piano compensi del Master</h1>
            <x-page-help>Quanto Optima riconosce a Effepi (Master, canale negozio) per ogni pezzo della rete. Tre fasce secondo il raggiungimento del target totale del Master del mese, applicate a tutti i pezzi della linea. Ogni versione vale dal mese indicato: i mesi precedenti restano calcolati con la versione di allora.</x-page-help>
        </div>
    </div>
</div>

@if (count($versions) > 1 || ($versions[0]['updated_at'] ?? null))
<div class="ef-card ef-block">
    <h3>Versioni</h3>
    <ul>
        @foreach ($versions as $v)
            <li><a class="ef-link" href="{{ route('manager.master-plan', ['dal' => $v['valid_from']]) }}">Dal {{ $monthLabel($v['valid_from']) }}</a>@if ($v['note']) · {{ $v['note'] }}@endif @if ($v['updated_at']) <span class="ef-muted">(salvata il {{ \Illuminate\Support\Carbon::parse($v['updated_at'])->format('d/m/Y H:i') }})</span>@endif</li>
        @endforeach
    </ul>
</div>
@endif

<form method="post" action="{{ route('manager.master-plan.update') }}">@csrf
    <div class="ef-card ef-block">
        <div class="ef-cols3">
            <div class="ef-field"><label for="valid_from">Vale dal mese</label><input class="ef-input" id="valid_from" type="month" name="valid_from" value="{{ old('valid_from', $plan['valid_from']) }}" required></div>
            <div class="ef-field"><label for="th-base">Fascia "Target 100%" da (% del target)</label><input class="ef-input" id="th-base" type="number" step="0.01" min="0" name="thresholds[base]" value="{{ old('thresholds.base', $num($plan['thresholds']['base'])) }}" required></div>
            <div class="ef-field"><label for="th-top">Fascia "Target 135%" da (% del target)</label><input class="ef-input" id="th-top" type="number" step="0.01" min="0" name="thresholds[top]" value="{{ old('thresholds.top', $num($plan['thresholds']['top'])) }}" required></div>
        </div>
        <p class="ef-muted">Salvando con un mese che ha già una versione, quella versione viene sostituita; con un mese nuovo se ne crea una nuova.</p>
    </div>

    <h3 class="ef-block">€ a pezzo per fascia</h3>
    <div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Voce</th><th>Si misura sul target</th>@foreach ($bands as $l)<th>{{ $l }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach (\App\Services\MasterPlan::ITEMS as $k => [$label, $line])
            <tr>
                <td><strong>{{ $label }}</strong></td>
                <td>{{ \App\Models\Target::METRICS[$line] }}</td>
                @foreach (array_keys($bands) as $i => $b)
                    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="rates[{{ $k }}][{{ $i }}]" value="{{ old("rates.$k.$i", $num($plan['rates'][$k][$i])) }}" aria-label="{{ $label }}, {{ $bands[$b] }}" required></td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>

    <div class="ef-card ef-block">
        <h3>Ipotesi per le stime</h3>
        <div class="ef-cols4">
            <div class="ef-field"><label for="import_rate">Pratiche inserite che diventano importate (%)</label><input class="ef-input" id="import_rate" type="number" step="0.01" min="0" max="100" name="import_rate" value="{{ old('import_rate', $num($plan['import_rate'])) }}" required></div>
            <div class="ef-field"><label for="sim_na_share">SIM nuova attivazione sul totale (%)</label><input class="ef-input" id="sim_na_share" type="number" step="0.01" min="0" max="100" name="sim_na_share" value="{{ old('sim_na_share', $num($plan['sim_na_share'])) }}" required></div>
            <div class="ef-field"><label for="sim_695_share">SIM 6,95 sul totale (%)</label><input class="ef-input" id="sim_695_share" type="number" step="0.01" min="0" max="100" name="sim_695_share" value="{{ old('sim_695_share', $num($plan['sim_695_share'])) }}" required></div>
            <div class="ef-field"><label for="churn_min">Target churn minimo (%)</label><input class="ef-input" id="churn_min" type="number" step="0.01" min="0" max="100" name="churn_min" value="{{ old('churn_min', $num($plan['churn_min'])) }}"></div>
        </div>
        <p class="ef-muted">Le pratiche "in lavorazione" entrano nel previsto con questa percentuale. Le quote SIM servono solo a stimare quanto vale il target quando non ci sono ancora pezzi. Il churn è riportato dal piano ma per ora non cambia il calcolo.</p>
        <div class="ef-cols2">
            <div class="ef-field"><label for="sim_695_codes">Codici offerta delle SIM a 6,95 (separati da virgola)</label><input class="ef-input" id="sim_695_codes" name="sim_695_codes" value="{{ old('sim_695_codes', implode(', ', $plan['sim_695_codes'])) }}"></div>
            <div class="ef-field"><label for="note">Nota</label><input class="ef-input" id="note" name="note" maxlength="500" value="{{ old('note', $plan['note']) }}" placeholder="Es. piano Optima Master negozio 2027"></div>
        </div>
    </div>

    <button class="ef-btn" type="submit">Salva il piano del Master</button>
</form>

@if (($plan['updated_at'] ?? null) && count($versions) > 1)
<form class="ef-block" method="post" action="{{ route('manager.master-plan.destroy') }}" data-confirm="Eliminare la versione del piano che parte da {{ $monthLabel($plan['valid_from']) }}?">@csrf
    <input type="hidden" name="valid_from" value="{{ $plan['valid_from'] }}">
    <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina la versione dal {{ $monthLabel($plan['valid_from']) }}</button>
</form>
@endif
@endsection
