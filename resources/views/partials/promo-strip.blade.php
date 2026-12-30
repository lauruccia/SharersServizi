{{-- Avviso promo attive in cima all'area (le promo durano poche ore: devono vedersi subito). --}}
@if (($activePromos ?? 0) > 0 && ($tab ?? null) !== 'promo')
    <a class="ef-promostrip" href="{{ isset($route) ? route($route, ['scheda' => 'promo']) : route('promos.index') }}">
        <span class="ef-promostrip__tag">Promo</span>
        <span>{{ $activePromos === 1 ? 'C\'è una promo dedicata attiva' : 'Ci sono '.$activePromos.' promo dedicate attive' }}: scadono a breve.</span>
        <strong>Guarda →</strong>
    </a>
@endif
