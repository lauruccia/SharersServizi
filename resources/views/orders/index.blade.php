@extends('layouts.area')
@section('title', 'Ordini')

@php
    $euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
@endphp

@section('content')
<div class="ef-shop">
    <div class="cr-head">
        <h1>Ordini</h1>
        @if ($canOrder)<div class="ef-actions cr-head__actions"><a class="ef-btn ef-btn--small" href="{{ route('orders.shop') }}">Nuovo ordine</a></div>@endif
    </div>
    <p class="ef-muted">{{ ['agent' => 'Gli ordini dei dealer del tuo portafoglio.', 'capoarea' => 'Gli ordini dei dealer dei tuoi agenti.'][auth()->user()->role] ?? 'Gli ordini del tuo negozio.' }}</p>

    <div class="cr-netbar">
    <nav class="ef-tabs" aria-label="Filtra gli ordini">
        <a class="ef-tab" href="{{ route('orders.index', array_filter(['q' => $q])) }}" @if (! $filter) aria-current="page" @endif>Tutti</a>
        <a class="ef-tab" href="{{ route('orders.index', array_filter(['vista' => 'da-pagare', 'q' => $q])) }}" @if ($filter === 'da-pagare') aria-current="page" @endif>Da pagare</a>
        <a class="ef-tab" href="{{ route('orders.index', array_filter(['vista' => 'in-viaggio', 'q' => $q])) }}" @if ($filter === 'in-viaggio') aria-current="page" @endif>In viaggio</a>
    </nav>

    @if ($pages->total() > 10 || $q !== '')
        @include('partials.list-search', ['action' => route('orders.index'), 'q' => $q, 'keep' => ['vista' => $filter],
            'placeholder' => auth()->user()->role === 'dealer' ? 'Numero d\'ordine' : 'Numero d\'ordine o negozio', 'total' => $pages->total()])
    @endif
    </div>
    @if ($groups->isEmpty())
        <div class="ef-empty">{{ $filter || $q !== '' ? 'Nessun ordine con questi filtri.' : 'Ancora nessun ordine.' }}@if ($canOrder && ! $filter) <a class="ef-link" href="{{ route('orders.shop') }}">Fai il primo ordine →</a>@endif</div>
    @else
        <ul class="ef-orders">
            @foreach ($groups as $ref => $group)
                @php
                    $first = $group->first();
                    $isNew = $newRefs->contains($ref);
                    $live = $group->reject->isCancelled();
                    $paid = $live->isNotEmpty() && $live->every->isPaid();
                    $status = $live->isEmpty() ? 'Annullato' : ($live->every(fn ($o) => $o->status === 'consegnato') ? 'Consegnato' : ($live->contains(fn ($o) => in_array($o->status, ['spedito', 'consegnato'], true)) ? 'Spedito' : 'Ricevuto'));
                    $pieces = $group->flatMap->items->sum('quantity');
                @endphp
                <li>
                    <a class="ef-orders__item" href="{{ route('orders.group', $ref) }}">
                        <span class="ef-orders__main">
                            <strong>{{ $ref }}@if ($isNew) <span class="ef-count ef-count--new">nuovo</span>@endif</strong>
                            <span class="ef-muted">{{ $first->order_date->format('d/m/Y') }}@if (auth()->user()->role !== 'dealer') · {{ $first->business_name }}@endif @if ($isNew) · inserito da {{ $first->user?->name ?? 'Effepi' }}@endif</span>
                            <span class="ef-small">{{ $group->map->typeLabel()->unique()->implode(' + ') }} · {{ $pieces }} {{ $pieces === 1 ? 'pezzo' : 'pezzi' }}</span>
                        </span>
                        <span class="ef-orders__side">
                            <strong>{{ $euro($live->sum(fn ($o) => (float) $o->total)) }}</strong>
                            <span class="ef-badge {{ $paid ? 'ef-badge--ok' : 'ef-badge--warn' }}">{{ $paid ? 'pagato' : ($live->isEmpty() ? 'annullato' : 'da pagare') }}</span>
                            <span class="ef-muted ef-small">{{ $status }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $pages->links() }}
    @endif
</div>
@endsection
