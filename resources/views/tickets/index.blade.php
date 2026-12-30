@extends('layouts.area')
@section('title', 'Segnalazioni')

@section('content')
<p><a class="ef-link" href="{{ route(auth()->user()->homeRoute()) }}">← Torna all'area riservata</a></p>
<div class="cr-head">
<h1>Segnalazioni</h1>
<div class="ef-actions cr-head__actions"><a class="ef-btn ef-btn--small" href="{{ route('tickets.create') }}">Nuova segnalazione</a>
@if (auth()->user()->role === 'dealer')<a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('contracts.index') }}">Invio documenti per contratti</a>@endif</div>
</div>
@if ($tickets->total() || $state || $q !== '')
<div class="cr-netbar">
<nav class="ef-tabs" aria-label="Stato">
    <a class="ef-tab" href="{{ route('tickets.index', array_filter(['q' => $q])) }}" @unless ($state) aria-current="page" @endunless>Tutte</a>
    @foreach (\App\Http\Controllers\Manager\TicketController::STATES as $key => $label)
        <a class="ef-tab" href="{{ route('tickets.index', array_filter(['stato' => $key, 'q' => $q])) }}" @if ($state === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@include('partials.list-search', ['action' => route('tickets.index'), 'q' => $q, 'keep' => ['stato' => $state], 'placeholder' => 'Oggetto, testo o negozio'])
</div>
@endif
@if ($tickets->isEmpty())
    <div class="ef-empty">{{ $state || $q !== '' ? 'Nessuna segnalazione con questi filtri.' : 'Non hai ancora aperto segnalazioni.' }}</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Ultimo aggiornamento</th><th>Oggetto</th><th>Tipo</th><th>Dealer</th><th>Stato</th></tr></thead>
    <tbody>
    @foreach ($tickets as $t)
        <tr>
            <td>{{ $t->last_message_at->format('d/m/Y H:i') }}</td>
            <td><a class="ef-link" href="{{ route('tickets.show', $t) }}">{{ $t->subject }}</a></td>
            <td>{{ $t->categoryLabel() }}</td>
            <td>{{ $t->dealer?->business_name ?? '—' }}</td>
            <td><span class="ef-badge {{ $t->status === 'answered' ? 'ef-badge--ok' : ($t->status === 'open' ? 'ef-badge--warn' : '') }}">{{ $t->statusLabel() }}</span></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $tickets->links() }}
@endif
@endsection
