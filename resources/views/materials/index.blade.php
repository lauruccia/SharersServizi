@extends('layouts.area')
@section('title', 'Materiali')

@section('content')
<h1>Materiali</h1>
<p>Moduli, grafiche, listini, guide e video da scaricare. Cerca per nome o filtra per tipo e operatore: dal telefono il pulsante <strong>Scarica</strong> salva il file, <strong>Condividi</strong> lo manda su WhatsApp o per email.</p>

<form class="ef-filter ef-card ef-mat-filter" method="get" action="{{ route('materials.index') }}">
    @if ($kind)<input type="hidden" name="tipo" value="{{ $kind }}">@endif
    <div class="ef-filter__field ef-mat-filter__q">
        <label for="q">Cerca</label>
        <input class="ef-input" id="q" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Per esempio: locandina, recesso, listino">
    </div>
    @if (count($operators) > 1)
        <div class="ef-filter__field">
            <label for="operatore">Operatore</label>
            <select class="ef-input" id="operatore" name="operatore" onchange="this.form.submit()">
                <option value="">Tutti</option>
                @foreach ($operators as $key => $label)<option value="{{ $key }}" @selected($operator === $key)>{{ $label }}</option>@endforeach
                <option value="generali" @selected($operator === 'generali')>Generali Effepi</option>
            </select>
        </div>
    @endif
    <div class="ef-actions">
        <button class="ef-btn ef-btn--small" type="submit">Cerca</button>
        @if ($filtered)<a class="ef-link" href="{{ route('materials.index') }}">Azzera</a>@endif
    </div>
</form>

<nav class="ef-tabs ef-mat-kinds" aria-label="Tipo di materiale">
    <a class="ef-tab" href="{{ route('materials.index', array_filter(['q' => $q, 'operatore' => $operator])) }}" @unless ($kind) aria-current="page" @endunless>Tutti <span class="ef-mat-count">{{ $total }}</span></a>
    @foreach (\App\Models\Resource::KINDS as $key => $label)
        @if ($counts->get($key) || $kind === $key)
            <a class="ef-tab" href="{{ route('materials.index', array_filter(['tipo' => $key, 'q' => $q, 'operatore' => $operator])) }}" @if ($kind === $key) aria-current="page" @endif>{{ $label }} <span class="ef-mat-count">{{ $counts->get($key, 0) }}</span></a>
        @endif
    @endforeach
</nav>

@if ($items->isEmpty())
    <div class="ef-empty">
        @if ($filtered)
            Nessun materiale trovato con questi filtri. <a class="ef-link" href="{{ route('materials.index') }}">Vedi tutti i materiali</a>
        @else
            Il back office non ha ancora pubblicato materiali: appena li carica li trovi qui.
        @endif
    </div>
@elseif ($filtered)
    <p class="ef-muted">{{ $items->count() === 1 ? '1 materiale' : $items->count().' materiali' }}</p>
    <div class="ef-mat-grid">@foreach ($items as $r)@include('partials.material-card')@endforeach</div>
@else
    @if ($featured->isNotEmpty())
        <section class="ef-block">
            <h2 class="ef-h2-small">In evidenza</h2>
            <div class="ef-mat-grid">@foreach ($featured as $r)@include('partials.material-card')@endforeach</div>
        </section>
    @endif
    @foreach (\App\Models\Resource::KINDS as $key => $label)
        @php($group = $items->where('kind', $key)->where('featured', false))
        @if ($group->isNotEmpty())
            <section class="ef-block" id="tipo-{{ $key }}">
                <h2 class="ef-h2-small">{{ $label }}</h2>
                <div class="ef-mat-grid">@foreach ($group as $r)@include('partials.material-card', ['hideKind' => true])@endforeach</div>
            </section>
        @endif
    @endforeach
@endif

<p class="ef-muted" style="margin-top:24px">Manca qualcosa o un file non si apre?
    @if (in_array(auth()->user()->role, ['dealer', 'agent'], true))<a class="ef-link" href="{{ route('tickets.create') }}">Scrivi al back office</a>@else Scrivi al back office.@endif
</p>
@endsection
