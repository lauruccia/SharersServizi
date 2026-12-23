@include('partials.sharers-links')
@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $rate = \App\Services\SharersReport::rateLabel();
    $top = max(1, ...array_values($sharers['months'] ?: [0]));
@endphp
<div class="ef-dash__head">
    <h2 class="ef-dash__title">Acquisti dei dealer su Sharers · {{ $sharers['year'] }}</h2>
    <div class="ef-actions">
        @foreach ($years as $y)@if ($y !== $sharers['year'])<a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.dashboard', ['scheda' => 'sharers', 'anno' => $y]) }}">{{ $y }}</a>@endif @endforeach
        <a class="ef-btn ef-btn--small" href="{{ route('manager.data', 'sharers') }}">Carica e modifica i dati</a>
    </div>
</div>
<div class="cr-kpis">
    <div class="cr-kpi cr-kpi--accent"><small>Totale acquistato{{ $sharers['year'] === now()->year ? ' dal 1° gennaio' : '' }}</small><strong class="is-good">{{ $eur($sharers['total']) }}</strong><em>imponibile, trasporto escluso</em></div>
    <div class="cr-kpi"><small>Dealer abilitati su Sharers</small><strong>{{ $sharers['enabled'] }}</strong><em>{{ $sharers['buyers'] }} {{ $sharers['buyers'] === 1 ? 'ha' : 'hanno' }} comprato nell'anno</em></div>
    <div class="cr-kpi"><small>{{ $rate }} agli agenti</small><strong>{{ $eur($sharers['commission']) }}</strong><em>entra nei loro compensi del mese</em></div>
</div>
@if (! $sharers['dealers']->count())
    <div class="ef-empty">Ancora nessun acquisto per il {{ $sharers['year'] }}. <a class="ef-link" href="{{ route('manager.data', 'sharers') }}">Carica il file degli acquisti</a>.</div>
@else
<div class="cr-cols ef-block">
    <section class="cr-panel"><h2>Mese per mese</h2>
        @foreach ($sharers['months'] as $m => $cents)
            <div class="cr-row"><b>{{ ucfirst(\Illuminate\Support\Carbon::parse($m.'-01')->translatedFormat('F')) }}</b>
                <div class="cr-track"><i style="--w:{{ max(0, round($cents / $top * 100)) }}%"></i></div><b>{{ $eur($cents) }}</b></div>
        @endforeach
    </section>
    <section class="cr-panel"><h2>Agenti di riferimento</h2>
        <table class="ef-table"><thead><tr><th>Agente</th><th>Dealer</th><th>Acquisti</th><th>{{ $rate }}</th></tr></thead><tbody>
        @foreach ($sharers['agents'] as $a)<tr><td>{{ $a['agent'] }}</td><td>{{ $a['dealers'] }}</td><td>{{ $eur($a['total']) }}</td><td>{{ $eur($a['commission']) }}</td></tr>@endforeach
        </tbody></table>
    </section>
</div>
<h2 class="ef-dash__title">Dealer che comprano di più</h2>
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>#</th><th>Dealer</th><th>Agente</th><th>Acquisti</th><th>Ultimo</th><th>Totale</th></tr></thead><tbody>
    @foreach ($sharers['dealers'] as $d)
        <tr><td data-label="Posizione">{{ $loop->iteration }}</td><td data-label="Dealer"><strong>{{ $d['dealer'] }}</strong>@unless ($d['matched']) <span class="ef-badge ef-badge--warn">da abbinare</span>@endunless</td>
            <td data-label="Agente">{{ $d['agent'] }}</td><td data-label="Acquisti">{{ $d['purchases'] }}</td><td data-label="Ultimo">{{ $d['last']->format('d/m/Y') }}</td><td data-label="Totale"><strong>{{ $eur($d['total']) }}</strong></td></tr>
    @endforeach
    </tbody></table></div>
@endif

@include('manager.partials.dashboard-sharers-sites')
