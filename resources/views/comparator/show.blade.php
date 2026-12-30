@extends('layouts.area')
@section('title', 'Confronto bollette')
@push('styles')<link rel="stylesheet" href="{{ asset('css/comparatore.css') }}?v={{ filemtime(public_path('css/comparatore.css')) }}">@endpush

@php
    $r = $c->result;
    $euro = fn ($v) => \App\Models\BillComparison::euro($v);
@endphp

@section('content')
<div class="cr-head">
    <h1>{{ $c->title() }}</h1>
    @include('comparator.tabs')
</div>
<p class="ef-muted">{{ $c->segmentLabel() }} · {{ $c->created_at->format('d/m/Y') }} alle {{ $c->created_at->format('H:i') }} · fatto da {{ $c->user?->name ?? '—' }}@if ($c->dealer && $c->dealer->user_id !== $c->user_id) per {{ $c->dealer->business_name }}@endif @if ($phone) · tel. {{ $phone }}@endif</p>

@if ($r['month'] !== null)
    <div class="bc-result @if ($r['month'] < 0) is-neg @endif">
        <p>{{ $r['month'] >= 0 ? 'Risparmio stimato all\'anno' : 'Con le nostre offerte spenderebbe di più, all\'anno' }}</p>
        <p class="bc-result__big">{{ $euro(abs($r['year'])) }}</p>
        <p>{{ $euro(abs($r['month'])) }} al mese @if ($r['percent'] > 0) · −{{ $r['percent'] }}% sulla spesa attuale @endif</p>
    </div>
@endif

<div class="ef-actions ef-block">
    @if ($canSendContract)<a class="ef-btn" href="{{ route('contracts.create', ['confronto' => $c->id]) }}">Passa al contratto</a>@endif
    <a class="ef-btn ef-btn--whatsapp" href="{{ $c->whatsappUrl(auth()->user()) }}" target="_blank" rel="noopener">Manda su WhatsApp</a>
    <a class="ef-btn ef-btn--ghost" href="{{ route('comparator.print', $c) }}" target="_blank" rel="noopener">Stampa o salva in PDF</a>
    <a class="ef-btn ef-btn--ghost" href="{{ route('tools.comparatore', ['da' => $c->id]) }}">Rifai con i prezzi di oggi</a>
</div>

@if ($c->contract_request_id)
    <div class="ef-alert"><strong>Contratto inviato</strong> il {{ $c->contractRequest?->created_at->format('d/m/Y') }}.
        @if ($c->contractRequest?->visibleTo(auth()->user()))<a class="ef-link" href="{{ route(auth()->user()->isBackOffice() ? 'manager.contracts.show' : 'contracts.show', $c->contract_request_id) }}">Apri la pratica →</a>@endif</div>
@elseif (! $canSendContract && $c->dealer)
    <p class="ef-muted">Il contratto lo invia {{ $c->dealer->business_name }}: trova questo confronto nella sua area, in «Confronti salvati».</p>
@endif

<div class="ef-table-wrap ef-table-wrap--cards ef-block"><table class="ef-table ef-table--cards">
    <thead><tr><th>Servizio</th><th>Oggi al mese</th><th>Con noi al mese</th><th>Risparmio al mese</th><th>Risparmio l'anno</th></tr></thead>
    <tbody>
    @foreach ($r['rows'] as $row)
        <tr>
            <td><strong>{{ $row['title'] }}@if ($row['label']) · {{ $row['label'] }}@endif</strong>@if ($row['offer'])<div class="ef-muted">offerta {{ $row['offer'] }}</div>@endif
                @if ($row['detail'])<div class="ef-muted">{{ $row['detail']['period'] }} · {{ \App\Services\ComparatorRates::plain($row['detail']['consumption']) }} {{ $row['detail']['unit'] }}</div>@endif
                @if ($row['note'])<div class="ef-muted">{{ $row['note'] }}</div>@endif</td>
            <td>{{ $euro($row['current']) }}</td>
            <td>{{ $euro($row['new']) }}</td>
            <td><strong class="{{ ($row['save'] ?? 0) >= 0 ? 'ef-good' : 'ef-risk' }}">{{ $euro($row['save']) }}</strong></td>
            <td>{{ $euro($row['save'] === null ? null : $row['save'] * 12) }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
<p class="ef-muted">Calcolato con i prezzi del {{ $c->created_at->format('d/m/Y') }}, IVA esclusa. Per luce e gas riguarda materia energia e quota fissa, non il totale della bolletta.</p>

@if ($c->canBeDeletedBy(auth()->user()))
<form class="ef-block" method="post" action="{{ route('comparator.destroy', $c) }}" data-confirm="Eliminare questo confronto? Non si può recuperare.">@csrf
    <button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina il confronto</button>
</form>
@endif
@endsection
