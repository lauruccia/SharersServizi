{{-- Barra in basso su mobile per dealer, agente e capoarea: le azioni frequenti a portata di pollice. --}}
@php
    $u = auth()->user();
    $home = $u->homeRoute();
    $canOrder = match ($u->role) {
        'dealer' => (bool) $u->dealer?->canOrder(),
        'agent', 'capoarea' => true,
        default => false,
    };
    $icons = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
        'order' => '<path d="M3 4h2.5l2.2 11h10.6L20.5 7H7"/><circle cx="9.5" cy="19.5" r="1.4"/><circle cx="17" cy="19.5" r="1.4"/>',
        'list' => '<path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.4 2.3c-.6.3-.9.8-.9 1.5v.7"/><circle cx="12" cy="17" r=".6"/>',
        'call' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>',
    ];
    // Numerino sul carrello: quante voci ci sono già (il carrello vive nella sessione).
    $cartData = $canOrder ? session(\App\Services\OrderCart::SESSION_KEY) : null;
    $cartCount = is_array($cartData) ? app(\App\Services\OrderCart::class)->count($cartData) : 0;
    $items = [['Home', route($home), request()->routeIs($home), 'home']];
    // Un ordine nuovo fatto dall'agente viene prima: la voce diventa "Ordini" col numerino rosso finché il dealer non lo apre.
    $newOrders = \App\Models\Order::newForDealerCount($u);
    $items[] = $canOrder && ! $newOrders
        ? ['Ordina', route('orders.shop'), request()->routeIs('orders.*'), 'order']
        : ['Ordini', route('orders.index'), request()->routeIs('orders.*'), 'list'];
    $items[] = ['Produzione', route('production.index'), request()->routeIs('production.*'), 'chart'];
    $items[] = in_array($u->role, ['dealer', 'agent'], true)
        ? ['Assistenza', route('tickets.index'), request()->routeIs('tickets.*') || request()->routeIs('assistant'), 'help']
        : ['Call', route('appointments.index'), request()->routeIs('appointments.*'), 'call'];
@endphp
<nav class="ef-bottomnav" aria-label="Scorciatoie">
    @foreach ($items as [$label, $url, $on, $icon])
        <a href="{{ $url }}" @if ($on) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$icon] !!}</svg>
            <span>{{ $label }}</span>
            @if ($icon === 'list' && $newOrders)<b class="ef-bottomnav__badge ef-count--new" aria-label="{{ $newOrders === 1 ? '1 ordine nuovo' : $newOrders.' ordini nuovi' }}">{{ $newOrders }}</b>@endif
            @if ($icon === 'order' && $cartCount)<b class="ef-bottomnav__badge" aria-label="{{ $cartCount }} nel carrello">{{ $cartCount }}</b>@endif
        </a>
    @endforeach
</nav>
