@extends('layouts.area')
@section('title', 'Area manager: compensi agenti')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $bands = old('bands', $plan['bands']);
    while (count($bands) < 5) { $bands[] = ['from' => '', 'sim' => '', 'luce_gas' => '', 'fibra' => '']; }
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<div class="ef-dash__head">
    <div>
        <h1>Compensi agenti · {{ $month->translatedFormat('F Y') }}</h1>
        <p class="ef-muted">Fisso, provvigioni a pezzo secondo la fascia di raggiungimento del target, bonus del mese e premio trimestrale. I pezzi sono le attivazioni dei dealer di ogni agente (ReportDealer). I target si assegnano da <a class="ef-link" href="{{ route('manager.targets', ['mese' => $month->format('Y-m')]) }}">Target</a>.</p>
    </div>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.agent-plan', ['mese' => $prev]) }}">← Mese prima</a>
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.agent-plan', ['mese' => $next]) }}">Mese dopo →</a>
    </div>
</div>

@if ($rows->isEmpty())
    <div class="ef-empty">Ancora nessun agente.</div>
@else
<div class="ef-table-wrap ef-block"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Agente</th><th>Dealer produttivi</th><th>SIM</th><th>Luce e gas</th><th>Fibra</th><th>Provvigioni</th><th>Bonus</th><th>Totale</th><th>Perde se non raggiunge</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @php($res = $r['res'])
        <tr>
            <td><a class="ef-link" href="{{ route('manager.agent-plan.show', ['agent' => $r['agent']->id, 'mese' => $month->format('Y-m')]) }}"><strong>{{ $r['agent']->user->name }}</strong></a></td>
            @foreach (\App\Models\Target::AGENT_METRICS as $m)
                <td>{{ $res['done'][$m] }} / {{ $res['target'][$m] ?? '—' }}@if ($res['percent'][$m] !== null) <span class="ef-muted">({{ number_format($res['percent'][$m], 0, ',', '.') }}%)</span>@endif</td>
            @endforeach
            <td>{{ $eur(array_sum($res['commissions'])) }}</td>
            <td>{{ $res['bonus'] + $res['quarterly'] ? $eur($res['bonus'] + $res['quarterly']) : '—' }}</td>
            <td><strong>{{ $eur($res['total']) }}</strong></td>
            <td>@if ($res['missed'])<span class="ef-risk">{{ $eur($res['missed']) }}</span>@else — @endif</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif

<form class="ef-card ef-block" method="post" action="{{ route('manager.agent-plan.update') }}">@csrf
    <h3>Piano compensi agenti</h3>
    @error('bands')<p class="ef-muted" style="color:var(--red)">{{ $message }}</p>@enderror
    <div class="ef-cols4">
        <div class="ef-field"><label for="fixed">Fisso mensile (€)</label><input class="ef-input" id="fixed" type="number" step="0.01" min="0" name="fixed" value="{{ old('fixed', $plan['fixed']) }}" required></div>
        <div class="ef-field"><label for="bonus">Bonus target del mese (€)</label><input class="ef-input" id="bonus" type="number" step="0.01" min="0" name="bonus" value="{{ old('bonus', $plan['bonus']) }}" required></div>
        <div class="ef-field"><label for="quarterly">Premio trimestrale (€)</label><input class="ef-input" id="quarterly" type="number" step="0.01" min="0" name="quarterly" value="{{ old('quarterly', $plan['quarterly']) }}" required></div>
        <div class="ef-field"><label for="productive_min">Attivazioni per "dealer produttivo"</label><input class="ef-input" id="productive_min" type="number" min="1" name="productive_min" value="{{ old('productive_min', $plan['productive_min']) }}" required></div>
    </div>
    <p class="ef-muted">Bonus: 100% di tutti i target del mese (dealer produttivi, SIM, luce/gas, fibra). Premio trimestrale: 100% di tutti i target nei 3 mesi del trimestre, pagato ad aprile, luglio, ottobre e gennaio.</p>
    <h4>Provvigioni per fascia (€ a pezzo)</h4>
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
        <thead><tr><th>Da % del target</th><th>SIM</th><th>Luce/Gas</th><th>Fibra</th></tr></thead>
        <tbody>
        @foreach ($bands as $i => $b)
            <tr>
                <td><input class="ef-input ef-input--num" type="number" step="0.1" min="0" name="bands[{{ $i }}][from]" value="{{ $b['from'] }}" aria-label="Fascia {{ $i + 1 }}: da percentuale" @if ($i < count($plan['bands'])) required @endif></td>
                @foreach (['sim', 'luce_gas', 'fibra'] as $p)
                    <td><input class="ef-input ef-input--num" type="number" step="0.01" min="0" name="bands[{{ $i }}][{{ $p }}]" value="{{ $b[$p] }}" aria-label="Fascia {{ $i + 1 }}: {{ $p }}" @if ($i < count($plan['bands'])) required @endif></td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <p class="ef-muted">La fascia vale per tutti i pezzi del mese, compresi quelli dei dealer già in portafoglio, e si calcola prodotto per prodotto sul suo target. Lascia vuota una riga per non usarla.</p>
    <button class="ef-btn" type="submit">Salva il piano</button>
</form>
@endsection
