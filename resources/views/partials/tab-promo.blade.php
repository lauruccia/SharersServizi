{{-- Promo Dedicate di dealer, agenti e capoarea (scheda dell'area e pagina /promo). Dati da PromoBoard::page(): solo le promo che l'utente può vedere. --}}
@php
    $h = $promoHeading ?? 'h2';
    $inTab = isset($tabs);
    $base = $inTab ? route(auth()->user()->homeRoute()) : route('promos.index');
    $fixed = $inTab ? ['scheda' => 'promo'] : [];
    $f = array_filter($promoFilters);
    if (($f['ordina'] ?? null) === 'scadenza') unset($f['ordina']);
    $url = fn (array $change) => $base.(($query = http_build_query(array_filter($fixed + array_merge($f, $change)))) ? '?'.$query : '');
    $isDealer = auth()->user()->role === 'dealer';
@endphp
<div data-server-now="{{ now()->toIso8601String() }}">
    <div class="cr-nethead">
        <{{ $h }}>Promo Dedicate</{{ $h }}>
        <span class="ef-muted">{{ $promoTotal === 1 ? '1 promo per te' : $promoTotal.' promo per te' }}</span>
    </div>
    @if ($promoTotal > 6 || $f)
        <form class="ef-promo-filters ef-promo-filters--short" method="get" action="{{ $base }}" role="search">
            @foreach ($fixed as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            @isset($f['categoria'])<input type="hidden" name="categoria" value="{{ $f['categoria'] }}">@endisset
            <input class="ef-input" type="search" name="q" value="{{ $promoFilters['q'] }}" maxlength="100" placeholder="Cerca un prodotto" aria-label="Cerca una promo">
            <select class="ef-input" name="ordina" aria-label="Ordina per" onchange="this.form.submit()">@foreach (\App\Services\PromoBoard::SORTS as $k => $label)<option value="{{ $k }}" @selected($promoFilters['ordina'] === $k)>{{ $label }}</option>@endforeach</select>
            <div class="ef-actions"><button class="ef-btn ef-btn--small" type="submit">Cerca</button>@if ($f)<a class="ef-link" href="{{ $base.($fixed ? '?'.http_build_query($fixed) : '') }}">Azzera</a>@endif</div>
        </form>
        @if ($promoCategories->count() > 1 || isset($f['categoria']))
            <nav class="ef-mat-ops ef-promo-cats" aria-label="Categorie">
                <a class="ef-mat-op" href="{{ $url(['categoria' => null]) }}" @empty($f['categoria']) aria-current="page" @endempty>Tutte <span class="ef-mat-count">{{ $promoFound }}</span></a>
                @foreach ($promoCategories as $name => $n)
                    <a class="ef-mat-op" href="{{ $url(['categoria' => $name]) }}" @if (($f['categoria'] ?? null) === (string) $name) aria-current="page" @endif>{{ $name }} <span class="ef-mat-count">{{ $n }}</span></a>
                @endforeach
            </nav>
        @endif
    @endif
    <div class="ef-promo-grid">
        @foreach ($promos as $promo)
            @php
                $for = $promoBoard->dealersFor($promo);
                $buyer = $for->first(fn ($d) => $d->canOrder());
                $limited = \App\Support\PromoAudience::limitsDealers($promo->audience);
            @endphp
            @component('partials.promo-card', ['promo' => $promo, 'orderUrl' => $buyer ? route('orders.shop', $isDealer ? [] : ['dealer' => $buyer->id]).'#promo-'.$promo->id : null])
                @if ($promo->audience)
                    <p class="ef-promo__for"><span class="ef-badge ef-badge--warn">Riservata</span>
                        @if (! $isDealer && $limited && $for->isNotEmpty()) Vale per {{ $for->take(3)->pluck('business_name')->implode(', ') }}@if ($for->count() > 3) <span title="{{ $for->skip(3)->take(30)->pluck('business_name')->implode(', ') }}">e altri {{ $for->count() - 3 }}</span>@endif @elseif ($isDealer) per il tuo negozio @endif</p>
                @endif
            @endcomponent
        @endforeach
    </div>
    <div class="ef-empty" data-promo-empty @if ($promos->isNotEmpty()) hidden @endif>@if ($f)Nessuna promo con questi filtri.@else In questo momento non ci sono promo attive per te. Torna a trovarci: le offerte durano poche ore.@endif</div>
    {{ $promos->links() }}
</div>

{{-- Senza prodotti in vetrina (o con Sharers nascosto) il riquadro non compare. --}}
@if ($showcase->isNotEmpty())
<div class="ef-block">
    <h2>Dal catalogo Sharers</h2>
    <p>Apri la scheda del prodotto direttamente sul sito.</p>
    <div class="ef-promo-grid">
        @foreach ($showcase as $product)
            <article class="ef-promo">
                <div class="ef-promo__photo">@if ($product->photoUrl())<img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" loading="lazy">@else Foto prodotto @endif</div>
                <p class="ef-promo__name">{{ $product->name }}</p>
                <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ $product->url }}" target="_blank" rel="noopener">Vedi su sharers.it</a>
            </article>
        @endforeach
    </div>
</div>
@endif
