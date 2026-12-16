@extends('layouts.area')
@section('title', 'Avanzamento scaglioni')
@section('nav')@include('partials.role-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', '.').' €';
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',');
    $role = auth()->user()->role;
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
@endphp
@section('content')
<div class="ef-dash__head">
    <div>
        <h1>Avanzamento scaglioni · {{ $month->translatedFormat('F Y') }}</h1>
        <p class="ef-muted">A che scaglione sei, quanto manca al successivo e quanto rende in più raggiungerlo. @if ($role !== 'dealer') Vedi te stesso e chi sta sotto di te. @endif</p>
    </div>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('progress.index', ['mese' => $prev, 'vicini' => $onlyClose ?: null]) }}">← Mese prima</a>
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('progress.index', ['mese' => $next, 'vicini' => $onlyClose ?: null]) }}">Mese dopo →</a>
    </div>
</div>

@if ($agentRows->isNotEmpty())
<h2 class="ef-dash__title">{{ $role === 'agent' ? 'Le tue fasce' : 'Agenti' }}</h2>
<div class="ef-table-wrap ef-table-wrap--cards ef-block"><table class="ef-table ef-table--wrap ef-table--cards ef-progress-table">
    <thead><tr>@if ($role !== 'agent')<th>Agente</th>@endif<th>Voce</th><th>Fatti</th><th>Target</th><th>Fascia attuale</th><th>Prossima fascia</th><th>Mancano</th><th>In più</th></tr></thead>
    <tbody>
    @foreach ($agentRows as $r)
        @forelse ($r['res']['progress'] as $p)
            <tr>
                @if ($role !== 'agent')<td>@if ($loop->first)<strong>{{ $r['agent']->user->name }}</strong>@endif</td>@endif
                <td>{{ $p['label'] }}</td>
                <td><strong>{{ $p['done'] }}</strong></td>
                <td>{{ $p['basis'] === 'target' ? ($p['target'] ?? '—') : '—' }}@if ($p['percent'] !== null) <span class="ef-muted">({{ $num($p['percent']) }}%)</span>@endif</td>
                <td>@if ($p['current']) {{ $p['basis'] === 'target' ? 'da '.$num($p['current']['from']).'%' : 'da '.$num($p['current']['from']).' pz' }} · {{ $money($p['current']['amount']) }} @else — @endif</td>
                <td>@if ($p['next']) {{ $p['basis'] === 'target' ? 'da '.$num($p['next']['from']).'%' : 'da '.$num($p['next']['from']).' pz' }} · {{ $money($p['next']['amount']) }} @else <span class="ef-badge ef-badge--ok">massima</span> @endif</td>
                <td>@if ($p['next']) {{ $p['missing'] === null ? 'target non assegnato' : $p['missing'].' pz' }} @else — @endif</td>
                <td>{{ $p['extra'] ? '+'.$eur($p['extra']) : '—' }}</td>
            </tr>
        @empty
            <tr>@if ($role !== 'agent')<td><strong>{{ $r['agent']->user->name }}</strong></td>@endif<td colspan="7" class="ef-muted">Nessun piano compensi agenti per questo mese.</td></tr>
        @endforelse
    @endforeach
    </tbody>
</table></div>
@endif

<div class="ef-dash__head">
    <h2 class="ef-dash__title">{{ $role === 'dealer' ? 'I tuoi scaglioni' : 'Dealer' }}</h2>
    @if ($role !== 'dealer')
    <nav class="ef-tabs" aria-label="Filtro" style="margin:0">
        <a class="ef-tab" href="{{ route('progress.index', ['mese' => $month->format('Y-m')]) }}" @unless ($onlyClose) aria-current="page" @endunless>Tutti</a>
        <a class="ef-tab" href="{{ route('progress.index', ['mese' => $month->format('Y-m'), 'vicini' => 1]) }}" @if ($onlyClose) aria-current="page" @endif>Solo chi ha già pezzi e può salire</a>
    </nav>
    @endif
</div>
@if ($lines->isEmpty())
    <div class="ef-empty ef-block">Nessun piano a scaglioni per questo mese.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards ef-block"><table class="ef-table ef-table--wrap ef-table--cards ef-progress-table">
    <thead><tr>@if ($role !== 'dealer')<th>Dealer</th>@endif<th>Voce</th><th>Fatti</th><th>Scaglione attuale</th><th>Prossimo scaglione</th><th>Mancano</th><th title="Quanto rende in più raggiungere il prossimo scaglione, sulle pratiche già fatte">In più</th></tr></thead>
    <tbody>
    @foreach ($lines as $l)
        <tr>
            @if ($role !== 'dealer')<td><a class="ef-link" href="{{ route('production.dealer', $l['dealer']) }}">{{ $l['dealer']->business_name }}</a>@if ($l['dealer']->agent?->user)<br><span class="ef-muted">{{ $l['dealer']->agent->user->name }}</span>@endif</td>@endif
            <td>{{ $l['label'] }}<br><span class="ef-muted">{{ $l['operator'] }} · {{ $l['plan'] }}</span></td>
            <td><strong>{{ $l['done'] }}</strong></td>
            <td>@if ($l['current'] !== null) {{ $money($l['current']) }} a pezzo<br><span class="ef-muted">{{ $l['current_range'] }}</span> @else <span class="ef-muted">non ancora raggiunto</span> @endif</td>
            <td>@if ($l['max']) <span class="ef-badge ef-badge--ok">massimo</span> @else {{ $money($l['next']) }} a pezzo<br><span class="ef-muted">{{ $l['next_range'] }}</span> @endif</td>
            <td>@if (! $l['max'])
                    <strong>{{ $l['missing'] }}</strong>
                    <div class="ef-progress" aria-hidden="true"><span style="width:{{ $l['next_from'] ? min(100, round($l['done'] / $l['next_from'] * 100)) : 0 }}%"></span></div>
                @else — @endif</td>
            <td>{{ $l['extra'] ? '+'.$eur($l['extra']) : '—' }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
<p class="ef-muted">"In più" = quanto rende in più raggiungere il prossimo scaglione sulle pratiche già fatte. Scaglioni retroattivi: raggiunta la soglia, il nuovo importo vale per tutte le pratiche del mese, anche quelle già fatte. Voci che contano insieme (es. SIM 4,95 + 6,95) sono su una riga sola. Contano le pratiche in "OK Attivazione" con data di stipula nel mese.</p>
@endif
@endsection
