@extends('layouts.area')
@section('title', 'Panoramica')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $q = $range->query();
@endphp
@section('content')
<div class="ef-dash__head">
    <div>
        <h1>Panoramica</h1>
        <p class="ef-muted">Il punto della situazione per {{ mb_strtolower($range->label()) }}. Ogni riquadro porta alla pagina di dettaglio.</p>
    </div>
    @include('partials.date-filter', ['range' => $range, 'action' => route('manager.dashboard'), 'bare' => true])
</div>

<h2 class="ef-dash__title">Da fare</h2>
<div class="ef-cols4 ef-block">
    <a class="ef-card ef-card--link" href="{{ route('manager.requests') }}">
        <div class="ef-label">Richieste in attesa</div>
        <p class="ef-kpi @if ($pendingRequests) ef-kpi--risk @endif">{{ $pendingRequests }}</p>
        <div class="ef-muted">candidati da approvare o rifiutare</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.registries') }}">
        <div class="ef-label">Anagrafiche da verificare</div>
        <p class="ef-kpi @if ($registriesToCheck) ef-kpi--risk @endif">{{ $registriesToCheck }}</p>
        <div class="ef-muted">dealer in attesa di attivazione</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.orders') }}">
        <div class="ef-label">Ordini da incassare</div>
        <p class="ef-kpi @if ($ordersUnpaid) ef-kpi--risk @endif">{{ $ordersUnpaid }}</p>
        <div class="ef-muted">bonifici non ancora segnati pagati</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.tickets') }}">
        <div class="ef-label">Segnalazioni aperte</div>
        <p class="ef-kpi @if ($openTickets) ef-kpi--risk @endif">{{ $openTickets }}</p>
        <div class="ef-muted">in attesa di risposta</div>
    </a>
</div>

<h2 class="ef-dash__title">Produzione del periodo</h2>
<div class="ef-cols4 ef-block">
    <a class="ef-card ef-card--link" href="{{ route('production.index', $q) }}">
        <div class="ef-label">Attivazioni</div>
        <p class="ef-kpi">{{ $totals['derived']['activations'] }}</p>
        <div class="ef-muted">di cui {{ $totals['derived']['mnp'] }} in portabilità</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('production.index', $q) }}">
        <div class="ef-label">SIM · luce e gas · fibra</div>
        <p class="ef-kpi">{{ $totals['metrics']['sim'] }} · {{ $totals['derived']['luce_gas'] }} · {{ $totals['metrics']['fibra'] }}</p>
        <div class="ef-muted">in lavorazione: {{ $totals['derived']['pending'] }}</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('production.index', $q) }}">
        <div class="ef-label">Compensi</div>
        <p class="ef-kpi ef-kpi--good">{{ $eur($totals['earnings']['total']) }}</p>
        <div class="ef-muted">{{ $totals['dealers'] }} dealer con contratti</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.production.import') }}">
        <div class="ef-label">Dati di produzione</div>
        <p class="ef-kpi-small">Importa ReportDealer</p>
        <div class="ef-muted">carica il file e correggi i contratti</div>
    </a>
</div>

<div class="ef-cols2 ef-block">
    <div class="ef-card">
        <h3>Migliori dealer per attivazioni</h3>
        @if ($topDealers->isEmpty())
            <p class="ef-muted">Nessun contratto in questo periodo.</p>
        @else
            <table class="ef-table"><thead><tr><th>Dealer</th><th>Attivazioni</th><th>Compensi</th></tr></thead><tbody>
            @foreach ($topDealers as $l)
                <tr>
                    <td><a class="ef-link" href="{{ route('production.dealer', ['dealer' => $l['dealer']->id] + $q) }}">{{ $l['dealer']->business_name }}</a></td>
                    <td>{{ $l['derived']['activations'] }}</td>
                    <td>{{ $eur($l['earnings']['total']) }}</td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
        <p style="margin:14px 0 0"><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'dealer']) }}">Tutti i dealer →</a></p>
    </div>
    <div class="ef-card">
        <h3>Agenti con più compensi</h3>
        @if ($topAgents->isEmpty())
            <p class="ef-muted">Nessun contratto in questo periodo.</p>
        @else
            <table class="ef-table"><thead><tr><th>Agente</th><th>Dealer</th><th>Compensi</th></tr></thead><tbody>
            @foreach ($topAgents as $g)
                <tr><td>{{ $g['label'] }}</td><td>{{ $g['dealers'] }}</td><td>{{ $eur($g['earnings']['total']) }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
        <p style="margin:14px 0 0"><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'agent']) }}">Tutti gli agenti →</a></p>
    </div>
</div>

<h2 class="ef-dash__title">Ordini, rete e call</h2>
<div class="ef-cols4 ef-block">
    <a class="ef-card ef-card--link" href="{{ route('manager.orders') }}">
        <div class="ef-label">Ordini del periodo</div>
        <p class="ef-kpi">{{ $ordersCount }}</p>
        <div class="ef-muted">per {{ number_format($ordersTotal, 2, ',', '.') }} €</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.network', 'dealer') }}">
        <div class="ef-label">Dealer in rete</div>
        <p class="ef-kpi">{{ $dealersTotal }}</p>
        <div class="ef-muted">dealer, agenti, aree, ambassador</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.network') }}">
        <div class="ef-label">Rete e accessi</div>
        <p class="ef-kpi-small">Gestisci la rete</p>
        <div class="ef-muted">assegnazioni, password, sospensioni</div>
    </a>
    <a class="ef-card ef-card--link" href="{{ route('manager.promos') }}">
        <div class="ef-label">Promo Dedicate attive</div>
        <p class="ef-kpi">{{ $activePromos }}</p>
        <div class="ef-muted">offerte con conto alla rovescia</div>
    </a>
</div>

<div class="ef-cols2 ef-block">
    <div class="ef-card">
        <h3>Ultimi ordini</h3>
        @if ($latestOrders->isEmpty())
            <p class="ef-muted">Nessun ordine ricevuto.</p>
        @else
            <table class="ef-table"><thead><tr><th>Ordine</th><th>Dealer</th><th>Totale</th><th>Stato</th></tr></thead><tbody>
            @foreach ($latestOrders as $o)
                <tr>
                    <td><a class="ef-link" href="{{ route('orders.show', $o) }}">{{ $o->number }}</a></td>
                    <td>{{ $o->dealer?->business_name ?? '—' }}</td>
                    <td>{{ number_format($o->total, 2, ',', '.') }} €</td>
                    <td>@if ($o->isPaid())<span class="ef-badge ef-badge--ok">pagato</span>@else<span class="ef-badge ef-badge--warn">da incassare</span>@endif</td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
        <p style="margin:14px 0 0"><a class="ef-link" href="{{ route('manager.orders') }}">Tutti gli ordini →</a></p>
    </div>
    <div class="ef-card">
        <h3>Prossime call</h3>
        @if ($upcomingCalls->isEmpty())
            <p class="ef-muted">Nessuna call in programma.</p>
        @else
            <table class="ef-table"><thead><tr><th>Quando</th><th>Con</th><th>Tipo</th></tr></thead><tbody>
            @foreach ($upcomingCalls as $c)
                <tr>
                    <td>{{ $c['at']->format('d/m H:i') }}</td>
                    <td><a class="ef-link" href="{{ $c['url'] }}">{{ $c['who'] }}</a></td>
                    <td>{{ $c['kind'] }}</td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
        <p style="margin:14px 0 0"><a class="ef-link" href="{{ route('manager.google') }}">Google Calendar →</a></p>
    </div>
</div>
@endsection
