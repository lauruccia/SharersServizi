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

<h2 class="ef-dash__title">{{ $role === 'dealer' ? 'I tuoi scaglioni' : 'Dealer' }}</h2>
<form class="ef-filter ef-card ef-block" method="get" action="{{ route('progress.index') }}">
    <div class="ef-filter__field"><label for="tp-mese">Mese</label><input class="ef-input" type="month" id="tp-mese" name="mese" value="{{ $month->format('Y-m') }}"></div>
    @if ($role !== 'dealer')
    <div class="ef-filter__field"><label for="tp-dealer">Dealer</label>
        <select class="ef-input" id="tp-dealer" name="dealer"><option value="">Tutti</option>
            @foreach ($dealerOptions as $d)<option value="{{ $d->id }}" @selected($filters['dealer'] === $d->id)>{{ $d->business_name }}</option>@endforeach
        </select></div>
    @endif
    @if ($agentOptions->count() > 1)
    <div class="ef-filter__field"><label for="tp-agente">Agente</label>
        <select class="ef-input" id="tp-agente" name="agente"><option value="">Tutti</option>
            @foreach ($agentOptions as $a)<option value="{{ $a->id }}" @selected($filters['agente'] === $a->id)>{{ $a->user->name }}</option>@endforeach
        </select></div>
    @endif
    @if ($operatorOptions->count() > 1)
    <div class="ef-filter__field"><label for="tp-op">Operatore</label>
        <select class="ef-input" id="tp-op" name="operatore"><option value="">Tutti</option>
            @foreach ($operatorOptions as $o)<option value="{{ $o }}" @selected($filters['operatore'] === $o)>{{ $o }}</option>@endforeach
        </select></div>
    @endif
    <div class="ef-filter__field"><label for="tp-voce">Voce</label>
        <select class="ef-input" id="tp-voce" name="voce"><option value="">Tutte</option>
            @foreach (\App\Models\PayPlanItem::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected($filters['voce'] === $k)>{{ $v }}</option>@endforeach
        </select></div>
    <div class="ef-filter__field"><label for="tp-stato">Mostra</label>
        <select class="ef-input" id="tp-stato" name="stato">
            @foreach (\App\Http\Controllers\TierProgressController::STATES as $k => $v)<option value="{{ $k }}" @selected($filters['stato'] === $k)>{{ $v }}</option>@endforeach
        </select></div>
    <label class="ef-tp-check"><input type="checkbox" name="calcoli" value="1" @checked($filters['calcoli'])> Apri tutti i calcoli</label>
    <button class="ef-btn ef-btn--small" type="submit">Filtra</button>
    <a class="ef-link" href="{{ route('progress.index', ['mese' => $month->format('Y-m')]) }}">Azzera</a>
</form>

@if ($losses->isNotEmpty())
<h3 class="ef-dash__title">Cosa stanno perdendo i dealer</h3>
<p class="ef-muted">Dealer con pezzi nel mese che con pochi pezzi in più salirebbero di scaglione: quanto hanno fatto, quanto manca e quanto guadagnerebbero in tutto (aumento sulle pratiche già fatte più i pezzi nuovi).</p>
<div class="ef-table-wrap ef-table-wrap--cards ef-block"><table class="ef-table ef-table--wrap ef-table--cards ef-progress-table">
    <thead><tr><th>Dealer</th><th>Ha fatto</th><th>Per salire mancano</th><th>Sta perdendo</th></tr></thead>
    <tbody>
    @foreach ($losses as $r)
        <tr>
            <td><a class="ef-link" href="{{ route('progress.index', ['mese' => $month->format('Y-m'), 'dealer' => $r['dealer']->id, 'calcoli' => 1]) }}">{{ $r['dealer']->business_name }}</a>@if ($r['dealer']->agent?->user)<br><span class="ef-muted">{{ $r['dealer']->agent->user->name }}</span>@endif</td>
            <td>{{ collect($r['done'])->map(fn ($n, $k) => $n.' '.$k)->join(', ') }}</td>
            <td>{{ collect($r['missing'])->map(fn ($n, $k) => $n.' '.$k)->join(', ') }}</td>
            <td><strong>{{ $eur($r['gain']) }}</strong></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif

@if ($dealers->isEmpty())
    <div class="ef-empty ef-block">Nessuna voce a scaglioni con questi filtri.</div>
@else
@foreach ($dealers as $g)
<section class="ef-card ef-block ef-tp-dealer">
    <div class="ef-tp-dealer__head">
        <div>@if ($role !== 'dealer')<a class="ef-link" href="{{ route('production.dealer', $g['dealer']) }}"><strong>{{ $g['dealer']->business_name }}</strong></a>@if ($g['dealer']->agent?->user) <span class="ef-muted">· {{ $g['dealer']->agent->user->name }}</span>@endif @endif</div>
        @if ($g['gain'] > 0)<span class="ef-badge ef-badge--warn">Può guadagnare ancora +{{ $eur($g['gain']) }}</span>@endif
    </div>
    @foreach ($g['lines'] as $l)
    <div class="ef-tp-line">
        <div class="ef-tp-line__head">
            <span><strong>{{ $l['label'] }}</strong> <span class="ef-muted">· {{ $l['operator'] }} · {{ $l['plan'] }}</span></span>
            @if ($l['max']) <span class="ef-badge ef-badge--ok">scaglione più alto</span>
            @else <span class="ef-tp-line__bar"><span class="ef-muted">{{ $l['done'] }} di {{ $num($l['next_from']) }}</span><span class="ef-progress" aria-hidden="true"><span style="width:{{ $l['next_from'] ? min(100, round($l['done'] / $l['next_from'] * 100)) : 0 }}%"></span></span></span>@endif
        </div>
        <p class="ef-tp-line__text">{{ \App\Services\TierProgress::explain($l, $role === 'dealer') }}</p>
        <details class="ef-tp-calc" @if ($filters['calcoli']) open @endif>
            <summary>Calcolo completo</summary>
            <div class="ef-table-wrap"><table class="ef-table ef-table--wrap">
                <thead><tr><th>Voce</th><th>Pezzi</th><th>Oggi</th>@unless ($l['max'])<th>Al prossimo scaglione</th><th>Differenza</th>@endunless</tr></thead>
                <tbody>
                @foreach ($l['parts'] as $p)
                    @php
                        $base = (int) round(($p['qty'] * ($p['now'] ?? 0) + $p['mnp'] * ($p['now_mnp'] ?? 0)) * 100);
                        $plus = $p['now_cents'] - $base;
                    @endphp
                    <tr>
                        <td>{{ $p['label'] }}</td>
                        <td><strong>{{ $p['qty'] }}</strong>@if ($p['mnp']) <span class="ef-muted">di cui {{ $p['mnp'] }} in portabilità</span>@endif</td>
                        <td>@if ($p['now'] === null) <span class="ef-muted">scaglione non raggiunto</span> = 0,00 €
                            @else {{ $p['qty'] }} × {{ $money($p['now']) }}@if ($p['mnp'] && $p['now_mnp']) + {{ $p['mnp'] }} portab. × {{ $money($p['now_mnp']) }}@endif @if ($plus) + maggiorazioni e premi {{ $eur($plus) }}@endif = <strong>{{ $eur($p['now_cents']) }}</strong>@endif</td>
                        @unless ($l['max'])
                        <td>@if ($p['mode'] === 'progressive') <span class="ef-muted">progressivo: i pezzi già fatti restano uguali</span>
                            @else {{ $p['qty'] }} × {{ $money($p['next']) }}@if ($p['mnp'] && $p['next_mnp']) + {{ $p['mnp'] }} portab. × {{ $money($p['next_mnp']) }}@endif = <strong>{{ $eur((int) round(($p['qty'] * ($p['next'] ?? 0) + $p['mnp'] * ($p['next_mnp'] ?? 0)) * 100) + $plus) }}</strong>@endif</td>
                        <td>{{ $p['up'] ? '+'.$eur($p['up']) : '—' }}</td>
                        @endunless
                    </tr>
                @endforeach
                @unless ($l['max'])
                    <tr><td colspan="4">Pezzi nuovi che servono: {{ $l['missing'] }}, valgono almeno</td><td>+{{ $eur($l['new_value']) }}</td></tr>
                    <tr><td colspan="4"><strong>Guadagno in più raggiungendo {{ $num($l['next_from']) }} pezzi</strong></td><td><strong>+{{ $eur($l['gain']) }}</strong></td></tr>
                @endunless
                </tbody>
            </table></div>
            <p class="ef-muted">Scaglioni{{ count($l['parts']) > 1 ? ' ('.$l['parts'][0]['label'].')' : '' }}:
                @foreach ($l['parts'][0]['tiers'] as $t){{ $t['range'] }} → {{ $money($t['amount']) }}@if ($t['mnp']) (+{{ $money($t['mnp']) }} portab.)@endif @if ($t['bonus']) (premio {{ $money($t['bonus']) }})@endif{{ $loop->last ? '' : ' · ' }}@endforeach.
                {{ $l['mode'] === 'progressive' ? 'Progressivo: ogni pezzo prende l\'importo dello scaglione in cui cade.' : 'Retroattivo: raggiunta la soglia, il nuovo importo vale per tutti i pezzi del mese.' }}
                @if (count($l['parts']) > 1) Le voci contano insieme per lo scaglione. @endif
            </p>
        </details>
    </div>
    @endforeach
</section>
@endforeach
{{ $dealers->links() }}
<p class="ef-muted">Contano le pratiche in "OK Attivazione" con data di stipula nel mese. Il valore dei pezzi nuovi è calcolato senza portabilità né maggiorazioni (se ci sono, si guadagna di più).</p>
@endif
@endsection
