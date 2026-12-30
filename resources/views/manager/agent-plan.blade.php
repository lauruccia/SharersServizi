@extends('layouts.area')
@section('title', 'Area manager: compensi agenti')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<div class="ef-dash__head">
    <div>
        <div class="cr-head">
            <h1>Compensi agenti · {{ $month->translatedFormat('F Y') }}</h1>
            <x-page-help>Fisso, provvigioni a pezzo secondo la fascia di raggiungimento del target, bonus del mese e premio trimestrale. I pezzi sono le attivazioni dei dealer di ogni agente (ReportDealer). I target si assegnano da <a class="ef-link" href="{{ route('manager.targets', ['mese' => $month->format('Y-m')]) }}">Target</a>.</x-page-help>
        </div>
    </div>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.agent-plan', ['mese' => $prev]) }}">← Mese prima</a>
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.agent-plan', ['mese' => $next]) }}">Mese dopo →</a>
    </div>
</div>

@if ($rows->isEmpty())
    <div class="ef-empty">Ancora nessun agente.</div>
@else
<div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Agente</th><th>Dealer produttivi</th><th>SIM</th><th>Luce e gas</th><th>Fibra</th><th>Provvigioni</th><th>Bonus</th><th>Totale</th><th>Perde se non raggiunge</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @php($res = $r['res'])
        <tr>
            <td><a class="ef-link" href="{{ route('manager.agent-plan.show', ['agent' => $r['agent']->id, 'mese' => $month->format('Y-m')]) }}"><strong>{{ $r['agent']->user->name }}</strong></a> @if ($res['plan_name'] ?? '')<br><span class="ef-muted">{{ $res['plan_name'] }}</span> @endif</td>
            @foreach (\App\Models\Target::AGENT_METRICS as $m)
                <td>{{ $res['done'][$m] }} / {{ $res['target'][$m] ?? '—' }}@if ($res['percent'][$m] !== null) <span class="ef-muted">({{ number_format($res['percent'][$m], 0, ',', '.') }}%)</span>@endif</td>
            @endforeach
            <td>{{ $eur(array_sum($res['commissions']) + array_sum(array_column($res['extra_plans'] ?? [], 'cents'))) }}</td>
            <td>{{ $res['bonus'] + $res['quarterly'] ? $eur($res['bonus'] + $res['quarterly']) : '—' }}</td>
            <td><strong>{{ $eur($res['total']) }}</strong></td>
            <td>@if ($res['missed'])<span class="ef-risk">{{ $eur($res['missed']) }}</span>@else — @endif</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif

<p class="ef-muted">Fisso, fasce, bonus e premi si impostano nei <a class="ef-link" href="{{ route('manager.pay-plans', ['tipo' => 'agent']) }}">piani compensi agenti</a>: puoi averne uno per tutti e altri per capoarea, regioni o singoli agenti.</p>
@endsection
