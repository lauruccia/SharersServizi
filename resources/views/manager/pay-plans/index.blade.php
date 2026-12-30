@extends('layouts.area')
@section('title', 'Area manager: piani compensi')
@section('nav')@include('partials.manager-nav')@endsection

@php($kinds = \App\Models\PayPlan::KINDS)
@section('content')
@include('manager.partials.plans-tabs')
<div class="ef-dash__head">
    <div>
        <div class="cr-head">
            <h1>Piani compensi {{ mb_strtolower($kinds[$kind]) }}</h1>
            <x-page-help>Componi il piano come vuoi: operatore, voci (SIM, energia, gas, fibra, MNP, bonus…), scaglioni e regole di conteggio. Poi abilitalo e scegli a chi si applica.</x-page-help>
        </div>
    </div>
    <div class="ef-actions">
        <a class="ef-btn" href="{{ route('manager.pay-plans.create', ['tipo' => $kind]) }}">+ Nuovo piano {{ mb_strtolower($kinds[$kind]) }}</a>
    </div>
</div>

<nav class="ef-tabs" aria-label="Tipo di piano">
    @foreach ($kinds as $k => $l)
        <a class="ef-tab" href="{{ route('manager.pay-plans', ['tipo' => $k]) }}" @if ($kind === $k) aria-current="page" @endif>Piani {{ mb_strtolower($l) }}</a>
    @endforeach
</nav>

<details class="ef-card ef-block">
    <summary><strong>Se più piani valgono per la stessa persona</strong></summary>
    <p>Per ogni operatore vale <strong>un piano principale</strong>: quello assegnato nel modo più mirato (dealer, poi agente, capoarea, area, regione, tutti). A parità vince quello che parte dal mese più recente. I piani segnati <strong>aggiuntivi</strong> si sommano sopra al principale (es. un premio extra solo per alcuni dealer). I piani disabilitati o fuori dal periodo di validità non contano.</p>
</details>

@if ($plans->isEmpty())
    <div class="ef-empty">Ancora nessun piano.</div>
@else
<div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Piano</th>@if ($kind === 'dealer')<th>Operatore</th>@endif<th>Periodo</th><th>Voci</th><th>Si applica a</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    @foreach ($plans as $p)
        <tr>
            <td><strong>{{ $p->name }}</strong>@if ($p->additive) <span class="ef-badge">aggiuntivo</span>@endif @if ($p->note)<br><span class="ef-muted">{{ $p->note }}</span>@endif</td>
            @if ($kind === 'dealer')<td>{{ $p->operatorName() }}</td>@endif
            <td>{{ $p->periodLabel() }}</td>
            <td>{{ $p->items->pluck('label')->join(', ') }}</td>
            <td>{{ $p->assignments->map->label()->join(', ') }}</td>
            <td>
                <form method="post" action="{{ route('manager.pay-plans.toggle', $p) }}">@csrf
                    <button class="ef-btn ef-btn--small {{ $p->active ? '' : 'ef-btn--ghost' }}" type="submit" title="Clic per {{ $p->active ? 'disabilitare' : 'abilitare' }}">{{ $p->active ? 'Abilitato' : 'Disabilitato' }}</button>
                </form>
            </td>
            <td class="ef-actions">
                <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.pay-plans.edit', $p) }}">Modifica</a>
                <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.pay-plans.create', ['copia' => $p->id]) }}">Duplica</a>
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif

@if ($kind === 'dealer')
<p class="ef-muted">Gli operatori diversi da Optima e i loro file dei contratti si gestiscono in <a class="ef-link" href="{{ route('manager.compensation-operators') }}">Contratti altri operatori</a>. Per cambiare gli importi solo dai mesi futuri, duplica il piano e metti il nuovo mese di inizio: il vecchio resta per lo storico (puoi chiuderlo con un mese di fine).</p>
@elseif ($kind === 'area_head')
<p class="ef-muted">I compensi del mese di ogni capoarea sono in <a class="ef-link" href="{{ route('manager.area-head-plan') }}">Compensi capoarea</a>; i target in <a class="ef-link" href="{{ route('manager.targets') }}">Target</a>.</p>
@else
<p class="ef-muted">I compensi del mese di ogni agente sono in <a class="ef-link" href="{{ route('manager.agent-plan') }}">Compensi agenti</a>; i target in <a class="ef-link" href="{{ route('manager.targets') }}">Target</a>.</p>
@endif
@endsection
