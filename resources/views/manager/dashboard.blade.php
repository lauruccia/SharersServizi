@extends('layouts.area')
@section('title', 'Panoramica')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $hour = now()->hour;
@endphp
@section('content')
<div class="ef-dash__head">
    <div>
        <h1>{{ $hour < 13 ? 'Buongiorno' : ($hour < 18 ? 'Buon pomeriggio' : 'Buonasera') }}, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</h1>
        <p class="ef-muted">Dati aggiornati al {{ $updatedAt ? $updatedAt->format('d/m/Y H:i') : '—' }} (ultimo ReportDealer). Vista amministratore: tutta la rete.</p>
    </div>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small" href="{{ route('manager.production.import') }}">Importa report dealer</a>
        <a class="ef-btn ef-btn--small" href="{{ route('manager.invoices') }}">Importa fatture</a>
    </div>
</div>

<nav class="ef-tabs" aria-label="Schede della panoramica">
    @foreach ($tabs as $key => $label)
        <a class="ef-tab" href="{{ route('manager.dashboard', $key === 'optima' ? [] : ['scheda' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

@if ($tab === 'optima')
@php($q = $range->query())
{{-- I due riquadri verdi uno accanto all'altro (richiesta di Laura del 21/12/2026); su mobile uno sotto l'altro. --}}
<div class="ef-cols2 ef-block">
<a class="ef-hero-kpi ef-card--link" href="{{ route('manager.invoices') }}">
    <div class="ef-label">Fatturato totale del Master dal 1° gennaio (fatture Optima caricate)</div>
    <p class="ef-hero-kpi__value">{{ $eur($ytd['total']) }}</p>
    <div>@if ($ytd['last_month']) contratti stipulati fino a {{ $ytd['last_month']->translatedFormat('F Y') }}@if ($ytd['previous_year_same_period']) · {{ $ytd['total'] >= $ytd['previous_year_same_period'] ? '+' : '' }}{{ number_format(($ytd['total'] - $ytd['previous_year_same_period']) / $ytd['previous_year_same_period'] * 100, 1, ',', '.') }}% sullo stesso periodo dell'anno prima @endif
        @else nessun invito Optima caricato @endif</div>
    <span class="ef-go">{{ $ytd['last_month'] ? 'Vedi e importa le fatture Optima' : 'Importa le fatture Optima' }}</span>
</a>
<a class="ef-hero-kpi ef-card--link" href="{{ route('manager.master-earnings') }}">
    <div class="ef-label">Guadagni del Master dal 1° gennaio, calcolati dal piano compensi del Master</div>
    <p class="ef-hero-kpi__value">{{ $eur($masterYtd['total']) }}</p>
    <div>{{ ucfirst(now()->translatedFormat('F')) }} finora: {{ $eur($masterMonth['total']) }} su {{ array_sum($masterMonth['pieces']) }} pezzi attivi</div>
    <span class="ef-go">Vedi i guadagni del Master mese per mese</span>
</a>
</div>
<div class="ef-cols2 ef-block">
    <a class="ef-card ef-card--dark ef-card--link" href="{{ route('manager.master-earnings') }}">
        <div class="ef-label">Guadagno del mese previsto, in base all'avanzamento di oggi</div>
        <p class="ef-kpi">{{ $eur($masterMonth['forecast']['cents']) }}</p>
        <div class="ef-muted">Dal piano del Master: pezzi attivi più il {{ number_format($masterMonth['plan']['import_rate'], 0, ',', '.') }}% delle pratiche in lavorazione, proiettati a fine mese, alla fascia che raggiungerebbero.</div>
        <span class="ef-go">Vedi i guadagni del Master</span>
    </a>
    <a class="ef-card ef-card--risk ef-card--link" href="{{ route('manager.targets') }}">
        <div class="ef-label">Guadagno perso se non raggiungi il target</div>
        <p class="ef-kpi ef-kpi--risk">{{ $masterMonth['forecast']['lost'] === null ? '—' : $eur($masterMonth['forecast']['lost']) }}</p>
        <div class="ef-muted">@if (! $hasMasterTarget) Il target del mese non è ancora assegnato. @else Quanto in più varrebbe arrivare almeno al {{ number_format($masterMonth['plan']['thresholds']['base'], 0, ',', '.') }}% del target in ogni linea, con le tariffe del piano del Master. @endif</div>
        <span class="ef-go">{{ $hasMasterTarget ? 'Imposta e modifica i target' : 'Assegna il target del mese' }}</span>
    </a>
</div>

<h2 class="ef-dash__title">Target totale del Master · {{ now()->translatedFormat('F Y') }}</h2>
<div class="ef-cols4 ef-block">
    @foreach (\App\Models\Target::MASTER_METRICS as $m)
        @php($tg = $masterTarget[$m])
        <a class="ef-card ef-card--link" href="{{ route('manager.targets') }}">
            <div class="ef-label">{{ \App\Models\Target::METRICS[$m] }}</div>
            <p class="ef-kpi">{{ $masterDone[$m] }} / {{ $tg ?? '—' }}</p>
            <div class="ef-progress" aria-hidden="true"><span style="width:{{ $tg ? min(100, round($masterDone[$m] / $tg * 100)) : 0 }}%"></span></div>
            <div class="ef-muted">@if ($tg) {{ round($masterDone[$m] / $tg * 100) }}% · a fine mese ~{{ $forecast['projected'][$m] }} @else target da assegnare @endif</div>
            <span class="ef-go">{{ $tg ? 'Modifica il target' : 'Assegna il target' }}</span>
        </a>
    @endforeach
</div>

<h2 class="ef-dash__title">Produttività della rete · {{ now()->translatedFormat('F Y') }}</h2>
<div class="ef-cols2 ef-block">
    <div class="ef-card">
        <h3><a class="ef-link" href="{{ route('manager.agent-plan') }}">Agenti →</a></h3>
        @if ($monthAgents->isEmpty())
            <p class="ef-muted">Nessun contratto nel mese.</p>
        @else
            <table class="ef-table"><thead><tr><th>Agente</th><th>Dealer</th><th>Attivazioni</th><th>Compensi dealer</th></tr></thead><tbody>
            @foreach ($monthAgents as $g)
                <tr><td>{{ $g['label'] }}</td><td>{{ $g['dealers'] }}</td><td>{{ $g['derived']['activations'] }}</td><td>{{ $eur($g['earnings']['total']) }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
        <p style="margin:14px 0 0"><a class="ef-link" href="{{ route('manager.agent-plan') }}">Target e compensi agenti →</a></p>
    </div>
    <div class="ef-card">
        <h3><a class="ef-link" href="{{ route('production.index', ['group' => 'areahead']) }}">Capoarea →</a></h3>
        @if ($monthHeads->isEmpty())
            <p class="ef-muted">Nessun contratto nel mese.</p>
        @else
            <table class="ef-table"><thead><tr><th>Capoarea</th><th>Dealer</th><th>Attivazioni</th><th>di cui MNP</th></tr></thead><tbody>
            @foreach ($monthHeads as $g)
                <tr><td>{{ $g['label'] }}</td><td>{{ $g['dealers'] }}</td><td>{{ $g['derived']['activations'] }}</td><td>{{ $g['derived']['mnp'] }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
        <p style="margin:14px 0 0"><a class="ef-link" href="{{ route('production.index', ['group' => 'areahead']) }}">Produzione per capoarea →</a></p>
    </div>
</div>

<div class="ef-dash__head">
    <h2 class="ef-dash__title">Il periodo: {{ mb_strtolower($range->label()) }}</h2>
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
        <h3><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'dealer']) }}">Migliori dealer per attivazioni →</a></h3>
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
        <h3><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'agent']) }}">Agenti con più compensi →</a></h3>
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
        <h3><a class="ef-link" href="{{ route('manager.orders') }}">Ultimi ordini →</a></h3>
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
        <h3><a class="ef-link" href="{{ route('manager.google') }}">Prossime call →</a></h3>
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
@else
    @include('manager.partials.dashboard-'.$tab)
@endif
@endsection
