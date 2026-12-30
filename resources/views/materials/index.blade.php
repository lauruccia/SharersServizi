@extends('layouts.area')
@section('title', 'Materiali')

@section('content')
@php
    $keepOp = array_filter(['operatore' => $operator, 'q' => $q]);
    $keepKind = array_filter(['tipo' => $kind, 'q' => $q]);
    $opTabs = collect($operators)->filter(fn ($l, $k) => $operatorCounts->get($k) || $operator === $k);
@endphp
<div class="cr-head">
    <h1>Materiali</h1>
    <x-page-help>Moduli, grafiche, listini, guide e video da scaricare. Scegli l'operatore e il tipo, oppure cerca per nome: dal telefono <strong>Scarica</strong> salva il file, <strong>Condividi</strong> lo manda su WhatsApp o per email.</x-page-help>
<form class="ef-filter ef-filter--bare ef-mat-filter" method="get" action="{{ route('materials.index') }}" role="search">
    @if ($kind)<input type="hidden" name="tipo" value="{{ $kind }}">@endif
    @if ($operator)<input type="hidden" name="operatore" value="{{ $operator }}">@endif
    <div class="ef-filter__field ef-mat-filter__q">
        <input class="ef-input" id="q" type="search" aria-label="Cerca nei materiali" name="q" value="{{ $q }}" maxlength="100" placeholder="Per esempio: locandina, recesso, listino">
    </div>
    <div class="ef-actions">
        <button class="ef-btn ef-btn--small" type="submit">Cerca</button>
        @if ($filtered)<a class="ef-link" href="{{ route('materials.index') }}">Azzera</a>@endif
    </div>
</form>
</div>

{{-- Operatori: una scheda per ognuno che ha materiali, più i materiali generali di Effepi. --}}
@if ($opTabs->count() + ($operatorCounts->get('generali') ? 1 : 0) > 1)
    <nav class="ef-mat-ops" aria-label="Operatore">
        <a class="ef-mat-op" href="{{ route('materials.index', $keepKind) }}" @unless ($operator) aria-current="page" @endunless>Tutti gli operatori <span class="ef-mat-count">{{ $operatorCounts->sum() }}</span></a>
        @foreach ($opTabs as $key => $label)
            <a class="ef-mat-op" href="{{ route('materials.index', $keepKind + ['operatore' => $key]) }}" @if ($operator === $key) aria-current="page" @endif>{{ $label }} <span class="ef-mat-count">{{ $operatorCounts->get($key, 0) }}</span></a>
        @endforeach
        @if ($operatorCounts->get('generali') || $operator === 'generali')
            <a class="ef-mat-op" href="{{ route('materials.index', $keepKind + ['operatore' => 'generali']) }}" @if ($operator === 'generali') aria-current="page" @endif>Generali Effepi <span class="ef-mat-count">{{ $operatorCounts->get('generali', 0) }}</span></a>
        @endif
    </nav>
@endif

<div class="ef-mat-bar">
    <nav class="ef-tabs ef-mat-kinds" aria-label="Tipo di materiale">
        <a class="ef-tab" href="{{ route('materials.index', $keepOp) }}" @unless ($kind) aria-current="page" @endunless>Tutti <span class="ef-mat-count">{{ $total }}</span></a>
        @foreach (\App\Models\Resource::KINDS as $key => $label)
            @if ($counts->get($key) || $kind === $key)
                <a class="ef-tab" href="{{ route('materials.index', $keepOp + ['tipo' => $key]) }}" @if ($kind === $key) aria-current="page" @endif>{{ $label }} <span class="ef-mat-count">{{ $counts->get($key, 0) }}</span></a>
            @endif
        @endforeach
    </nav>
    <div class="ef-mat-view" role="group" aria-label="Vista" data-mat-view hidden>
        <button type="button" data-view="schede" aria-pressed="true">Schede</button>
        <button type="button" data-view="elenco" aria-pressed="false">Elenco</button>
    </div>
</div>

<div class="ef-mat-list" data-mat-list>
@if ($items->isEmpty())
    <div class="ef-empty">
        @if ($filtered)
            Nessun materiale trovato con questi filtri. <a class="ef-link" href="{{ route('materials.index') }}">Vedi tutti i materiali</a>
        @else
            Il back office non ha ancora pubblicato materiali: appena li carica li trovi qui.
        @endif
    </div>
@elseif ($paged)
    <p class="ef-muted">{{ $items->total() === 1 ? '1 materiale' : $items->total().' materiali' }}@if ($items->lastPage() > 1) · pagina {{ $items->currentPage() }} di {{ $items->lastPage() }}@endif</p>
    <div class="ef-mat-grid">@foreach ($items as $r)@include('partials.material-card', ['hideKind' => (bool) $kind])@endforeach</div>
    {{ $items->links() }}
@else
    @if ($featured->isNotEmpty())
        <section class="ef-block">
            <h2 class="ef-h2-small">In evidenza</h2>
            <div class="ef-mat-grid">@foreach ($featured->take(\App\Http\Controllers\MaterialController::SECTION_SIZE) as $r)@include('partials.material-card')@endforeach</div>
        </section>
    @endif
    @foreach (\App\Models\Resource::KINDS as $key => $label)
        @php($group = $items->where('kind', $key)->where('featured', false))
        @if ($group->isNotEmpty())
            <section class="ef-block" id="tipo-{{ $key }}">
                <div class="ef-mat-sechead">
                    <h2 class="ef-h2-small">{{ $label }} <span class="ef-mat-count">{{ $counts->get($key, 0) }}</span></h2>
                    @if ($counts->get($key, 0) > \App\Http\Controllers\MaterialController::SECTION_SIZE)
                        <a class="ef-link" href="{{ route('materials.index', $keepOp + ['tipo' => $key]) }}">Vedi tutti ({{ $counts->get($key) }}) →</a>
                    @endif
                </div>
                <div class="ef-mat-grid">@foreach ($group->take(\App\Http\Controllers\MaterialController::SECTION_SIZE) as $r)@include('partials.material-card', ['hideKind' => true])@endforeach</div>
            </section>
        @endif
    @endforeach
@endif
</div>

<p class="ef-muted" style="margin-top:24px">Manca qualcosa o un file non si apre?
    @if (in_array(auth()->user()->role, ['dealer', 'agent'], true))<a class="ef-link" href="{{ route('tickets.create') }}">Scrivi al back office</a>@else Scrivi al back office.@endif
</p>
@endsection
