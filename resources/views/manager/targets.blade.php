@extends('layouts.area')
@section('title', 'Area manager: target')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $labels = \App\Models\Target::METRICS;
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<div class="ef-dash__head">
    <div>
        <div class="cr-head">
            <h1>Target di {{ $month->translatedFormat('F Y') }}</h1>
            <x-page-help>Il target totale del Master serve per "fatturato perso" e per l'avanzamento in Panoramica. Il target di ogni agente e di ogni capoarea decide la fascia delle sue provvigioni, il bonus del mese e il premio trimestrale. Lascia vuoto ciò che non è assegnato.</x-page-help>
        </div>
    </div>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.targets', ['mese' => $prev]) }}">← Mese prima</a>
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.targets', ['mese' => $next]) }}">Mese dopo →</a>
    </div>
</div>

@if ($previousMonthHasTargets)
<form class="ef-block" method="post" action="{{ route('manager.targets.copy') }}">@csrf
    <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
    <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Copia i target del mese precedente dove mancano</button>
</form>
@endif

<form method="post" action="{{ route('manager.targets.update') }}">@csrf
    <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">

    <div class="ef-card ef-block">
        <h3>Target totale del Master</h3>
        <div class="ef-cols4">
            @foreach (\App\Models\Target::MASTER_METRICS as $m)
                <div class="ef-field"><label for="master-{{ $m }}">{{ $labels[$m] }}</label>
                    <input class="ef-input" id="master-{{ $m }}" type="number" min="0" name="master[{{ $m }}]" value="{{ old("master.$m", $master?->$m) }}"></div>
            @endforeach
        </div>
    </div>

    @if ($areaHeads->isNotEmpty())
    <h3 class="ef-block">Target dei capoarea</h3>
    <p class="ef-muted">Vuoto = somma dei target dei suoi agenti (il numero in grigio). Compila solo per dare al capoarea un target diverso.</p>
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Capoarea</th>@foreach (\App\Models\Target::AGENT_METRICS as $m)<th>{{ $labels[$m] }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($areaHeads as $head)
            @php($t = $areaHeadTargets->get($head->id))
            <tr>
                <td><strong>{{ $head->user->name }}</strong></td>
                @foreach (\App\Models\Target::AGENT_METRICS as $m)
                    <td><input class="ef-input ef-input--num" type="number" min="0" name="area_heads[{{ $head->id }}][{{ $m }}]" value="{{ old("area_heads.{$head->id}.$m", $t?->$m) }}" placeholder="{{ $areaHeadSums[$head->id][$m] ?? '' }}" aria-label="{{ $labels[$m] }} di {{ $head->user->name }}"></td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif

    <h3 class="ef-block">Target degli agenti</h3>
    @if ($agents->isEmpty())
        <div class="ef-empty">Ancora nessun agente: creali da <a class="ef-link" href="{{ route('manager.network', 'agenti') }}">Rete</a>.</div>
    @else
    @include('partials.quick-filter', ['target' => '#qf-target-agenti', 'count' => $agents->count(), 'what' => 'agenti', 'placeholder' => 'Cerca un agente'])
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards" id="qf-target-agenti">
        <thead><tr><th>Agente</th>@foreach (\App\Models\Target::AGENT_METRICS as $m)<th>{{ $labels[$m] }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($agents as $agent)
            @php($t = $agentTargets->get($agent->id))
            <tr>
                <td><strong>{{ $agent->user->name }}</strong></td>
                @foreach (\App\Models\Target::AGENT_METRICS as $m)
                    <td><input class="ef-input ef-input--num" type="number" min="0" name="agents[{{ $agent->id }}][{{ $m }}]" value="{{ old("agents.{$agent->id}.$m", $t?->$m) }}" aria-label="{{ $labels[$m] }} di {{ $agent->user->name }}"></td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
    <p class="ef-muted">Dealer produttivi: dealer con almeno un'attivazione (SIM, luce, gas o fibra) nel mese. Regola provvisoria, in attesa della conferma del cliente.</p>
    <button class="ef-btn" type="submit">Salva i target</button>
</form>
@endsection
