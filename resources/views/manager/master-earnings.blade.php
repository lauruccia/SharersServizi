@extends('layouts.area')
@section('title', 'Area manager: guadagni del Master')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $bands = \App\Services\MasterPlan::BANDS;
    $fc = $res['forecast'];
    $isCurrent = $month->isSameMonth(now());
@endphp
@section('content')
<div class="ef-dash__head">
    <div>
        <div class="cr-head">
            <h1>Guadagni del Master · {{ $month->translatedFormat('F Y') }}</h1>
            <x-page-help>Quanto Optima riconosce a Effepi per i contratti di tutta la rete stipulati nel mese, calcolato dal <a class="ef-link" href="{{ route('manager.master-plan') }}">piano compensi del Master</a>. La fascia di ogni linea (energy, fibra, SIM) dipende da quanto la rete ha raggiunto del <a class="ef-link" href="{{ route('manager.targets', ['mese' => $month->format('Y-m')]) }}">target del Master</a> ed è applicata a tutti i pezzi della linea.</x-page-help>
        </div>
    </div>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.master-earnings', ['mese' => $prev]) }}">← Mese prima</a>
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.master-earnings', ['mese' => $next]) }}">Mese dopo →</a>
        <a class="ef-btn ef-btn--small" href="{{ route('manager.master-plan') }}">Piano del Master</a>
    </div>
</div>

@unless ($res['has_target'])
    <div class="ef-alert ef-alert--warn">Il target del Master di {{ $month->translatedFormat('F Y') }} non è assegnato: tutti i pezzi sono calcolati alla fascia "Senza target". <a class="ef-link" href="{{ route('manager.targets', ['mese' => $month->format('Y-m')]) }}">Assegna il target</a>.</div>
@endunless

<div class="ef-cols4 ef-block">
    <div class="ef-card ef-card--dark">
        <div class="ef-label">Guadagno del Master (pezzi attivi)</div>
        <p class="ef-kpi">{{ $eur($res['total']) }}</p>
        <div class="ef-muted">{{ array_sum($res['pieces']) }} pezzi attivi · {{ array_sum($res['pending']) }} in lavorazione @if ($res['reversals'])· storni {{ $eur($res['reversals']) }} @endif</div>
    </div>
    <div class="ef-card">
        <div class="ef-label">{{ $isCurrent ? 'Previsto a fine mese' : 'Previsto con le pratiche in lavorazione' }}</div>
        <p class="ef-kpi">{{ $eur($fc['cents']) }}</p>
        <div class="ef-muted">Attivi + {{ number_format($res['plan']['import_rate'], 0, ',', '.') }}% delle pratiche in lavorazione{{ $isCurrent ? ", proiettati sui giorni del mese" : "" }}.</div>
    </div>
    <div class="ef-card ef-card--risk">
        <div class="ef-label">Perso se non raggiunge il target</div>
        <p class="ef-kpi ef-kpi--risk">{{ $fc['lost'] === null ? '—' : $eur($fc['lost']) }}</p>
        <div class="ef-muted">@if ($fc['lost'] === null) Senza target non si calcola. @else Quanto in più varrebbe arrivare almeno al {{ number_format($res['plan']['thresholds']['base'], 0, ',', '.') }}% in ogni linea. @endif</div>
    </div>
    <div class="ef-card">
        <div class="ef-label">Fatturato Optima caricato</div>
        <p class="ef-kpi">{{ $res['invoiced'] === null ? '—' : $eur($res['invoiced']) }}</p>
        <div class="ef-muted">@if ($res['invoiced'] === null) Nessun invito Optima del mese: <a class="ef-link" href="{{ route('manager.invoices') }}">importalo</a>. @else Differenza col calcolo: {{ $eur($res['invoiced'] - $res['total']) }}. @endif</div>
    </div>
</div>

<h2 class="ef-dash__title">Linee e fasce</h2>
<div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Linea</th><th>Pezzi / target</th><th>Fascia</th><th>Guadagno</th><th>Per la fascia successiva</th></tr></thead>
    <tbody>
    @foreach ($res['lines'] as $line)
        <tr>
            <td><strong>{{ $line['label'] }}</strong></td>
            <td>{{ $line['done'] }} / {{ $line['target'] ?? '—' }}@if ($line['percent'] !== null) <span class="ef-muted">({{ number_format($line['percent'], 0, ',', '.') }}%)</span>@endif</td>
            <td><span class="ef-badge">{{ $bands[$line['band']] }}</span></td>
            <td>{{ $eur($line['cents']) }}</td>
            <td>@if ($line['next']) mancano <strong>{{ $line['next']['missing'] }}</strong> pezzi per "{{ $bands[$line['next']['band']] }}": +{{ $eur($line['next']['extra']) }} @elseif ($line['target']) fascia più alta raggiunta @else target da assegnare @endif</td>
        </tr>
    @endforeach
    </tbody>
</table></div>

<h2 class="ef-dash__title">Dettaglio per voce</h2>
<div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Voce</th><th>Pezzi attivi</th><th>In lavorazione</th><th>€ a pezzo</th><th>Guadagno</th>@foreach ($bands as $b => $l)<th>{{ $l }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($res['items'] as $k => $it)
        <tr>
            <td>{{ $it['label'] }}</td><td>{{ $it['pieces'] }}</td><td>{{ $it['pending'] }}</td><td>{{ $eur($it['rate']) }}</td><td><strong>{{ $eur($it['cents']) }}</strong></td>
            @foreach ($bands as $b => $l)<td>{{ $eur(\App\Services\MasterPlan::rate($res['plan'], $k, $b)) }}</td>@endforeach
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr><th>Totale</th><th>{{ array_sum($res['pieces']) }}</th><th>{{ array_sum($res['pending']) }}</th><th></th><th>{{ $eur($res['gross']) }}</th>
        @foreach ($bands as $b => $l)<th>{{ $eur($res['scenarios'][$b]) }}</th>@endforeach</tr></tfoot>
</table></div>
<p class="ef-muted">Le ultime colonne dicono quanto varrebbero gli stessi pezzi in ogni fascia. @if ($res['target_value'] !== null) Il target del mese, raggiunto esattamente al 100%, vale circa <strong>{{ $eur($res['target_value']) }}</strong> (SIM ripartite con le ipotesi del piano: {{ number_format($res['plan']['sim_na_share'], 0, ',', '.') }}% nuove attivazioni, {{ number_format($res['plan']['sim_695_share'], 0, ',', '.') }}% a 6,95). @endif</p>

<h2 class="ef-dash__title">Margine del Master</h2>
<div class="ef-cols3 ef-block">
    <div class="ef-card"><div class="ef-label">Guadagno del Master</div><p class="ef-kpi">{{ $eur($res['total']) }}</p></div>
    <div class="ef-card"><div class="ef-label">Compensi dei dealer</div><p class="ef-kpi">− {{ $eur($costs['dealers']) }}</p><div class="ef-muted"><a class="ef-link" href="{{ route('production.index', ['period' => 'month', 'month' => $month->format('Y-m')]) }}">Dai piani compensi dealer</a></div></div>
    <div class="ef-card"><div class="ef-label">Compensi degli agenti</div><p class="ef-kpi">− {{ $eur($costs['agents']) }}</p><div class="ef-muted"><a class="ef-link" href="{{ route('manager.agent-plan', ['mese' => $month->format('Y-m')]) }}">Fisso, provvigioni e bonus</a></div></div>
    <div class="ef-card"><div class="ef-label">Compensi dei capoarea</div><p class="ef-kpi">− {{ $eur($costs['area_heads']) }}</p><div class="ef-muted"><a class="ef-link" href="{{ route('manager.area-head-plan', ['mese' => $month->format('Y-m')]) }}">Fisso, provvigioni e bonus</a></div></div>
    <div class="ef-card ef-card--dark"><div class="ef-label">Margine</div><p class="ef-kpi">{{ $eur($costs['margin']) }}</p><div class="ef-muted">Guadagno del Master meno compensi di dealer, agenti e capoarea.</div></div>
</div>

<h2 class="ef-dash__title">Dal 1° gennaio {{ $month->year }}</h2>
<div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Mese</th><th>Pezzi attivi</th><th>Fasce (energy · fibra · SIM)</th><th>Guadagno calcolato</th><th>Fatturato Optima caricato</th></tr></thead>
    <tbody>
    @foreach ($ytd['months'] as $key => $m)
        @php($d = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $key.'-01'))
        <tr>
            <td><a class="ef-link" href="{{ route('manager.master-earnings', ['mese' => $key]) }}">{{ ucfirst($d->translatedFormat('F')) }}</a></td>
            <td>{{ $m['pieces'] }}</td>
            <td>{{ implode(' · ', array_map(fn ($b) => $bands[$b], $m['band'])) }}</td>
            <td>{{ $eur($m['cents']) }}</td>
            <td>{{ $m['invoiced'] === null ? '—' : $eur($m['invoiced']) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr><th>Totale</th><th></th><th></th><th>{{ $eur($ytd['total']) }}</th><th>{{ $eur($ytd['invoiced']) }}</th></tr></tfoot>
</table></div>
@endsection
