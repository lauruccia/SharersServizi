@extends('layouts.area')
@section('title', 'Area manager: '.($promo->exists ? 'modifica promo' : 'nuova promo'))
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
@php($durations = config('effepi.promo_durations'))
<div class="cr-nethead">
    <h1>{{ $promo->exists ? 'Modifica promo' : ($from ? 'Ripubblica promo' : 'Nuova promo') }}</h1>
    <a class="ef-link" href="{{ route('manager.promos') }}">← Tutte le promo</a>
</div>
<form class="ef-promo-form" method="post" action="{{ $promo->exists ? route('manager.promos.update', $promo) : route('manager.promos.store') }}" enctype="multipart/form-data">
    @csrf
    @if ($from)<input type="hidden" name="from" value="{{ $from->id }}">@endif
    <div class="ef-card">
        <div class="ef-field"><label for="name">Nome del prodotto</label><input class="ef-input" id="name" type="text" name="name" value="{{ old('name', $promo->name) }}" maxlength="255" required></div>
        <div class="ef-cols2" style="gap:12px">
            <div class="ef-field"><label for="price">Prezzo (€, IVA compresa)</label><input class="ef-input" id="price" type="number" name="price" step="0.01" min="0.01" value="{{ old('price', $promo->price) }}" required></div>
            @if ($promo->exists)
                <div class="ef-field"><label for="extend_hours">Scadenza</label>
                    <select class="ef-input" id="extend_hours" name="extend_hours"><option value="">Resta {{ $promo->ends_at->isoFormat('ddd D MMM, HH:mm') }}</option>@foreach ($durations as $h => $label)<option value="{{ $h }}" @selected((int) old('extend_hours') === $h)>Prolunga di {{ $label }}</option>@endforeach</select></div>
            @else
                <div class="ef-field"><label for="duration_hours">Durata, da adesso</label>
                    <select class="ef-input" id="duration_hours" name="duration_hours" required>@foreach ($durations as $h => $label)<option value="{{ $h }}" @selected((int) old('duration_hours', $from?->duration_hours ?? 24) === $h)>{{ $label }}</option>@endforeach</select></div>
            @endif
        </div>
        <div class="ef-field"><label for="category">Categoria (facoltativa)</label><input class="ef-input" id="category" type="text" name="category" value="{{ old('category', $promo->category) }}" maxlength="60" list="promo-categories" placeholder="Per esempio: Smartphone, Elettrodomestici"><div class="ef-muted">Serve a filtrare quando le promo sono tante.</div></div>
        <datalist id="promo-categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
        <div class="ef-field"><label for="description">Descrizione (facoltativa)</label><textarea class="ef-input" id="description" name="description" rows="3" maxlength="500">{{ old('description', $promo->description) }}</textarea></div>
        <div class="ef-field"><label for="photo">Foto del prodotto</label>
            <div class="ef-mat-cell">@if ($promo->photoUrl())<span class="ef-promo-thumb"><img src="{{ $promo->photoUrl() }}" alt="Foto attuale"></span>@endif<input class="ef-input" id="photo" type="file" name="photo" accept="image/jpeg,image/png"></div>
            <div class="ef-muted">JPG o PNG, meglio quadrata e su sfondo chiaro.@if ($promo->photo_path) Se non ne scegli un'altra resta quella attuale.@endif</div></div>
    </div>
    <div class="ef-card">
        @include('manager.partials.promo-audience')
        <button class="ef-btn" type="submit">{{ $promo->exists ? 'Salva le modifiche' : 'Pubblica la promo' }}</button>
    </div>
</form>
@endsection
