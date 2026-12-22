@extends('layouts.area')
@section('title', 'Area manager: '.$head->user->name)
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $current = end($ytd['months']);
@endphp
@section('content')
<p><a class="ef-link" href="{{ route('manager.area-head-plan', ['mese' => $until->format('Y-m')]) }}">← Compensi capoarea</a></p>
<h1>{{ $head->user->name }}</h1>
<p class="ef-muted">Produttività e compensi del capoarea dal 1° gennaio a {{ $until->translatedFormat('F Y') }}. Regime di fatturazione: {{ \App\Models\AreaHead::BILLING_REGIMES[$head->billing_regime] ?? 'da indicare' }}.</p>

<div class="ef-cols3 ef-block">
    <div class="ef-card"><div class="ef-label">Guadagnato dal 1° gennaio</div><p class="ef-kpi ef-kpi--good">{{ $eur($ytd['total']) }}</p></div>
    <div class="ef-card"><div class="ef-label">{{ ucfirst($until->translatedFormat('F')) }}</div><p class="ef-kpi">{{ $eur($current['total']) }}</p></div>
    <div class="ef-card"><div class="ef-label">Perde se non raggiunge il target</div><p class="ef-kpi ef-kpi--risk">{{ $eur($current['missed']) }}</p></div>
</div>

<h3 class="ef-block">Mese per mese</h3>
<div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Mese</th><th>Dealer produttivi</th><th>SIM</th><th>Luce e gas</th><th>Fibra</th><th>Compensi</th></tr></thead>
    <tbody>
    @foreach ($ytd['months'] as $res)
        <tr>
            <td>{{ ucfirst($res['month']->translatedFormat('F')) }}</td>
            @foreach (\App\Models\Target::AGENT_METRICS as $m)
                <td>{{ $res['done'][$m] }} / {{ $res['target'][$m] ?? '—' }}</td>
            @endforeach
            <td>@if ($res['plan_name']) {{ $eur($res['total']) }} <a class="ef-link" href="{{ route('invites.area-head', [$head, $res['month']->format('Y-m')]) }}">invito</a> @else <span class="ef-muted">nessun piano</span> @endif</td>
        </tr>
    @endforeach
    </tbody>
</table></div>

<h3 class="ef-block">Dettaglio di {{ $until->translatedFormat('F Y') }}</h3>
<div class="ef-card">@include('partials.agent-month', ['res' => $current, 'agent' => null, 'head' => $head, 'areaHead' => true, 'missingTargets' => $missing])</div>
@endsection
