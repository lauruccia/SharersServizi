@extends('layouts.area')
@section('title', 'Area capoarea')

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $idle = $dealers->filter(fn ($d) => $d->canOrder() && ! $lines->has($d->id));
@endphp

@section('content')
@php
    $month = now()->translatedFormat('F');
    $incomplete = $dealers->filter(fn ($d) => $d->registryState() === 'da_completare');
    $atRisk = $agents->filter(fn ($a) => ($agentEarnings[$a->id]['month']['missed'] ?? 0) > 0);
    $topAgents = $agents->take(5);
    $maxAct = max(1, (int) $topAgents->map(fn ($a) => $byAgent->get($a->id)['derived']['activations'] ?? 0)->max());
@endphp
@include('partials.cr-welcome', [
    'eyebrow' => 'Capoarea · La tua struttura',
    'name' => auth()->user()->name,
    'note' => 'Vedi i tuoi agenti, i loro dealer e i loro ordini, e puoi ordinare per i dealer.',
    'actions' => [['Ordina per un dealer', route('orders.shop'), null, false], ['Ordini dei tuoi agenti ('.$ordersCount.')', route('orders.index'), 'ghost', false], ['Comparatore bollette', route('tools.comparatore'), 'ghost', false]],
])

@include('partials.promo-strip')

<div class="cr-kpis cr-kpis--5">
    <a class="cr-kpi cr-kpi--accent" href="#miei-compensi">
        <small>I tuoi compensi a {{ $month }}</small>
        <strong class="is-good">{{ $eur($myMonth['total']) }}</strong>
        <em>dal 1° gennaio {{ $eur($myYtd) }}</em>
    </a>
    <a class="cr-kpi" href="{{ route('production.index', ['group' => 'agent']) }}">
        <small>Compensi dei dealer a {{ $month }}</small>
        <strong>{{ $eur($totals['earnings']['total']) }}</strong>
        <em>vedi la produzione per agente →</em>
    </a>
    <div class="cr-kpi">
        <small>Attivazioni del mese</small>
        <strong>{{ $totals['derived']['activations'] }}</strong>
        <em>oggi {{ $todayTotals['derived']['activations'] }} · {{ $totals['derived']['mnp'] }} in portabilità</em>
    </div>
    <div class="cr-kpi">
        <small>Agenti · dealer</small>
        <strong>{{ $agents->count() }} · {{ $dealers->count() }}</strong>
        <em>{{ $totals['dealers'] }} dealer con contratti nel mese</em>
    </div>
    <a class="cr-kpi" href="#dealer">
        <small>Dealer fermi questo mese</small>
        <strong @if ($idle->isNotEmpty()) class="is-risk" @endif>{{ $idle->count() }}</strong>
        <em>attivi ma senza contratti</em>
    </a>
</div>

<div class="cr-cols">
    <section class="cr-panel" aria-labelledby="andamento">
        <div class="cr-panel__head"><h2 id="andamento">Andamento della rete: agenti per attivazioni</h2><a href="#agenti">Tutti →</a></div>
        @forelse ($topAgents as $agent)
            @php($act = (int) ($byAgent->get($agent->id)['derived']['activations'] ?? 0))
            <div class="cr-row">
                <b>{{ $agent->user->name }}<small>{{ $agent->dealers_count }} dealer</small></b>
                <div class="cr-track" role="img" aria-label="{{ $act }} attivazioni"><i style="--w:{{ round($act / $maxAct * 100) }}%"></i></div>
                <b>{{ $act }}</b>
            </div>
        @empty
            <p class="cr-note">Nessun agente assegnato a te: lo assegna il back office.</p>
        @endforelse
        <p class="cr-note">La barra confronta ogni agente con il primo della classifica del mese.</p>
    </section>
    <section class="cr-panel" aria-labelledby="prossimo-passo">
        <h2 id="prossimo-passo">Il prossimo passo</h2>
        @if ($newInvite = \App\Models\BillingInviteSend::unread($areaHead))
            <a class="cr-notice cr-notice--ok" href="{{ route('billing-invites.show', $newInvite) }}"><b>Nuovo invito a fatturare: {{ $newInvite->month->translatedFormat('F Y') }}</b>Imponibile {{ $eur($newInvite->taxable_cents) }}, netto {{ $eur($newInvite->net_cents) }}.<br><span class="cr-go">Apri l'invito →</span></a>
        @endif
        @if ($idle->isNotEmpty())
            <a class="cr-notice cr-notice--warn" href="#dealer"><b>Dealer da ricontattare: {{ $idle->count() }}</b>Attivi ma senza contratti a {{ $month }}.<br><span class="cr-go">Vedi i dealer →</span></a>
        @endif
        @if ($incomplete->isNotEmpty())
            <a class="cr-notice" href="#dealer"><b>Anagrafiche da completare: {{ $incomplete->count() }}</b>Finché mancano, quei dealer non possono ordinare.<br><span class="cr-go">Vedi i dealer →</span></a>
        @endif
        @if ($atRisk->isNotEmpty())
            <a class="cr-notice" href="#compensi-agenti"><b>Agenti sotto obiettivo: {{ $atRisk->count() }}</b>Perdono parte dei compensi se non raggiungono il target del mese.<br><span class="cr-go">Compensi dei tuoi agenti →</span></a>
        @endif
        @if ($idle->isEmpty() && $incomplete->isEmpty() && $atRisk->isEmpty())
            <div class="cr-notice cr-notice--ok"><b>Tutto in ordine</b>Nessun dealer fermo e nessuna anagrafica da completare.</div>
        @endif
    </section>
</div>

<div class="ef-block" id="miei-compensi">
<h2 class="ef-h2-small">I tuoi compensi di {{ now()->translatedFormat('F Y') }}</h2>
<div class="ef-card">@include('partials.agent-month', ['res' => $myMonth, 'agent' => null, 'head' => $areaHead, 'areaHead' => true])</div>
</div>

<div class="ef-block" id="agenti">
<h2 class="ef-h2-small">I tuoi agenti, per attivazioni del mese</h2>
@if ($agents->isEmpty())
    <div class="ef-empty">Nessun agente assegnato a te: lo assegna il back office.</div>
@else
@include('partials.quick-filter', ['target' => '#qf-agenti', 'count' => $agents->count(), 'what' => 'agenti', 'placeholder' => 'Cerca un agente o una zona'])
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards" id="qf-agenti">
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

@include('partials.closest-tiers', ['closest' => $closest])

@unless (in_array('sharers', (array) config('effepi.hidden_services', []), true))
    @include('partials.sharers-links')
@endunless

<div class="ef-block" id="dealer">
<h2 class="ef-h2-small">Dealer</h2>
@if ($dealers->isEmpty())
    <div class="ef-empty">Ancora nessun dealer sotto i tuoi agenti.</div>
@else
@include('partials.quick-filter', ['target' => '#qf-dealer', 'count' => $dealers->count(), 'what' => 'dealer', 'placeholder' => 'Cerca un negozio, una zona o un agente'])
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards" id="qf-dealer">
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
            <td class="ef-td-actions">@if ($dealer->canOrder())<a class="ef-btn ef-btn--small" href="{{ route('orders.shop', ['dealer' => $dealer->id]) }}">Ordina</a> @endif<a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('production.dealer', $dealer) }}">Dettaglio</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
</div>
@endsection
