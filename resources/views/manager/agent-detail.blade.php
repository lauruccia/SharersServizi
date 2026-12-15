@extends('layouts.area')
@section('title', 'Area manager: '.$agent->user->name)
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $current = end($ytd['months']);
@endphp
@section('content')
<p><a class="ef-link" href="{{ route('manager.agent-plan', ['mese' => $until->format('Y-m')]) }}">← Compensi agenti</a></p>
<h1>{{ $agent->user->name }}</h1>
<p class="ef-muted">Produttività e compensi dal 1° gennaio a {{ $until->translatedFormat('F Y') }}. Regime di fatturazione: {{ \App\Models\Agent::BILLING_REGIMES[$agent->billing_regime] ?? 'da indicare' }}.</p>

<div class="ef-cols3 ef-block">
    <div class="ef-card"><div class="ef-label">Guadagnato dal 1° gennaio</div><p class="ef-kpi ef-kpi--good">{{ $eur($ytd['total']) }}</p></div>
    <div class="ef-card"><div class="ef-label">{{ ucfirst($until->translatedFormat('F')) }}</div><p class="ef-kpi">{{ $eur($current['total']) }}</p></div>
    <div class="ef-card"><div class="ef-label">Perde se non raggiunge il target</div><p class="ef-kpi ef-kpi--risk">{{ $eur($current['missed']) }}</p></div>
</div>

<h3 class="ef-block">Mese per mese</h3>
<div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Mese</th><th>Dealer produttivi</th><th>SIM</th><th>Luce e gas</th><th>Fibra</th><th>Crescita pezzi</th><th>Compensi</th></tr></thead>
    <tbody>
    @php($prevPieces = null)
    @foreach ($ytd['months'] as $key => $res)
        @php($pieces = $res['done']['sim'] + $res['done']['luce_gas'] + $res['done']['fibra'])
        <tr>
            <td>{{ ucfirst($res['month']->translatedFormat('F')) }}</td>
            @foreach (\App\Models\Target::AGENT_METRICS as $m)
                <td>{{ $res['done'][$m] }} / {{ $res['target'][$m] ?? '—' }}</td>
            @endforeach
            <td>@if ($prevPieces)<span class="{{ $pieces >= $prevPieces ? 'ef-good' : 'ef-risk' }}">{{ $pieces >= $prevPieces ? '+' : '' }}{{ number_format(($pieces - $prevPieces) / $prevPieces * 100, 0, ',', '.') }}%</span>@else — @endif</td>
            <td>{{ $eur($res['total']) }} <a class="ef-link" href="{{ route('invites.agent', [$agent, $res['month']->format('Y-m')]) }}">invito</a></td>
        </tr>
        @php($prevPieces = $pieces)
    @endforeach
    </tbody>
</table></div>

<h3 class="ef-block">Dettaglio di {{ $until->translatedFormat('F Y') }}</h3>
<div class="ef-card">@include('partials.agent-month', ['res' => $current, 'agent' => $agent])</div>
@endsection
