@extends('layouts.area')
@section('title', 'Area agente')

@php
    $canOrder = true;
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $incomplete = $dealers->filter(fn ($d) => $d->registryState() === 'da_completare');
    $inReview = $dealers->filter(fn ($d) => $d->registryState() === 'in_verifica');
    $returned = $dealers->filter(fn ($d) => $d->registryReturned());
    $idle = $dealers->filter(fn ($d) => $d->canOrder() && ! $lines->has($d->id));
@endphp

@section('content')
@include('partials.area-hello', ['name' => auth()->user()->name, 'note' => 'Vedi solo il tuo portafoglio.'])
@include('partials.promo-strip', ['route' => 'agent.area'])

@include('partials.area-tabs', ['route' => 'agent.area'])

@if ($tab === 'optima')
    <h2 class="ef-dash__title">I tuoi compensi</h2>
    <div class="ef-cols3 ef-block">
        <div class="ef-card">
            <div class="ef-label">Guadagnato dal 1° gennaio</div>
            <p class="ef-kpi ef-kpi--good">{{ $eur($myYtd) }}</p>
            <div class="ef-muted">fisso, provvigioni, bonus e premi</div>
        </div>
        <div class="ef-card ef-card--dark">
            <div class="ef-label">{{ ucfirst(now()->translatedFormat('F')) }}, finora</div>
            <p class="ef-kpi">{{ $eur($myMonth['total']) }}</p>
            <div class="ef-muted">@if ($myMonth['has_target']) target: @foreach (\App\Models\Target::AGENT_METRICS as $m){{ \App\Models\Target::METRICS[$m] }} {{ $myMonth['done'][$m] }}/{{ $myMonth['target'][$m] ?? '—' }}@if (! $loop->last) · @endif @endforeach @else target del mese non ancora assegnato @endif</div>
        </div>
        <div class="ef-card ef-card--risk">
            <div class="ef-label">Perdi se non raggiungi l'obiettivo</div>
            <p class="ef-kpi ef-kpi--risk">{{ $eur($myMonth['missed']) }}</p>
            <div class="ef-muted">provvigioni alla fascia del 100% e bonus del mese</div>
        </div>
    </div>
    <details class="ef-details ef-block"><summary>Dettaglio del mese</summary>@include('partials.agent-month', ['res' => $myMonth, 'agent' => $agent])</details>
    @include('partials.closest-tiers', ['closest' => $closest])

    <div class="ef-cols3 ef-todo ef-block">
        <a class="ef-card ef-card--link" href="#portafoglio">
            <div class="ef-label">Anagrafiche da completare</div>
            <p class="ef-kpi @if ($incomplete->isNotEmpty()) ef-kpi--risk @endif">{{ $incomplete->count() }}</p>
            <div class="ef-muted">{{ $inReview->count() }} in verifica dal back office</div>
        </a>
        <a class="ef-card ef-card--link" href="#portafoglio">
            <div class="ef-label">Dealer fermi questo mese</div>
            <p class="ef-kpi @if ($idle->isNotEmpty()) ef-kpi--risk @endif">{{ $idle->count() }}</p>
            <div class="ef-muted">attivi ma senza contratti a {{ now()->isoFormat('MMMM') }}</div>
        </a>
        <a class="ef-card ef-card--link" href="{{ route('orders.index') }}">
            <div class="ef-label">Ordini in attesa di pagamento</div>
            <p class="ef-kpi">{{ $unpaidOrders }}</p>
            <div class="ef-muted">dei tuoi dealer · vedi gli ordini →</div>
        </a>
    </div>

    <div class="ef-actions ef-actions--quick ef-block">
        <a class="ef-btn" href="{{ route('registry.create') }}">Nuova anagrafica dealer</a>
        <a class="ef-btn ef-btn--ghost" href="{{ route('orders.create', 'optima') }}">Ordina per un dealer</a>
        <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.comparatore') }}" target="_blank" rel="noopener">Comparatore bollette</a>
    </div>

    <div class="ef-block">
        <h2 class="ef-h2-small">Il mese del tuo portafoglio</h2>
        <div class="ef-cols2" style="margin-bottom:16px">
            <a class="ef-card ef-card--link ef-card--hero" href="{{ route('production.index') }}">
                <div class="ef-label">Compensi dei tuoi dealer a {{ now()->isoFormat('MMMM') }}</div>
                <p class="ef-kpi ef-kpi--good">{{ $eur($totals['earnings']['total']) }}</p>
                <div class="ef-muted">{{ $totals['dealers'] }} dealer con contratti · vedi la produzione →</div>
            </a>
            <div class="ef-card">
                <div class="ef-label">Attivazioni del mese</div>
                <p class="ef-kpi">{{ $totals['derived']['activations'] }}</p>
                <div class="ef-muted">{{ $totals['derived']['mnp'] }} in portabilità · oggi {{ $todayTotals['derived']['activations'] }}</div>
            </div>
        </div>
        @include('partials.metric-tiles', ['m' => $totals['metrics'], 't' => $todayTotals['metrics'], 'd' => $totals['derived']])
    </div>

    <div class="ef-block" id="portafoglio">
        <h2 class="ef-h2-small">I tuoi dealer</h2>
        @foreach ($returned as $r)
            <div class="ef-alert ef-alert--warn"><strong>Il back office ha rimandato l'anagrafica di {{ $r->business_name }}</strong> il {{ $r->registry_returned_at->format('d/m/Y') }}: «{{ $r->registry_return_note }}» <a class="ef-link" href="{{ route('registry.create', $r) }}">Correggi e invia di nuovo →</a></div>
        @endforeach
        @if ($incomplete->isNotEmpty())
            <div class="ef-alert ef-alert--warn">{{ $incomplete->count() === 1 ? 'Un dealer ha' : $incomplete->count().' dealer hanno' }} l'anagrafica da completare: finché manca non {{ $incomplete->count() === 1 ? 'può' : 'possono' }} ordinare.</div>
        @endif
        @if ($dealers->isEmpty())
            <div class="ef-empty">Non hai ancora dealer assegnati. Te li assegna il back office, oppure puoi inserirne uno nuovo.</div>
        @else
            <div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
                <thead><tr><th>Dealer</th><th>SIM oggi / mese</th><th>Luce e gas oggi / mese</th><th>Fibra oggi / mese</th><th>Compensi mese</th><th>Stato</th><th></th></tr></thead>
                <tbody>
                @foreach ($dealers->sortByDesc(fn ($d) => $lines->get($d->id)['derived']['activations'] ?? -1) as $dealer)
                    @php
                        $l = $lines->get($dealer->id);
                        $t = $today->get($dealer->id);
                        $state = $dealer->registryState();
                    @endphp
                    <tr>
                        <td data-label="Dealer"><strong>{{ $dealer->business_name }}</strong><br><span class="ef-muted">{{ $dealer->municipality }}</span></td>
                        <td data-label="SIM oggi / mese">{{ $t['metrics']['sim'] ?? 0 }} / <strong>{{ $l['metrics']['sim'] ?? 0 }}</strong></td>
                        <td data-label="Luce e gas oggi / mese">{{ $t['derived']['luce_gas'] ?? 0 }} / <strong>{{ $l['derived']['luce_gas'] ?? 0 }}</strong></td>
                        <td data-label="Fibra oggi / mese">{{ $t['metrics']['fibra'] ?? 0 }} / <strong>{{ $l['metrics']['fibra'] ?? 0 }}</strong></td>
                        <td data-label="Compensi mese">{{ $eur($l['earnings']['total'] ?? 0) }}</td>
                        <td data-label="Stato">
                            @if ($state === 'completa')
                                @if ($l)<span class="ef-badge ef-badge--ok">attivo</span>@else<span class="ef-badge ef-badge--warn">fermo</span>@endif
                            @elseif ($state === 'in_verifica')<span class="ef-badge">in verifica</span>
                            @elseif ($dealer->registryReturned())<span class="ef-badge ef-badge--warn">da correggere</span>
                            @else<span class="ef-badge ef-badge--warn">anagrafica da completare</span>@endif
                        </td>
                        <td class="ef-td-actions">
                            <div class="ef-actions">
                                @if ($state === 'completa')
                                    <a class="ef-btn ef-btn--small" href="{{ route('orders.create', ['slug' => 'optima', 'dealer' => $dealer->id]) }}">Ordina</a>
                                    <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('production.dealer', $dealer) }}">Dettaglio</a>
                                @elseif ($state === 'in_verifica')
                                    <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('registry.create', $dealer) }}">Vedi anagrafica</a>
                                @else
                                    <a class="ef-btn ef-btn--small" href="{{ route('registry.create', $dealer) }}">{{ $dealer->registryReturned() ? 'Correggi anagrafica' : 'Completa anagrafica' }}</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </div>

    @include('partials.materials')

@elseif ($tab === 'sharers')
    <div class="ef-block"><h2>Sharers</h2>@include('partials.pending-data', ['text' => 'Clienti che hanno aderito e ordini dai siti dei tuoi dealer compariranno qui appena il back office collega i dati Sharers.'])</div>

@elseif ($tab === 'rapicom')
    <div class="ef-block"><h2>Rapicom</h2>@include('partials.pending-data', ['text' => 'Clienti assegnati e ordini Rapicom compariranno qui appena il back office collega i dati.'])</div>

@elseif ($tab === 'altri')
    @include('partials.tab-altri')

@else
    @include('partials.tab-promo')
@endif
@endsection
