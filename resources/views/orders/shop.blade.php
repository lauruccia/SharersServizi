@extends('layouts.area')
@section('title', 'Nuovo ordine')

@php
    $euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
    $plain = fn ($v) => \App\Services\OrderPrices::plain($v);
    $p = $pricing;
    // Nel browser vanno solo i prezzi al dealer (mai costo Effepi e margine agente): servono per l'anteprima.
    $browserPricing = ['plafond' => $p['plafond'], 'sim_optima' => $p['sim_optima'], 'sim_altri' => ['shipping' => $p['sim_altri']['shipping'], 'operators' => $operators], 'single_shipping' => (bool) config('effepi.cart.single_shipping')];
    $plafondCost = function (int $amount) use ($p) {
        $pct = $amount <= $p['plafond']['threshold'] ? $p['plafond']['discount_low'] : $p['plafond']['discount_high'];

        return round($amount - $amount * $pct / 100, 2);
    };
    $rows = $cart['rows'] ?? [];
@endphp

@section('content')
<div class="ef-shop">
    <header class="ef-shop__head">
        <div class="cr-head">
            <h1>Cosa vuoi ordinare?</h1>
            <x-page-help>Scegli i prodotti: il totale si aggiorna mentre scegli. Puoi mettere insieme Optima, altri operatori e promo: arriva tutto in un ordine solo.</x-page-help>
        </div>
    </header>

    @if ($isAgent)
        <form class="ef-card ef-shop__dealer" method="get" action="{{ route('orders.shop') }}" data-autosubmit>
            <label class="ef-label" for="dealer">Ordini per il dealer</label>
            <select class="ef-input" id="dealer" name="dealer">
                @foreach ($dealers as $d)<option value="{{ $d->id }}" @selected($d->id === $dealer->id)>{{ $d->business_name }}</option>@endforeach
            </select>
            <noscript><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Cambia dealer</button></noscript>
            <span class="ef-muted">{{ auth()->user()->role === 'agent' ? 'Solo i dealer del tuo portafoglio' : 'Tutti i dealer' }} con anagrafica completa.</span>
        </form>
    @endif

    @if ($cardPrices)
        <div class="ef-alert">I prezzi qui sotto sono con <strong>bonifico</strong>. Con <strong>carta</strong>: plafond con sconto {{ $plain($cardPrices['plafond_discount_low']) }}% fino a {{ $p['plafond']['threshold'] }} € e {{ $plain($cardPrices['plafond_discount_high']) }}% oltre, SIM altri operatori {{ $euro($cardPrices['sim_altri_extra']) }} in più a SIM, SIM Optima allo stesso prezzo. Scegli come pagare alla cassa.</div>
    @endif

    <nav class="ef-shop__cats" aria-label="Categorie di prodotti">
        <a href="#optima">Optima</a>
        <a href="#sim">Altri operatori</a>
        <a href="#promo">{{ 'Promo' }}@if ($promos->count()) <b>{{ $promos->count() }}</b>@endif</a>
        @if ($withGeneric)<a href="#altro">Ordine libero</a>@endif
    </nav>

    <form id="carrello" method="post" action="{{ route('orders.cart.update') }}" data-shop data-pricing='@json($browserPricing)'>
        @csrf
        <input type="hidden" name="dealer_id" value="{{ $dealer->id }}">

        <section class="ef-shop__sec" id="optima" aria-labelledby="optima-t">
            <h2 id="optima-t">Optima</h2>
            <div class="ef-prod">
                <div class="ef-prod__head">
                    <h3>Plafond ricariche</h3>
                    <span class="ef-prod__out" data-out="plafond"></span>
                </div>
                <p class="ef-muted">Sconto {{ $plain($p['plafond']['discount_low']) }}% fino a {{ $p['plafond']['threshold'] }} €, {{ $plain($p['plafond']['discount_high']) }}% oltre. Scegli il taglio: sotto vedi quanto paghi.</p>
                <div class="ef-picks" role="radiogroup" aria-label="Taglio del plafond">
                    <label class="ef-pick"><input type="radio" name="plafond" value="" data-calc @checked(! $cart['plafond'])><span>Nessuno</span></label>
                    @foreach ($p['plafond']['amounts'] as $amount)
                        <label class="ef-pick"><input type="radio" name="plafond" value="{{ $amount }}" data-calc @checked((int) $cart['plafond'] === $amount)>
                            <span>{{ number_format($amount, 0, ',', '.') }} €<small><i>paghi </i>{{ $euro($plafondCost($amount)) }}</small></span></label>
                    @endforeach
                </div>
                <p class="ef-muted ef-small">{{ config('effepi.vat_note_art74') }} Nessuna spedizione per il solo plafond.</p>
            </div>

            <div class="ef-prod">
                <div class="ef-prod__head">
                    <h3>SIM Optima</h3>
                    <span class="ef-prod__out" data-out="sim"></span>
                </div>
                <p class="ef-muted">A multipli di {{ $p['sim_optima']['multiple'] }}: {{ $euro($p['sim_optima']['price_low_qty']) }} a SIM fino a {{ $p['sim_optima']['threshold'] }}, <strong>{{ $euro($p['sim_optima']['price_high_qty']) }} su tutte</strong> oltre le {{ $p['sim_optima']['threshold'] }}.</p>
                @include('orders.partials.stepper', ['name' => 'sim_quantity', 'id' => 'sim_quantity', 'value' => $cart['sim_quantity'], 'step' => $p['sim_optima']['multiple'], 'max' => $p['sim_optima']['max_quantity'], 'label' => 'Quantità di SIM Optima'])
                <p class="ef-muted ef-small">Trasporto {{ $euro($p['sim_optima']['shipping']) }}, non soggetto a IVA (art. 74 DPR 633/72).</p>
            </div>
        </section>

        <section class="ef-shop__sec" id="sim" aria-labelledby="sim-t">
            <h2 id="sim-t">SIM altri operatori</h2>
            @forelse ($operators as $op)
                @php
                    $chosen = (int) ($cart['packages'][$op['id']] ?? 0);
                @endphp
                <div class="ef-prod">
                    <div class="ef-prod__head">
                        <h3>{{ $op['name'] }}</h3>
                        <span class="ef-prod__out" data-out="package-{{ $op['id'] }}"></span>
                    </div>
                    <p class="ef-muted">
                        @foreach ($op['tiers'] as $t){{ $loop->first ? '' : ' · da '.$t['min'].' pezzi ' }}{{ $euro($t['price']).' a SIM' }}@endforeach
                    </p>
                    <div class="ef-picks" role="radiogroup" aria-label="Pacchetto {{ $op['name'] }}">
                        <label class="ef-pick"><input type="radio" name="packages[{{ $op['id'] }}]" value="0" data-calc data-package="{{ $op['id'] }}" @checked(! $chosen)><span>Nessuno</span></label>
                        @foreach ($op['quantities'] as $pieces)
                            <label class="ef-pick"><input type="radio" name="packages[{{ $op['id'] }}]" value="{{ $pieces }}" data-calc data-package="{{ $op['id'] }}" @checked($chosen === $pieces)><span>{{ $pieces }} SIM</span></label>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="ef-alert ef-alert--warn">In questo momento non ci sono operatori ordinabili.</div>
            @endforelse
            <p class="ef-muted ef-small">Trasporto {{ $euro($p['sim_altri']['shipping']) }} per ordine (articolo {{ $p['sim_altri']['shipping_code'] }}), non soggetto a IVA. Il prezzo dello scaglione vale per tutte le SIM del pacchetto.</p>
        </section>

        <section class="ef-shop__sec" id="promo" aria-labelledby="promo-t" data-server-now="{{ now()->toIso8601String() }}">
            <h2 id="promo-t">Promo Dedicate</h2>
            @include('partials.quick-filter', ['target' => '#promo', 'rows' => '.ef-prod--promo', 'count' => $promos->count(), 'min' => 7, 'what' => 'promo', 'placeholder' => 'Cerca tra le promo'])
            @forelse ($promos as $promo)
                <div class="ef-prod ef-prod--promo" data-ends-at="{{ $promo->ends_at->toIso8601String() }}">
                    <div class="ef-prod__photo">@if ($promo->photoUrl())<img src="{{ $promo->photoUrl() }}" alt="" loading="lazy">@endif</div>
                    <div class="ef-prod__body">
                        <div class="ef-prod__head">
                            <h3>{{ $promo->name }} @if ($promo->audience)<span class="ef-badge ef-badge--warn">Riservata</span>@endif</h3>
                            <span class="ef-prod__price">{{ $euro($promo->price) }}</span>
                        </div>
                        <p class="ef-muted">{{ $promo->label() }} · IVA compresa · scade tra <b data-clock>--:--:--</b></p>
                        @include('orders.partials.stepper', ['name' => 'promos['.$promo->id.']', 'id' => 'promo-'.$promo->id, 'value' => $cart['promos'][$promo->id] ?? 0, 'step' => 1, 'max' => config('effepi.cart.max_promo_pieces'), 'label' => 'Pezzi di '.$promo->name, 'attrs' => 'data-promo-price='.$promo->price])
                    </div>
                </div>
            @empty
                <div class="ef-empty">In questo momento non ci sono promo attive.</div>
            @endforelse
            @if ($otherPromos)<p class="ef-muted">{{ $otherPromos === 1 ? 'Un\'altra promo vale' : 'Altre '.$otherPromos.' promo valgono' }} per altri tuoi dealer: cambia dealer in alto per vederle, oppure guarda la <a class="ef-link" href="{{ route('promos.index') }}">pagina Promo</a>.</p>@endif
            <div class="ef-empty" data-promo-empty hidden>Le promo di oggi sono scadute.</div>
            <p class="ef-muted ef-small">Spese di trasporto delle promo escluse: te le comunica il back office alla conferma.</p>
        </section>

        @if ($withGeneric)
            <section class="ef-shop__sec" id="altro" aria-labelledby="altro-t">
                <h2 id="altro-t">Ordine libero <span class="ef-badge">solo back office</span></h2>
                <p class="ef-muted">Fino a cinque righe con prezzo scritto a mano (IVA compresa), per merce che non è a listino.</p>
                <div class="ef-prod">
                    <div class="ef-field">
                        <label for="goods_type">Tipo di merce</label>
                        <input class="ef-input" id="goods_type" type="text" name="goods_type" maxlength="120" value="{{ $cart['goods_type'] }}">
                    </div>
                    @for ($i = 0; $i < 5; $i++)
                        <div class="ef-free-row">
                            <input class="ef-input" type="number" inputmode="numeric" name="rows[{{ $i }}][quantity]" min="0" max="{{ config('effepi.cart.max_generic_quantity') }}" step="1" value="{{ $rows[$i]['quantity'] ?? '' }}" placeholder="Q.tà" aria-label="Quantità riga {{ $i + 1 }}" data-calc data-row-qty="{{ $i }}">
                            <input class="ef-input" type="text" name="rows[{{ $i }}][description]" maxlength="255" value="{{ $rows[$i]['description'] ?? '' }}" placeholder="Descrizione" aria-label="Descrizione riga {{ $i + 1 }}">
                            <input class="ef-input" type="text" inputmode="decimal" name="rows[{{ $i }}][unit_price]" value="{{ $rows[$i]['unit_price'] ?? '' }}" placeholder="€ cad." aria-label="Importo unitario riga {{ $i + 1 }}" data-calc data-row-price="{{ $i }}">
                        </div>
                    @endfor
                </div>
            </section>
        @endif

        <div class="ef-cartbar" data-cartbar>
            <div class="ef-cartbar__sum">
                <span data-out="count">Carrello vuoto</span>
                <strong data-out="total">0,00 €</strong>
                <small data-out="shipnote"></small>
            </div>
            <button class="ef-btn" type="submit" data-cart-go>Vai alla cassa</button>
        </div>
    </form>
</div>
@endsection
