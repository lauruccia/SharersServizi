@extends('layouts.area')
@section('title', 'Area manager: storni')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $query = array_filter(['fonte' => $source] + $filters);
@endphp

@section('content')
<div class="cr-head">
    <h1>Storni</h1>
    <x-page-help>@if ($source === 'effepi') Gli storni che Optima mette nell'invito a fatturare di Effepi: sono le righe negative degli inviti caricati in <a class="ef-link" href="{{ route('manager.invoices') }}">Fatture Optima</a>. Il mese è quello dell'invito, anche se il contratto stornato è di un mese prima. In quel mese il portale toglie anche i compensi che il contratto aveva dato: al dealer il compenso del contratto, all'agente e al capoarea la provvigione a pezzo.
@else Gli importi che Optima ha tolto ai dealer: sono le righe negative degli <a class="ef-link" href="{{ route('manager.optima-invites') }}">inviti Optima ai dealer</a> caricati. Servono per il confronto: ai compensi si tolgono solo gli storni dell'invito di Effepi. @endif</x-page-help>
<nav class="ef-tabs" aria-label="A chi sono stati fatti">
    @foreach (\App\Services\ReversalReport::SOURCES as $key => $label)
        <a class="ef-tab" href="{{ route('manager.reversals', $key === 'effepi' ? [] : ['fonte' => $key]) }}" @if ($source === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
    @if ($rows->isNotEmpty())
    <div class="ef-actions cr-head__actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.reversals', $query + ['formato' => 'xlsx']) }}">Scarica Excel</a>
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.reversals', $query + ['formato' => 'csv']) }}">CSV</a>
    </div>
    @endif
</div>

<form class="ef-card ef-filters ef-filters--pairs" method="get" action="{{ route('manager.reversals') }}">
    @if ($source !== 'effepi')<input type="hidden" name="fonte" value="{{ $source }}">@endif
    @foreach (['mese' => ['Invito di', $options['mesi'], 'Tutti'], 'dealer' => ['Dealer', $options['dealer'], 'Tutti'], 'agente' => ['Agente', $options['agenti'], 'Tutti'], 'motivo' => ['Motivo', array_combine($options['motivi'], $options['motivi']), 'Tutti']] as $key => [$label, $choices, $all])
        <div class="ef-field"><label for="f-{{ $key }}">{{ $label }}</label><select class="ef-input" id="f-{{ $key }}" name="{{ $key }}"><option value="">{{ $all }}</option>
            @foreach ($choices as $value => $text)<option value="{{ $value }}" @selected((string) $filters[$key] === (string) $value)>{{ $text }}</option>@endforeach</select></div>
    @endforeach
    <div class="ef-filters__go"><button class="ef-btn ef-btn--small" type="submit">Filtra</button>
        @if (array_filter($filters))<a class="ef-link ef-small" href="{{ route('manager.reversals', $source === 'effepi' ? [] : ['fonte' => $source]) }}">Azzera</a>@endif</div>
</form>

@if ($rows->isEmpty())
    <div class="ef-empty">{{ array_filter($filters) ? 'Nessuno storno con questi filtri.' : 'Nessuno storno nei file caricati.' }}</div>
@else
<div class="cr-kpis">
    <div class="cr-kpi cr-kpi--accent"><small>{{ array_filter($filters) ? 'Totale con questi filtri' : 'Totale storni' }}</small><strong class="is-risk">{{ $eur($total) }}</strong><em>{{ $rows->count() }} {{ $rows->count() === 1 ? 'riga' : 'righe' }}</em></div>
    <div class="cr-kpi"><small>Dal 1° gennaio, senza filtri</small><strong>{{ $eur($yearTotal) }}</strong><em>negli inviti del {{ now()->year }}</em></div>
    @if ($effects)<div class="cr-kpi"><small>Compensi tolti ai dealer</small><strong>{{ $eur($takenFromDealers) }}</strong><em>per i contratti stornati</em></div>@endif
    <div class="cr-kpi"><small>Motivo che pesa di più</small><strong style="font-size:1.1rem">{{ $byReason->first()['label'] }}</strong><em>{{ $byReason->first()['count'] }} {{ $byReason->first()['count'] === 1 ? 'storno' : 'storni' }}, {{ $eur($byReason->first()['cents']) }}</em></div>
</div>
<div class="ef-cols3 ef-block">
    @foreach (['Per motivo' => $byReason, 'Per dealer (primi 10)' => $byDealer, 'Per invito' => $byMonth] as $title => $groups)
        <div class="ef-card"><h3>{{ $title }}</h3>
            @foreach ($groups as $g)<div class="ef-order-line ef-order-line--split"><span>{{ $g['label'] }} <span class="ef-muted">· {{ $g['count'] }}</span></span><strong>{{ $eur($g['cents']) }}</strong></div>@endforeach
        </div>
    @endforeach
</div>
<div class="ef-table-wrap ef-table-wrap--cards ef-block"><table class="ef-table ef-table--cards">
    <thead><tr><th>Invito</th><th>Dealer</th><th>Agente</th><th>Contratto</th><th>Cliente</th><th>Tipo</th><th>Motivo</th><th>Importo</th>@if ($effects)<th>Tolto al dealer</th>@endif</tr></thead>
    <tbody>
    @foreach ($rows as $r)
        <tr>
            <td data-label="Invito">{{ $r['month']->format('m/Y') }}</td>
            <td data-label="Dealer">{{ $r['dealer'] }}@unless ($r['dealer_id'])<br><span class="ef-muted">non abbinato</span>@endunless</td>
            <td data-label="Agente">{{ $r['agent'] }}</td>
            <td data-label="Contratto">{{ $r['contract'] ?: '—' }}@if ($r['signed_at'])<br><span class="ef-muted">stipulato il {{ $r['signed_at']->format('d/m/Y') }}</span>@endif</td>
            <td data-label="Cliente">{{ $r['customer'] ?: '—' }}</td>
            <td data-label="Tipo">{{ $r['type'] }}</td>
            <td data-label="Motivo">{{ $r['reason'] }}</td>
            <td data-label="Importo"><strong>{{ $eur($r['cents']) }}</strong></td>
            @if ($effects)@php($fx = $effects->get($r['id']))<td data-label="Tolto al dealer">@if (($fx['state'] ?? '') === 'applied'){{ $eur($fx['cents']) }}@else<span class="ef-muted">{{ \App\Services\ReversalReport::effectNote($fx) }}</span>@endif</td>@endif
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
@endsection
