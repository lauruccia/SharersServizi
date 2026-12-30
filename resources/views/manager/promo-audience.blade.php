@extends('layouts.area')
@section('title', 'Area manager: destinatari delle promo')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<div class="cr-nethead">
    <h1>Destinatari di {{ $promos->count() }} promo</h1>
    <a class="ef-link" href="{{ route('manager.promos') }}">← Tutte le promo</a>
</div>
<p>{{ $promos->take(8)->pluck('name')->implode(', ') }}@if ($promos->count() > 8) e altre {{ $promos->count() - 8 }}@endif.
@unless ($same) Oggi hanno destinatari diversi: quello che scegli qui li sostituisce per tutte.@endunless</p>
<form class="ef-card" style="max-width:760px" method="post" action="{{ route('manager.promos.audience.save') }}">
    @csrf
    <input type="hidden" name="ids" value="{{ $promos->implode('id', ',') }}">
    @include('manager.partials.promo-audience')
    <button class="ef-btn" type="submit">Salva i destinatari</button>
</form>
@endsection
