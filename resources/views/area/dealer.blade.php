@extends('layouts.area')
@section('title', 'Area dealer')

@php
    $canOrder = $dealer->canOrder();
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $m = $line['metrics'] ?? [];
    $earn = $line['earnings']['total'] ?? 0;
@endphp

@section('content')
@include('partials.area-hello', ['name' => $dealer->contact_name ?: $dealer->business_name])
@include('partials.promo-strip', ['route' => 'dealer.area'])

@include('partials.area-tabs', ['route' => 'dealer.area'])

@if ($tab === 'optima')
    @unless ($canOrder)<div class="ef-block">@include('partials.registry-steps')</div>@endunless

    @php($newInvite = \App\Models\BillingInviteSend::query()->where('dealer_id', $dealer->id)->whereNull('viewed_at')->orderByDesc('month')->first())
    @if ($newInvite)
        <a class="ef-alert ef-card--link ef-block" style="display:block" href="{{ route('billing-invites.show', $newInvite) }}">
            <strong>Nuovo invito a fatturare: {{ $newInvite->month->translatedFormat('F Y') }}</strong> · imponibile {{ $eur($newInvite->taxable_cents) }}, netto {{ $eur($newInvite->net_cents) }}. Apri l'invito per emettere la fattura →
        </a>
    @endif


    <div class="ef-cols2 ef-block">
        <a class="ef-card ef-card--link ef-card--hero" href="{{ route('production.dealer', $dealer) }}">
            <div class="ef-label">Stai guadagnando a {{ now()->isoFormat('MMMM') }}</div>
            <p class="ef-kpi ef-kpi--good">{{ $eur($earn) }}</p>
            <div class="ef-muted">Calcolato sui contratti attivati, con il piano compensi del mese. Vedi il dettaglio →</div>
        </a>
        <div class="ef-card">
            <div class="ef-label">Prossimo scaglione SIM</div>
            @if ($nextTier)
                <p class="ef-kpi">{{ $nextTier['missing'] }} SIM</p>
                <div class="ef-progress" role="img" aria-label="{{ $nextTier['current'] }} SIM su {{ $nextTier['current'] + $nextTier['missing'] }}"><span style="width:{{ min(100, round($nextTier['current'] / max(1, $nextTier['current'] + $nextTier['missing']) * 100)) }}%"></span></div>
                <div class="ef-muted">{{ $nextTier['missing'] === 1 ? 'Ti manca 1 SIM' : 'Ti mancano '.$nextTier['missing'].' SIM' }} per lo scaglione {{ $nextTier['range'] }}: l'attivazione passa a {{ number_format($nextTier['to'], 2, ',', '.') }} € su <strong>tutte</strong> le SIM del mese.</div>
            @else
                <p class="ef-kpi">Massimo</p>
                <div class="ef-muted">Hai raggiunto lo scaglione SIM più alto del mese: complimenti.</div>
            @endif
            <p style="margin:8px 0 0"><a class="ef-link" href="{{ route('progress.index') }}">Tutti i tuoi scaglioni →</a></p>
        </div>
    </div>

    <div class="ef-actions ef-actions--quick ef-block">
        @if ($canOrder)<a class="ef-btn" href="{{ route('orders.create', 'optima') }}">Ordina adesso</a>@endif
        <a class="ef-btn ef-btn--ghost" href="{{ route('orders.index') }}">I tuoi ordini</a>
        <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.optimaster') }}" target="_blank" rel="noopener">Vai a Optimaster</a>
        <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.comparatore') }}" target="_blank" rel="noopener">Comparatore bollette</a>
    </div>

    <div class="ef-block">
        <h2 class="ef-h2-small">Il tuo mese</h2>
        @include('partials.metric-tiles', ['m' => $m, 't' => $todayLine['metrics'] ?? null, 'd' => $line['derived'] ?? []])
    </div>

    @if ($runningContests->isNotEmpty())
        <div class="ef-block">
            <h2 class="ef-h2-small">Gare in corso</h2>
            <div class="ef-cols2">
                @foreach ($runningContests as $c)
                    <a class="ef-card ef-card--link" href="{{ route('contests.index') }}"><strong>{{ $c->name }}</strong><div class="ef-muted">fino al {{ $c->ends_on->format('d/m/Y') }} · vedi la classifica →</div></a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="ef-cols2 ef-block">
        <div class="ef-card"><h3>Hai bisogno di aiuto?</h3><p class="ef-muted">Chiedi all'assistente o apri una segnalazione: ti risponde il back office, anche via email.</p><div class="ef-actions"><a class="ef-btn ef-btn--small" href="{{ route('tickets.create') }}">Nuova segnalazione</a><a class="ef-link" href="{{ route('tickets.index') }}">Le tue segnalazioni</a></div></div>
        <div class="ef-card"><h3>Il tuo agente</h3>
            @if ($dealer->agent)
                <p><strong>{{ $dealer->agent->user->name }}</strong> è il tuo agente di riferimento.</p>
            @else
                <p class="ef-muted">Il back office ti assegnerà presto un agente di riferimento.</p>
            @endif
            <a class="ef-link" href="{{ route('appointments.index') }}">Prenota una call con Effepi</a>
        </div>
    </div>

    @include('partials.materials')

@elseif ($tab === 'sharers')
    <div class="ef-actions">
        <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.sharers') }}" target="_blank" rel="noopener">Vai su sharers.it</a>
        @if ($canOrder)<a class="ef-btn" href="{{ route('orders.create', 'altro') }}">Ordina adesso</a>@endif
    </div>
    <div class="ef-block">
        <h2>Il tuo sito Sharers</h2>
        @include('partials.pending-data', ['text' => 'Iscritti e ordini del tuo sito Sharers compariranno qui appena il back office collega i dati.'])
    </div>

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
