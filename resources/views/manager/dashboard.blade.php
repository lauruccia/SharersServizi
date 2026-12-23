@extends('layouts.area')
@section('title', 'Panoramica')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $hour = now()->hour;
@endphp
@section('content')
@include('partials.cr-welcome', [
    'eyebrow' => 'Back office · Panoramica Master',
    'name' => \Illuminate\Support\Str::before(auth()->user()->name, ' '),
    'updatedAt' => $updatedAt,
    'note' => 'Vista amministratore: tutta la rete.',
    'actions' => [
        ['⇧ Importa report dealer', route('manager.production.import'), null, false],
        ['Importa fatture', route('manager.invoices'), 'ghost', false],
    ],
])

<nav class="ef-tabs" aria-label="Schede della panoramica">
    @foreach ($tabs as $key => $label)
        <a class="ef-tab" href="{{ route('manager.dashboard', $key === 'optima' ? [] : ['scheda' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

@if ($tab === 'optima')
@php
    $q = $range->query();
@endphp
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

{{-- Target del Master e cose da fare affiancati (stile Control Room): a sinistra l'avanzamento, a destra il prossimo passo. --}}
<div class="cr-cols ef-block">
    <section class="cr-panel" aria-labelledby="target-master">
        <div class="cr-panel__head"><h2 id="target-master">Target totale del Master · {{ now()->translatedFormat('F Y') }}</h2><a href="{{ route('manager.targets') }}">Modifica i target →</a></div>
        @foreach (\App\Models\Target::MASTER_METRICS as $m)
            @php
                $tg = $masterTarget[$m];
                $pct = $tg ? min(100, round($masterDone[$m] / $tg * 100)) : 0;
            @endphp
            <div class="cr-row">
                <b>{{ \App\Models\Target::METRICS[$m] }}<small>@if ($tg) {{ round($masterDone[$m] / $tg * 100) }}% · a fine mese ~{{ $forecast['projected'][$m] }} @else target da assegnare @endif</small></b>
                <div class="cr-track @if ($pct >= 100) is-done @endif @unless ($tg) cr-track--none @endunless"><i style="--w:{{ $pct }}%"></i></div>
                <b>{{ $masterDone[$m] }} / {{ $tg ?? '—' }}</b>
            </div>
        @endforeach
    </section>
    <section class="cr-panel" aria-labelledby="da-fare">
        <h2 id="da-fare">Da fare</h2>
        @foreach ([
            ['Richieste in attesa', $pendingRequests, 'candidati da approvare o rifiutare', 'manager.requests'],
            ['Anagrafiche da verificare', $registriesToCheck, 'dealer in attesa di attivazione', 'manager.registries'],
            ['Ordini da incassare', $ordersUnpaid, 'bonifici non ancora segnati pagati', 'manager.orders'],
            ['Da preparare e spedire', $ordersToShip, 'ordini pagati, la merce può partire', 'manager.orders', ['pagamento' => 'pagato', 'stato' => 'ricevuto']],
            ['Documenti per contratti', $contractsNew, 'pratiche nuove inviate dai dealer', 'manager.contracts'],
            ['Segnalazioni aperte', $openTickets, 'in attesa di risposta', 'manager.tickets'],
        ] as $todo)
            @php
                [$label, $n, $sub, $route] = $todo;
            @endphp
            <a class="cr-notice @if ($n) cr-notice--warn @endif" href="{{ route($route, $todo[4] ?? []) }}"><b>{{ $label }}: {{ $n }}</b>{{ $sub }}<span class="cr-go" style="float:right;margin:0">Apri →</span></a>
        @endforeach
        <p class="cr-note">Ultimo ReportDealer: {{ $updatedAt ? $updatedAt->format('d/m/Y H:i') : 'non ancora caricato' }}.</p>
    </section>
</div>

@include('manager.partials.dashboard-productivity')

<div class="ef-dash__head">
    <h2 class="ef-dash__title">Il periodo: {{ mb_strtolower($range->label()) }}</h2>
    @include('partials.date-filter', ['range' => $range, 'action' => route('manager.dashboard'), 'bare' => true, 'extra' => array_filter($filters, fn ($v) => $v !== null)])
</div>

<form class="ef-card ef-filters" method="get" action="{{ route('manager.dashboard') }}">
    @foreach ($q as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <div class="ef-field"><label for="f-prodotto">Produzione</label><select class="ef-input" id="f-prodotto" name="prodotto"><option value="">Tutta</option>
        @foreach (\App\Http\Controllers\Manager\DashboardController::PRODUCTS as $k => $label)<option value="{{ $k }}" @selected($filters['prodotto'] === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="ef-field"><label for="f-regione">Regione</label><select class="ef-input" id="f-regione" name="regione"><option value="">Tutte</option>
        @foreach (\App\Support\Region::ALL as $r)<option value="{{ $r }}" @selected($filters['regione'] === $r)>{{ $r }}</option>@endforeach
        <option value="nessuna" @selected($filters['regione'] === 'nessuna')>Senza regione</option></select></div>
    <div class="ef-field"><label for="f-agente">Agente</label><select class="ef-input" id="f-agente" name="agente"><option value="">Tutti</option>
        @foreach ($filterAgents as $id => $name)<option value="{{ $id }}" @selected($filters['agente'] === $id)>{{ $name }}</option>@endforeach
        <option value="0" @selected($filters['agente'] === 0)>Senza agente</option></select></div>
    <div class="ef-filters__go"><button class="ef-btn ef-btn--small" type="submit">Filtra</button>
        @if (array_filter($filters, fn ($v) => $v !== null))<a class="ef-link ef-small" href="{{ route('manager.dashboard', $q) }}">Azzera i filtri</a>@endif</div>
</form>
@if ($withoutRegion)
    <p class="ef-muted">{{ $withoutRegion === 1 ? 'Un dealer con contratti non ha' : $withoutRegion.' dealer con contratti non hanno' }} la regione nella scheda: si aggiunge da <a class="ef-link" href="{{ route('manager.network', 'dealer') }}">Rete</a>.</p>
@endif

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

<h2 class="ef-dash__title">La rete nel periodo</h2>
<div class="ef-cols2 ef-block">
    <div class="ef-card">
        <h3><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'agent']) }}">Agenti →</a></h3>
        @if ($periodAgents->isEmpty())
            <p class="ef-muted">Nessun contratto con questi filtri.</p>
        @else
            <table class="ef-table"><thead><tr><th>Agente</th><th>Dealer</th><th>{{ $scoreLabel }}</th><th>Compensi dealer</th></tr></thead><tbody>
            @foreach ($periodAgents as $g)
                <tr><td>{{ $g['label'] }}</td><td>{{ $g['dealers'] }}</td><td>{{ $score($g) }}</td><td>{{ $eur($g['earnings']['total']) }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
    </div>
    <div class="ef-card">
        <h3><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'areahead']) }}">Capoarea →</a></h3>
        @if ($periodHeads->isEmpty())
            <p class="ef-muted">Nessun contratto con questi filtri.</p>
        @else
            <table class="ef-table"><thead><tr><th>Capoarea</th><th>Dealer</th><th>{{ $scoreLabel }}</th><th>Compensi dealer</th></tr></thead><tbody>
            @foreach ($periodHeads as $g)
                <tr><td>{{ $g['label'] }}</td><td>{{ $g['dealers'] }}</td><td>{{ $score($g) }}</td><td>{{ $eur($g['earnings']['total']) }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
    </div>
    <div class="ef-card">
        <h3>Regioni</h3>
        @if ($periodRegions->isEmpty())
            <p class="ef-muted">Nessun contratto con questi filtri.</p>
        @else
            <table class="ef-table"><thead><tr><th>Regione</th><th>Dealer</th><th>{{ $scoreLabel }}</th><th>Compensi dealer</th></tr></thead><tbody>
            @foreach ($periodRegions as $g)
                <tr><td>{{ $g['label'] }}</td><td>{{ $g['dealers'] }}</td><td>{{ $score($g) }}</td><td>{{ $eur($g['earnings']['total']) }}</td></tr>
            @endforeach
            </tbody></table>
        @endif
    </div>
    <div class="ef-card">
        <h3><a class="ef-link" href="{{ route('production.index', $q + ['group' => 'dealer']) }}">Primi 10 dealer →</a></h3>
        @if ($topDealers->isEmpty())
            <p class="ef-muted">Nessun contratto con questi filtri.</p>
        @else
            <table class="ef-table"><thead><tr><th>Dealer</th><th>{{ $scoreLabel }}</th><th>Compensi</th></tr></thead><tbody>
            @foreach ($topDealers as $l)
                <tr>
                    <td><a class="ef-link" href="{{ route('production.dealer', ['dealer' => $l['dealer']->id] + $q) }}">{{ $l['dealer']->business_name }}</a></td>
                    <td>{{ $score($l) }}</td>
                    <td>{{ $eur($l['earnings']['total']) }}</td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
    </div>
</div>
@if ($filters['prodotto'])<p class="ef-muted">I compensi sono quelli totali dei dealer che hanno venduto il prodotto scelto, non del solo prodotto.</p>@endif
<p><a class="ef-link" href="{{ route('manager.agent-plan') }}">Target e compensi agenti →</a></p>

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
