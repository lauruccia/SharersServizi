@extends('layouts.area')
@section('title', 'Confronti salvati')

@php
    $C = \App\Models\BillComparison::class;
    $isDealer = auth()->user()->role === 'dealer';
@endphp

@section('content')
<div class="cr-head">
    <h1>Confronti salvati</h1>
    @include('comparator.tabs')
</div>
<p class="ef-muted">{{ ['dealer' => 'I confronti del tuo negozio e quelli che il tuo agente ha preparato per te.', 'agent' => 'I tuoi confronti e quelli dei tuoi dealer.', 'capoarea' => 'I tuoi confronti e quelli della tua struttura.'][auth()->user()->role] ?? 'I confronti di tutta la rete.' }}</p>

<div class="cr-kpis">
    <div class="cr-kpi"><small>Salvati questo mese</small><strong>{{ $stats['month'] }}</strong></div>
    <div class="cr-kpi"><small>Salvati in tutto</small><strong>{{ $stats['total'] }}</strong></div>
    <div class="cr-kpi"><small>Diventati contratto</small><strong>{{ $stats['contracts'] }}</strong><em>documenti inviati partendo dal confronto</em></div>
</div>

@if ($stats['total'] > 0)
    @include('partials.list-search', ['action' => route('comparator.saved'), 'q' => $q, 'placeholder' => $isDealer ? 'Nome del cliente' : 'Cliente, dealer o autore', 'total' => $comparisons->total(),
        'selects' => [['name' => 'tipo', 'label' => 'Tipo di cliente', 'options' => \App\Services\BillComparator::SEGMENTS, 'value' => $segment, 'all' => 'Tutti']]])
@endif
@if ($comparisons->isEmpty())
    <div class="ef-empty">{{ $stats['total'] ? 'Nessun confronto con questi filtri.' : 'Ancora nessun confronto salvato.' }} <a class="ef-link" href="{{ route('tools.comparatore') }}">Fai un confronto →</a></div>
@else
    <div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
        <thead><tr><th>Cliente</th><th>Data</th><th>Servizi</th><th>Risparmio l'anno</th>@unless ($isDealer)<th>Dealer</th>@endunless<th>Fatto da</th><th></th></tr></thead>
        <tbody>
        @foreach ($comparisons as $c)
            <tr>
                <td><strong>{{ $c->title() }}</strong><div class="ef-muted">{{ $c->segmentLabel() }}</div></td>
                <td>{{ $c->created_at->format('d/m/Y') }}</td>
                <td>{{ $c->servicesLabel() }}</td>
                <td>@if ($c->year_saving === null) — @else<strong class="{{ $c->year_saving >= 0 ? 'ef-good' : 'ef-risk' }}">{{ $C::euro((float) $c->year_saving) }}</strong>@endif</td>
                @unless ($isDealer)<td>{{ $c->dealer?->business_name ?? '—' }}</td>@endunless
                <td>{{ $c->user?->name ?? '—' }}@if ($c->contract_request_id)<div><span class="ef-badge ef-badge--ok">contratto inviato</span></div>@endif</td>
                <td><a class="ef-link" href="{{ route('comparator.show', $c) }}">Apri</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    {{ $comparisons->links() }}
@endif
@endsection
