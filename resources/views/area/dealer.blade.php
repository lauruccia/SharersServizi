@extends('layouts.area')
@section('title', 'Area dealer')

@php
    $canOrder = $dealer->canOrder();
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $m = $line['metrics'] ?? [];
    $earn = $line['earnings']['total'] ?? 0;
@endphp

@section('content')
@php
    $month = now()->translatedFormat('F');
    $todayM = $todayLine['metrics'] ?? [];
    $derived = $line['derived'] ?? [];
    $newInvite = \App\Models\BillingInviteSend::query()->where('dealer_id', $dealer->id)->whereNull('viewed_at')->orderByDesc('month')->first();
    $firstContest = $runningContests->first();
    $simTarget = $nextTier ? $nextTier['current'] + $nextTier['missing'] : null;
    $actions = [];
    // Ordine chiesto dal cliente (21/12/2026): Optimaster, comparatore, ordina.
    $actions[] = ['Vai a Optimaster', config('effepi.links.optimaster'), 'ghost', true];
    $actions[] = ['Comparatore bollette', \App\Support\Links::comparatore(), 'ghost', true];
    if ($canOrder) $actions[] = ['Ordina adesso', route('orders.shop'), null, false];
@endphp
@include('partials.cr-welcome', ['eyebrow' => 'Dealer · '.$dealer->business_name, 'name' => $dealer->contact_name ?: $dealer->business_name, 'actions' => $actions])
@include('partials.promo-strip', ['route' => 'dealer.area'])

@include('partials.area-tabs', ['route' => 'dealer.area'])

@if ($tab === 'optima')
    @unless ($canOrder)<div class="cr-panel ef-block">@include('partials.registry-steps')</div>@endunless

    {{-- I quattro numeri del mese in una riga (stile Control Room). --}}
    <div class="cr-kpis">
        <a class="cr-kpi cr-kpi--accent" href="{{ route('production.dealer', $dealer) }}">
            <small>Stai guadagnando a {{ $month }}</small>
            <strong class="is-good">{{ $eur($earn) }}</strong>
            <em>sui contratti attivati, con il piano del mese · dettaglio →</em>
        </a>
        <a class="cr-kpi" href="{{ route('production.dealer', $dealer) }}">
            <small>Attivazioni del mese</small>
            <strong>{{ $derived['activations'] ?? 0 }}</strong>
            <em @if (($todayLine['derived']['activations'] ?? 0) > 0) class="is-good" @endif>{{ ($todayLine['derived']['activations'] ?? 0) > 0 ? '+'.$todayLine['derived']['activations'].' oggi' : 'nessuna oggi' }} · {{ $derived['mnp'] ?? 0 }} in portabilità</em>
        </a>
        <a class="cr-kpi" href="{{ route('progress.index') }}">
            <small>Prossimo scaglione SIM</small>
            @if ($nextTier)
                <strong>{{ $nextTier['missing'] }} SIM</strong>
                <em>al livello {{ $nextTier['range'] }}: {{ number_format($nextTier['to'], 2, ',', '.') }} € su tutte le SIM</em>
            @else
                <strong>Massimo</strong>
                <em>hai raggiunto lo scaglione SIM più alto</em>
            @endif
        </a>
        <a class="cr-kpi" href="{{ route('contests.index') }}">
            <small>Gare in corso</small>
            <strong>{{ $runningContests->count() }}</strong>
            <em>{{ $firstContest ? 'la prima termina il '.$firstContest->ends_on->format('d/m') : 'nessuna gara attiva ora' }}</em>
        </a>
    </div>

    <div class="cr-cols">
        <section class="cr-panel" aria-labelledby="il-tuo-mese">
            <div class="cr-panel__head"><h2 id="il-tuo-mese">Il tuo mese</h2><a href="{{ route('progress.index') }}">Tutti i tuoi scaglioni →</a></div>
            <div class="cr-row">
                <b>SIM Optima<small>{{ $m['sim_mnp'] ?? 0 }} in portabilità</small></b>
                @if ($simTarget)
                    <div class="cr-track" role="img" aria-label="{{ $nextTier['current'] }} SIM su {{ $simTarget }}"><i style="--w:{{ min(100, round($nextTier['current'] / max(1, $simTarget) * 100)) }}%"></i></div>
                    <b>{{ $m['sim'] ?? 0 }} / {{ $simTarget }}</b>
                @else
                    <div class="cr-track is-done"><i style="--w:100%"></i></div>
                    <b>{{ $m['sim'] ?? 0 }}</b>
                @endif
            </div>
            @foreach ([['Luce', 'luce', null], ['Gas', 'gas', null], ['Fibra', 'fibra', ($m['fibra_mnp'] ?? 0).' con portabilità']] as [$label, $key, $sub])
                <div class="cr-row">
                    <b>{{ $label }}@if ($sub)<small>{{ $sub }}</small>@endif</b>
                    <span class="ef-muted">@if (($todayM[$key] ?? 0) > 0)<span class="ef-up">+{{ $todayM[$key] }} oggi</span>@else nessuna oggi @endif</span>
                    <b>{{ $m[$key] ?? 0 }}</b>
                </div>
            @endforeach
            @if (($derived['pending'] ?? 0) > 0)
                <p class="cr-note">In lavorazione: {{ $derived['pending'] }} {{ $derived['pending'] === 1 ? 'contratto' : 'contratti' }} (si contano quando vengono attivati).</p>
            @endif
            @if ($nextTier)
                <p class="cr-note">{{ $nextTier['missing'] === 1 ? 'Ti manca 1 SIM' : 'Ti mancano '.$nextTier['missing'].' SIM' }} per lo scaglione {{ $nextTier['range'] }}: l'attivazione passa a {{ number_format($nextTier['to'], 2, ',', '.') }} € su <strong>tutte</strong> le SIM del mese.</p>
            @endif
            <div class="cr-quick">
                <a class="ef-btn ef-btn--ghost ef-btn--small" href="{{ route('orders.index') }}">I tuoi ordini</a>
                <a class="ef-btn ef-btn--ghost ef-btn--small" href="{{ route('contracts.create') }}">Invio documenti per contratti</a>
            </div>
        </section>

        <section class="cr-panel" aria-labelledby="prossimo-passo">
            <h2 id="prossimo-passo">Il prossimo passo</h2>
            @if ($newOrders = \App\Models\Order::newForDealerCount(auth()->user()))
                <a class="cr-notice cr-notice--warn" href="{{ route('orders.index') }}"><b>{{ $newOrders === 1 ? 'Un ordine nuovo per te' : $newOrders.' ordini nuovi per te' }}</b>{{ $newOrders === 1 ? 'È stato inserito' : 'Sono stati inseriti' }} dal tuo agente o dal back office: controlla e paga.<br><span class="cr-go">Vedi gli ordini →</span></a>
            @endif
            @if ($newInvite)
                <a class="cr-notice cr-notice--ok" href="{{ route('billing-invites.show', $newInvite) }}"><b>Nuovo invito a fatturare: {{ $newInvite->month->translatedFormat('F Y') }}</b>Imponibile {{ $eur($newInvite->taxable_cents) }}, netto {{ $eur($newInvite->net_cents) }}.<br><span class="cr-go">Apri l'invito ed emetti la fattura →</span></a>
            @endif
            @unless ($canOrder)
                <div class="cr-notice cr-notice--warn"><b>Attivazione in corso</b>Potrai ordinare quando l'anagrafica sarà verificata dal back office.</div>
            @endunless
            @if (($activePromos ?? 0) > 0)
                <a class="cr-notice cr-notice--promo" href="{{ route('dealer.area', ['scheda' => 'promo']) }}"><b>{{ $activePromos === 1 ? 'Una promo dedicata attiva' : $activePromos.' promo dedicate attive' }}</b>Scadono a breve.<br><span class="cr-go">Guarda le promo →</span></a>
            @endif
            @if ($nextTier)
                <a class="cr-notice" href="{{ route('progress.index') }}"><b>Prossimo obiettivo</b>{{ $nextTier['missing'] === 1 ? 'Ti manca 1 SIM' : 'Ti mancano '.$nextTier['missing'].' SIM' }} per lo scaglione successivo.<br><span class="cr-go">Controlla i tuoi scaglioni →</span></a>
            @endif
            @foreach ($runningContests->take(2) as $c)
                <a class="cr-notice" href="{{ route('contests.index') }}"><b>Gara: {{ $c->name }}</b>Fino al {{ $c->ends_on->format('d/m/Y') }}.<br><span class="cr-go">Vedi la classifica →</span></a>
            @endforeach
            @php
                $otherAgent = $dealer->agentForProducts();
            @endphp
            <div class="cr-notice"><b>{{ $otherAgent && $dealer->agent && $otherAgent->isNot($dealer->agent) ? 'I tuoi agenti' : 'Il tuo agente' }}</b>
                @if ($dealer->agent)
                    @include('partials.agent-contact', ['agent' => $dealer->agent, 'role' => $dealer->sameAgentForAll() ? null : 'per Optima'])
                @endif
                @if ($otherAgent && ! $dealer->sameAgentForAll())
                    @include('partials.agent-contact', ['agent' => $otherAgent, 'role' => 'per Sharers e altri operatori'])
                @endif
                @if (! $dealer->agent && ! $otherAgent)
                    Il back office ti assegnerà presto un agente di riferimento.
                @endif
                <br><a class="cr-go ef-link" href="{{ route('appointments.index') }}">Prenota una call con Effepi →</a>
            </div>
            <a class="cr-notice" href="{{ route('tickets.create') }}"><b>Hai bisogno di aiuto?</b>Apri una segnalazione: ti risponde il back office, anche via email.<br><span class="cr-go">Nuova segnalazione →</span></a>
        </section>
    </div>

    @include('partials.materials')

@elseif ($tab === 'sharers')
    @include('partials.sharers-links')

@elseif ($tab === 'rapicom')
    <div class="ef-actions"><a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.rapicom') }}" target="_blank" rel="noopener">Vai su rapicom.it</a></div>
    <div class="ef-block">
        <h2>Grafiche dei servizi Rapicom</h2>
        <p>Scarica le grafiche da esporre in negozio e da pubblicare sui tuoi canali.</p>
        @php($rapicomItems = \App\Models\Resource::query()->visibleTo(auth()->user())->where('operator', 'rapicom')->ordered()->get())
        @if ($rapicomItems->isEmpty())<p class="ef-muted">In caricamento.</p>@else<div class="ef-mat-grid">@foreach ($rapicomItems as $r)@include('partials.material-card')@endforeach</div>@endif
    </div>

@elseif ($tab === 'altri')
    @include('partials.tab-altri')

@else
    @include('partials.tab-promo')
@endif
@endsection
