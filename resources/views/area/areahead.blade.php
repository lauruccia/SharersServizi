@extends('layouts.area')
@section('title', 'Area capoarea')

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $idle = $dealers->filter(fn ($d) => $d->canOrder() && ! $lines->has($d->id));
@endphp

@section('content')
@include('partials.area-hello', ['name' => auth()->user()->name, 'note' => 'Vedi i tuoi agenti, i loro dealer e i loro ordini, in sola lettura.'])

<div class="ef-cols4 ef-block">
    <a class="ef-card ef-card--link" href="{{ route('production.index', ['group' => 'agent']) }}">
        <div class="ef-label">Compensi dei dealer a {{ now()->isoFormat('MMMM') }}</div>
        <p class="ef-kpi ef-kpi--good">{{ $eur($totals['earnings']['total']) }}</p>
        <div class="ef-muted">vedi la produzione per agente →</div>
    </a>
    <div class="ef-card">
        <div class="ef-label">Attivazioni del mese</div>
        <p class="ef-kpi">{{ $totals['derived']['activations'] }}</p>
        <div class="ef-muted">oggi {{ $todayTotals['derived']['activations'] }} · {{ $totals['derived']['mnp'] }} in portabilità</div>
    </div>
    <div class="ef-card">
        <div class="ef-label">Agenti · dealer</div>
        <p class="ef-kpi">{{ $agents->count() }} · {{ $dealers->count() }}</p>
        <div class="ef-muted">{{ $totals['dealers'] }} dealer con contratti nel mese</div>
    </div>
    <a class="ef-card ef-card--link" href="#dealer">
        <div class="ef-label">Dealer fermi questo mese</div>
        <p class="ef-kpi @if ($idle->isNotEmpty()) ef-kpi--risk @endif">{{ $idle->count() }}</p>
        <div class="ef-muted">attivi ma senza contratti</div>
    </a>
</div>
<p class="ef-actions"><a class="ef-btn ef-btn--ghost ef-btn--small" href="{{ route('orders.index') }}">Ordini dei tuoi agenti ({{ $ordersCount }})</a></p>

<div class="ef-block">
<h2 class="ef-h2-small">I tuoi agenti, per attivazioni del mese</h2>
@if ($agents->isEmpty())
    <div class="ef-empty">Nessun agente assegnato a te: lo assegna il back office.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Agente</th><th>Zona</th><th>Dealer</th><th>Attivazioni</th><th>SIM · luce e gas · fibra</th><th>Compensi dealer</th></tr></thead>
    <tbody>
    @foreach ($agents as $agent)
        @php($t = $byAgent->get($agent->id))
        <tr>
            <td data-label="Agente"><strong>{{ $agent->user->name }}</strong><br><span class="ef-muted">{{ $agent->user->email }}</span></td>
            <td data-label="Zona">{{ $agent->region }}<br><span class="ef-muted">{{ $agent->zones }}</span></td>
            <td data-label="Dealer">{{ $agent->dealers_count }}</td>
            <td data-label="Attivazioni"><strong>{{ $t['derived']['activations'] ?? 0 }}</strong></td>
            <td data-label="SIM · luce e gas · fibra">{{ $t['metrics']['sim'] ?? 0 }} · {{ $t['derived']['luce_gas'] ?? 0 }} · {{ $t['metrics']['fibra'] ?? 0 }}</td>
            <td data-label="Compensi dealer">{{ $eur($t['earnings']['total'] ?? 0) }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
</div>

<div class="ef-block" id="compensi-agenti">
<h2 class="ef-h2-small">Compensi dei tuoi agenti</h2>
@if ($agents->isEmpty())
    <div class="ef-empty">Nessun agente assegnato.</div>
@else
<div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Agente</th><th>{{ ucfirst(now()->translatedFormat('F')) }} (imponibile)</th><th>Dal 1° gennaio</th><th>Perde se non raggiunge il target</th><th>Regime</th><th></th></tr></thead>
    <tbody>
    @foreach ($agents as $a)
        @php($ae = $agentEarnings[$a->id])
        <tr>
            <td><strong>{{ $a->user->name }}</strong></td>
            <td>{{ $eur($ae['month']['total']) }}</td>
            <td>{{ $eur($ae['ytd']) }}</td>
            <td>{{ $ae['month']['missed'] ? $eur($ae['month']['missed']) : '—' }}</td>
            <td>{{ \App\Models\Agent::BILLING_REGIMES[$a->billing_regime] ?? 'da indicare' }}</td>
            <td><details class="ef-details"><summary>Dettaglio</summary>@include('partials.agent-month', ['res' => $ae['month'], 'agent' => $a])</details></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
</div>

<div class="ef-block" id="dealer">
@include('partials.closest-tiers', ['closest' => $closest])

<h2 class="ef-h2-small">Dealer</h2>
@if ($dealers->isEmpty())
    <div class="ef-empty">Ancora nessun dealer sotto i tuoi agenti.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Negozio</th><th>Zona</th><th>Agente</th><th>Attivazioni mese</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    @foreach ($dealers->sortByDesc(fn ($d) => $lines->get($d->id)['derived']['activations'] ?? -1) as $dealer)
        @php($l = $lines->get($dealer->id))
        <tr>
            <td data-label="Negozio"><strong>{{ $dealer->business_name }}</strong><br><span class="ef-muted">{{ $dealer->contact_name }}</span></td>
            <td data-label="Zona">{{ $dealer->region }}<br><span class="ef-muted">{{ $dealer->municipality }}</span></td>
            <td data-label="Agente">{{ $dealer->agent?->user->name }}</td>
            <td data-label="Attivazioni mese"><strong>{{ $l['derived']['activations'] ?? 0 }}</strong></td>
            <td data-label="Stato">
                @if ($dealer->registryState() === 'completa')
                    @if ($l)<span class="ef-badge ef-badge--ok">attivo</span>@else<span class="ef-badge ef-badge--warn">fermo</span>@endif
                @elseif ($dealer->registryState() === 'in_verifica')<span class="ef-badge">in verifica</span>
                @else<span class="ef-badge ef-badge--warn">anagrafica da completare</span>@endif
            </td>
            <td class="ef-td-actions"><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('production.dealer', $dealer) }}">Dettaglio</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
</div>
@endsection
