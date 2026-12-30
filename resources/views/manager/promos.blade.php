@extends('layouts.area')
@section('title', 'Area manager: Promo Dedicate')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
@php
    $keep = array_filter($filters);
    $durations = config('effepi.promo_durations');
    $on = $state === 'attive';
@endphp
<div class="cr-nethead">
    <h1>Promo Dedicate</h1>
    <nav class="ef-tabs" aria-label="Sezioni">
        <a class="ef-tab" href="{{ route('manager.promos', $keep) }}" @if ($section === 'promo' && $on) aria-current="page" @endif>In corso <span class="ef-mat-count">{{ $counts['attive'] }}</span></a>
        <a class="ef-tab" href="{{ route('manager.promos', $keep + ['stato' => 'scadute']) }}" @if ($section === 'promo' && ! $on) aria-current="page" @endif>Scadute <span class="ef-mat-count">{{ $counts['scadute'] }}</span></a>
        <a class="ef-tab" href="{{ route('manager.promos', ['sezione' => 'catalogo']) }}" @if ($section === 'catalogo') aria-current="page" @endif>Vetrina Sharers</a>
    </nav>
    @if ($section === 'promo')<a class="ef-btn" href="{{ route('manager.promos.create') }}">+ Nuova promo</a>@endif
</div>

@if ($section === 'promo')
@if ($total)
<form class="ef-promo-filters" method="get" action="{{ route('manager.promos') }}" role="search">
    @unless ($on)<input type="hidden" name="stato" value="scadute">@endunless
    <input class="ef-input" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cerca per nome, categoria o descrizione" aria-label="Cerca">
    <select class="ef-input" name="categoria" aria-label="Categoria" onchange="this.form.submit()"><option value="">Tutte le categorie</option>@foreach ($categories as $c)<option @selected($filters['categoria'] === $c)>{{ $c }}</option>@endforeach</select>
    <select class="ef-input" name="destinatari" aria-label="Destinatari" onchange="this.form.submit()"><option value="">Tutti i destinatari</option>@foreach (\App\Http\Controllers\Manager\PromoController::AUDIENCE_FILTERS as $k => $label)<option value="{{ $k }}" @selected($filters['destinatari'] === $k)>{{ $label }}</option>@endforeach</select>
    <select class="ef-input" name="ordina" aria-label="Ordina per" onchange="this.form.submit()">@foreach (\App\Services\PromoBoard::SORTS as $k => $label)<option value="{{ $k === 'scadenza' ? '' : $k }}" @selected($filters['ordina'] === ($k === 'scadenza' ? '' : $k))>{{ $k === 'scadenza' && ! $on ? 'Ultime scadute' : $label }}</option>@endforeach</select>
    <div class="ef-actions"><button class="ef-btn ef-btn--small" type="submit">Cerca</button>@if ($filtered)<a class="ef-link" href="{{ route('manager.promos', array_filter(['stato' => $on ? null : 'scadute'])) }}">Azzera</a>@endif</div>
</form>
@endif

@if ($promos->isEmpty())
    <div class="ef-empty">@if ($filtered)Nessuna promo con questi filtri.@elseif ($on)Nessuna promo in corso. <a class="ef-link" href="{{ route('manager.promos.create') }}">Pubblica la prima</a>@else Nessuna promo scaduta.@endif</div>
@else
    {{-- Azioni sulle promo spuntate: compare appena metti una spunta. --}}
    <form class="ef-mat-bulk" method="post" action="{{ route('manager.promos.bulk') }}" data-mat-bulk hidden>
        @csrf
        <input type="hidden" name="ids">
        <strong data-mat-count role="status"></strong>
        @if ($on)<button class="ef-btn ef-btn--small" type="submit" name="azione" value="destinatari">Cambia destinatari</button>@endif
        <span class="ef-mat-bulk__pair"><select class="ef-input ef-input--small" name="ore" aria-label="Durata"><option value="">{{ $on ? 'Prolunga di…' : 'Ripubblica per…' }}</option>@foreach ($durations as $h => $label)<option value="{{ $h }}">{{ $label }}</option>@endforeach</select><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="{{ $on ? 'prolunga' : 'ripubblica' }}">{{ $on ? 'Prolunga' : 'Ripubblica' }}</button></span>
        <span class="ef-mat-bulk__pair"><input class="ef-input ef-input--small" name="categoria" list="promo-categories" maxlength="60" placeholder="Categoria" aria-label="Categoria"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="categoria">Applica</button></span>
        @if ($on)<button class="ef-btn ef-btn--small ef-btn--danger" type="submit" name="azione" value="chiudi" data-confirm="Chiudere subito le promo selezionate? Spariranno dalle aree di chi le vede.">Chiudi ora</button>@endif
        <button class="ef-link" type="button" data-mat-clear>Deseleziona</button>
        <datalist id="promo-categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
    </form>

    <div class="ef-table-wrap ef-table-wrap--cards" data-server-now="{{ now()->toIso8601String() }}">
    <table class="ef-table ef-table--cards ef-table--compact ef-mat-table ef-promo-table">
        <thead><tr>
            <th class="ef-mat-table__check"><input type="checkbox" data-mat-all aria-label="Seleziona tutte quelle della pagina"></th>
            <th>Promo</th><th class="ef-number">Prezzo</th><th>Destinatari</th><th>{{ $on ? 'Scade tra' : 'Scaduta il' }}</th><th></th>
        </tr></thead>
        <tbody>
        @foreach ($promos as $p)
            <tr @if ($on) data-ends-at="{{ $p->ends_at->toIso8601String() }}" @endif>
                <td class="ef-mat-table__check" data-label=""><input type="checkbox" value="{{ $p->id }}" data-mat-row aria-label="Seleziona {{ $p->name }}"></td>
                <td>
                    <div class="ef-mat-cell">
                        <span class="ef-promo-thumb">@if ($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="" loading="lazy">@endif</span>
                        <div class="ef-mat-cell__text"><strong>{{ $p->name }}</strong>@if ($p->category)<span class="ef-muted">{{ $p->category }}</span>@endif</div>
                    </div>
                </td>
                <td class="ef-number"><strong>{{ number_format($p->price, 2, ',', '.') }} €</strong></td>
                <td class="ef-promo-who">
                    <span class="ef-mat__tags">@foreach (\App\Support\PromoAudience::labels($p->audience, $choices, $lines) as $label)<span class="ef-badge @if ($p->audience) ef-badge--warn @endif">{{ $label }}</span>@endforeach</span>
                    <span class="ef-muted">{{ \App\Support\PromoAudience::reachText($reach[$p->id]) }}</span>
                </td>
                <td class="ef-promo-when">@if ($on)<strong data-clock>{{ $p->ends_at->diffForHumans() }}</strong><br><span class="ef-muted">{{ $p->ends_at->isoFormat('ddd D MMM, HH:mm') }}</span>@else{{ $p->ends_at->format('d/m/Y H:i') }}@endif</td>
                <td class="ef-td-actions"><div class="ef-actions">
                    @if ($on)
                        <a class="ef-btn ef-btn--small" href="{{ route('manager.promos.edit', $p) }}">Modifica</a>
                        <form class="ef-inline-form" method="post" action="{{ route('manager.promos.close', $p) }}" data-confirm="Chiudere subito la promo? Sparirà dalle aree di chi la vede.">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Chiudi</button></form>
                    @else
                        <a class="ef-btn ef-btn--small" href="{{ route('manager.promos.create', ['da' => $p->id]) }}">Ripubblica</a>
                    @endif
                </div></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    {{ $promos->links() }}
@endif
@else
<form class="ef-card" method="post" action="{{ route('manager.showcase.save') }}" enctype="multipart/form-data">
    @csrf
    <h3>Dal catalogo Sharers</h3>
    <p>I tre prodotti che dealer, agenti e capoarea vedono sotto le Promo Dedicate: il pulsante "Vedi su sharers.it" apre il link che inserisci qui.</p>
    @foreach ($showcase as $position => $product)
        <div class="ef-cols3">
            <div class="ef-field">
                <label for="sp-name-{{ $position }}">Nome del prodotto {{ $position }}</label>
                <input class="ef-input" id="sp-name-{{ $position }}" type="text" name="products[{{ $position }}][name]" value="{{ old("products.$position.name", $product->name) }}">
            </div>
            <div class="ef-field">
                <label for="sp-url-{{ $position }}">Link su sharers.it</label>
                <input class="ef-input" id="sp-url-{{ $position }}" type="url" name="products[{{ $position }}][url]" placeholder="https://www.sharers.it/…" value="{{ old("products.$position.url", $product->url) }}">
            </div>
            <div class="ef-field">
                <label for="sp-photo-{{ $position }}">Foto @if ($product->photo_path)<span class="ef-badge ef-badge--ok">caricata</span>@endif</label>
                <input class="ef-input" id="sp-photo-{{ $position }}" type="file" name="products[{{ $position }}][photo]" accept="image/jpeg,image/png">
            </div>
        </div>
    @endforeach
    <button class="ef-btn" type="submit">Salva i prodotti</button>
</form>
@endif
@endsection
