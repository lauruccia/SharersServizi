@extends('layouts.area')
@section('title', 'Area manager: segnalazioni')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<h1>Segnalazioni</h1>
<p>Prima quelle in attesa di risposta.</p>
<nav class="ef-tabs" aria-label="Tipo di segnalazione">
    <a class="ef-tab" href="{{ route('manager.tickets', array_filter(['stato' => $state, 'q' => $q])) }}" @if (! $category) aria-current="page" @endif>Tutte</a>
    @foreach ($categories as $key => $label)
        <a class="ef-tab" href="{{ route('manager.tickets', array_filter(['tipo' => $key, 'stato' => $state, 'q' => $q])) }}" @if ($category === $key) aria-current="page" @endif>{{ $label }}@if ($openByCategory[$key] ?? 0) <span class="ef-count">{{ $openByCategory[$key] }}</span>@endif</a>
    @endforeach
</nav>
@include('partials.list-search', [
    'action' => route('manager.tickets'), 'q' => $q, 'keep' => ['tipo' => $category],
    'placeholder' => 'Oggetto, testo, nome o negozio',
    'selects' => [['name' => 'stato', 'label' => 'Stato', 'all' => 'Tutti', 'value' => $state,
        'options' => collect(\App\Http\Controllers\Manager\TicketController::STATES)->map(fn ($l, $k) => $l.' ('.($byState[$k] ?? 0).')')->all()]],
    'total' => $tickets->total(),
])
@if ($tickets->isEmpty())
    <div class="ef-empty">{{ $category || $state || $q !== '' ? 'Nessuna segnalazione con questi filtri.' : 'Nessuna segnalazione.' }}</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Aggiornata</th><th>Oggetto</th><th>Da</th><th>Dealer</th><th>Tipo</th><th>Stato</th></tr></thead>
    <tbody>
    @foreach ($tickets as $t)
        <tr>
            <td>{{ $t->last_message_at->format('d/m/Y H:i') }}</td>
            <td><a class="ef-link" href="{{ route('tickets.show', $t) }}">{{ $t->subject }}</a></td>
            <td>{{ $t->user->name }}</td>
            <td>{{ $t->dealer?->business_name ?? '—' }}</td>
            <td>{{ $t->categoryLabel() }}</td>
            <td><span class="ef-badge {{ $t->status === 'open' ? 'ef-badge--warn' : ($t->status === 'answered' ? 'ef-badge--ok' : '') }}">{{ $t->statusLabel() }}</span></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $tickets->links() }}
@endif
@endsection
