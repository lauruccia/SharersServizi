@extends('layouts.area')
@section('title', 'Negozi dello storico')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<p><a class="ef-link" href="{{ route('manager.analysis') }}">← Analisi portafoglio</a></p>
<h1>Negozi dello storico</h1>
<p>Lo storico del cliente contiene {{ $total }} negozi, {{ $unlinked }} da abbinare. Quelli con lo stesso nome di un dealer si abbinano da soli; gli altri si scelgono qui. Se il negozio non è nel portale lascialo senza dealer e indica solo l'agente.</p>
<form class="ef-actions ef-block" method="get">
    <input class="ef-input" type="search" name="q" value="{{ $q }}" placeholder="Negozio o comune" aria-label="Cerca negozio o comune" style="width:auto;min-width:240px">
    <label class="ef-check"><input type="checkbox" name="tutti" value="1" @checked($all)> anche quelli già abbinati</label>
    <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Cerca</button>
</form>
@if ($shops->isEmpty())
    <div class="ef-empty">Nessun negozio {{ $all || $q !== '' ? 'trovato' : 'da abbinare' }}.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Negozio dello storico</th><th>Dealer nel portale</th><th>Agente</th><th></th></tr></thead><tbody>
    @foreach ($shops as $s)
        <tr>
            <td data-label="Negozio"><strong>{{ $s->name }}</strong><br><span class="ef-muted">{{ collect([$s->city, $s->region])->filter()->implode(' · ') }}@unless ($s->in_dashboard) · non più in cruscotto @endunless</span></td>
            <td data-label="Dealer"><select class="ef-input" name="dealer_id" form="shop-{{ $s->id }}" aria-label="Dealer di {{ $s->name }}">
                <option value="">Nessuno</option>
                @if ($s->dealer)<option value="{{ $s->dealer_id }}" selected>{{ $s->dealer->business_name }}</option>@endif
                @foreach ($dealers as $d)<option value="{{ $d->id }}">{{ $d->business_name }}</option>@endforeach
            </select></td>
            <td data-label="Agente"><input class="ef-input" name="agent_name" form="shop-{{ $s->id }}" maxlength="120" value="{{ $s->agent_name }}" aria-label="Agente di {{ $s->name }}">
                @if ($s->dealer?->agent)<span class="ef-muted">nel portale: {{ $s->dealer->agent->user?->name }}</span>@endif</td>
            <td class="ef-td-actions"><form id="shop-{{ $s->id }}" method="post" action="{{ route('manager.analysis.link', $s) }}">@csrf<button class="ef-btn ef-btn--small" type="submit">Salva</button></form></td>
        </tr>
    @endforeach
    </tbody></table></div>
{{ $shops->links('vendor.pagination.ef') }}
@endif
@endsection
