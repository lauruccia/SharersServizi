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
@php
    $month = now()->translatedFormat('F');
@endphp
@include('partials.cr-welcome', [
    'eyebrow' => 'Agente · Il tuo portafoglio',
    'name' => auth()->user()->name,
    'note' => 'Vedi solo il tuo portafoglio.',
    'actions' => [
        ['＋ Nuova anagrafica dealer', route('registry.create'), null, false],
        ['Ordina per un dealer', route('orders.shop'), 'ghost', false],
    ],
])
@include('partials.promo-strip', ['route' => 'agent.area'])

@include('partials.area-tabs', ['route' => 'agent.area'])

@if ($tab === 'optima')
    {{-- I tuoi compensi e quelli del portafoglio in una riga. --}}
    <div class="cr-kpis">
        <div class="cr-kpi">
            <small>Guadagnato dal 1° gennaio</small>
            <strong class="is-good">{{ $eur($myYtd) }}</strong>
            <em>fisso, provvigioni, bonus e premi</em>
        </div>
        <div class="cr-kpi cr-kpi--accent">
            <small>{{ ucfirst($month) }}, finora</small>
            <strong>{{ $eur($myMonth['total']) }}</strong>
            <em>il tuo compenso del mese</em>
        </div>
        <div class="cr-kpi">
            <small>Perdi se non raggiungi l'obiettivo</small>
            <strong class="is-risk">{{ $eur($myMonth['missed']) }}</strong>
            <em>fisso e provvigioni alla fascia del 100%, bonus del mese</em>
        </div>
        <a class="cr-kpi" href="{{ route('production.index') }}">
            <small>Compensi dei tuoi dealer a {{ $month }}</small>
            <strong>{{ $eur($totals['earnings']['total']) }}</strong>
            <em>{{ $totals['dealers'] }} dealer con contratti · produzione →</em>
        </a>
    </div>

    <div class="cr-cols">
        <section class="cr-panel" aria-labelledby="obiettivi">
            <div class="cr-panel__head"><h2 id="obiettivi">I tuoi obiettivi di {{ $month }}</h2><a href="{{ route('progress.index') }}">Le tue fasce →</a></div>
            @if ($myMonth['has_target'])
                @foreach (\App\Models\Target::AGENT_METRICS as $mk)
                    @php
                        $done = (int) ($myMonth['done'][$mk] ?? 0);
                        $tgt = $myMonth['target'][$mk] ?? null;
                        $pct = $tgt ? min(100, round($done / max(1, $tgt) * 100)) : 0;
                    @endphp
                    <div class="cr-row">
                        <b>{{ \App\Models\Target::METRICS[$mk] }}@if ($tgt)<small>{{ round($done / max(1, $tgt) * 100) }}% del target</small>@endif</b>
                        <div class="cr-track @if ($pct >= 100) is-done @endif @unless ($tgt) cr-track--none @endunless"><i style="--w:{{ $pct }}%"></i></div>
                        <b>{{ $done }} / {{ $tgt ?? '—' }}</b>
                    </div>
                @endforeach
            @else
                <p class="cr-note">Il target del mese non è ancora assegnato: lo imposta il back office.</p>
            @endif
            <div class="cr-row">
                <b>Portafoglio<small>attivazioni del mese</small></b>
                <span class="ef-muted">{{ $totals['derived']['mnp'] }} in portabilità · oggi {{ $todayTotals['derived']['activations'] }}</span>
                <b>{{ $totals['derived']['activations'] }}</b>
            </div>
            <details class="ef-details" style="margin-top:12px"><summary>Dettaglio del mese</summary>@include('partials.agent-month', ['res' => $myMonth, 'agent' => $agent])</details>
        </section>

        <section class="cr-panel" aria-labelledby="prossimo-passo">
            <h2 id="prossimo-passo">Il prossimo passo</h2>
        @if ($newInvite = \App\Models\BillingInviteSend::unread($agent))
            <a class="cr-notice cr-notice--ok" href="{{ route('billing-invites.show', $newInvite) }}"><b>Nuovo invito a fatturare: {{ $newInvite->month->translatedFormat('F Y') }}</b>Imponibile {{ $eur($newInvite->taxable_cents) }}, netto {{ $eur($newInvite->net_cents) }}.<br><span class="cr-go">Apri l'invito →</span></a>
        @endif
            @foreach ($returned as $r)
                <a class="cr-notice cr-notice--warn" href="{{ route('registry.create', $r) }}"><b>Il back office ha rimandato l'anagrafica di {{ $r->business_name }}</b>Il {{ $r->registry_returned_at->format('d/m/Y') }}: «{{ $r->registry_return_note }}»<br><span class="cr-go">Correggi e invia di nuovo →</span></a>
            @endforeach
            @if ($incomplete->isNotEmpty())
                <a class="cr-notice cr-notice--warn" href="#portafoglio"><b>Anagrafiche da completare: {{ $incomplete->count() }}</b>{{ $incomplete->count() === 1 ? 'Un dealer ha' : $incomplete->count().' dealer hanno' }} l'anagrafica da completare: finché manca non {{ $incomplete->count() === 1 ? 'può' : 'possono' }} ordinare.<br><span class="cr-go">Apri il portafoglio →</span></a>
            @endif
            @if ($inReview->isNotEmpty())
                <div class="cr-notice"><b>In verifica dal back office: {{ $inReview->count() }}</b>Ti avvisiamo quando il dealer può ordinare.</div>
            @endif
            @if ($idle->isNotEmpty())
                <a class="cr-notice" href="#portafoglio"><b>Dealer fermi questo mese: {{ $idle->count() }}</b>Attivi ma senza contratti a {{ $month }}.<br><span class="cr-go">Vedi chi sentire →</span></a>
            @endif
            @if ($unpaidOrders > 0)
                <a class="cr-notice" href="{{ route('orders.index') }}"><b>Ordini in attesa di pagamento: {{ $unpaidOrders }}</b>Dei tuoi dealer.<br><span class="cr-go">Vedi gli ordini →</span></a>
            @endif
            @if (($activePromos ?? 0) > 0)
                <a class="cr-notice cr-notice--promo" href="{{ route('agent.area', ['scheda' => 'promo']) }}"><b>{{ $activePromos === 1 ? 'Una promo dedicata attiva' : $activePromos.' promo dedicate attive' }}</b>Avvisa i tuoi dealer: scadono a breve.<br><span class="cr-go">Guarda le promo →</span></a>
            @endif
            @if ($returned->isEmpty() && $incomplete->isEmpty() && $idle->isEmpty() && $unpaidOrders === 0)
                <div class="cr-notice cr-notice--ok"><b>Tutto in ordine</b>Nessuna anagrafica da sistemare, nessun dealer fermo e nessun ordine da incassare.</div>
            @endif
            <div class="cr-quick">
                <a class="ef-btn ef-btn--ghost ef-btn--small" href="{{ \App\Support\Links::comparatore() }}" target="_blank" rel="noopener">Comparatore bollette</a>
            </div>
        </section>
    </div>

    @include('partials.closest-tiers', ['closest' => $closest])

    <div class="ef-block">
        <h2 class="ef-h2-small">Il mese del tuo portafoglio</h2>
        @include('partials.metric-tiles', ['m' => $totals['metrics'], 't' => $todayTotals['metrics'], 'd' => $totals['derived']])
    </div>

    <div class="ef-block" id="portafoglio">
        <h2 class="ef-h2-small">I tuoi dealer</h2>
        @if ($dealers->isEmpty())
            <div class="ef-empty">Non hai ancora dealer assegnati. Te li assegna il back office, oppure puoi inserirne uno nuovo.</div>
        @else
            @include('partials.quick-filter', ['target' => '#qf-portafoglio', 'count' => $dealers->count(), 'what' => 'dealer', 'placeholder' => 'Cerca un dealer o un comune'])
            <div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards" id="qf-portafoglio">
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
                                    <a class="ef-btn ef-btn--small" href="{{ route('orders.shop', ['dealer' => $dealer->id]) }}">Ordina</a>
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

    @if ($productDealers->isNotEmpty())
    <div class="ef-block">
        <h2 class="ef-h2-small">Dealer che segui solo per Sharers e altri operatori</h2>
        <p class="ef-muted">Per Optima non sono tuoi: li segui per SIM altri operatori, {{ in_array('fidelity', (array) config('effepi.hidden_services', []), true) ? 'promo e Sharers' : 'promo, Sharers e Fidelity Card' }}.</p>
        @include('partials.quick-filter', ['target' => '#qf-prodotti', 'count' => $productDealers->count(), 'what' => 'dealer', 'placeholder' => 'Cerca un dealer o un comune'])
        <div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards" id="qf-prodotti">
            <thead><tr><th>Dealer</th><th>Comune</th><th></th></tr></thead>
            <tbody>
            @foreach ($productDealers as $d)
                <tr><td data-label="Dealer"><strong>{{ $d->business_name }}</strong></td><td data-label="Comune">{{ $d->municipality ?: '—' }}</td>
                    <td class="ef-td-actions">@if ($d->canOrder())<a class="ef-btn ef-btn--small" href="{{ route('orders.shop', ['dealer' => $d->id]) }}">Ordina</a>@else<span class="ef-badge ef-badge--warn">anagrafica da completare</span>@endif</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
    @endif

    @include('partials.materials')

@elseif ($tab === 'sharers')
    @include('partials.sharers-links')

@elseif ($tab === 'rapicom')
    <div class="ef-block"><h2>Rapicom</h2>@include('partials.pending-data', ['text' => 'Clienti assegnati e ordini Rapicom compariranno qui appena il back office collega i dati.'])</div>

@elseif ($tab === 'altri')
    @include('partials.tab-altri')

@else
    @include('partials.tab-promo')
@endif
@endsection
