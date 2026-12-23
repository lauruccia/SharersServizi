@php
    $u = auth()->user();
@endphp
@if ($u->isBackOffice())
    @include('partials.manager-nav')
@else
    @php
        $home = $u->homeRoute();
        $links = [
            ['Panoramica', route($home), request()->routeIs($home), 'home'],
            ['Ordini', route('orders.index'), request()->routeIs('orders.index', 'orders.group'), 'cart'],
            ['Produzione', route('production.index'), request()->routeIs('production.*'), 'chart'],
            ['Scaglioni', route('progress.index'), request()->routeIs('progress.*'), 'target'],
            ['Gare', route('contests.index'), request()->routeIs('contests.*'), 'trophy'],
            ['Materiali', route('materials.index'), request()->routeIs('materials.*'), 'folder'],
            ['Inviti a fatturare', route('billing-invites.index'), request()->routeIs('billing-invites.*'), 'doc'],
        ];
        if (in_array($u->role, ['agent', 'capoarea'], true) || ($u->role === 'dealer' && $u->dealer?->canOrder())) {
            array_splice($links, 1, 0, [['Nuovo ordine', route('orders.shop'), request()->routeIs('orders.shop', 'orders.checkout'), 'cart']]);
        }
        $at = array_search('Produzione', array_column($links, 0), true) + 1;
        array_splice($links, $at, 0, [[$u->role === 'dealer' ? 'Analisi del negozio' : 'Analisi negozi', route('shop-analysis'), request()->routeIs('shop-analysis'), 'chart']]);
        if (in_array($u->role, ['dealer', 'agent'], true)) {
            $links[] = ['Assistenza', route('tickets.index'), request()->routeIs('tickets.*'), 'help'];
        }
        $links[] = ['Prenota una call', route('appointments.index'), request()->routeIs('appointments.*'), 'call'];
    @endphp
    @foreach ($links as [$label, $url, $on, $icon])
        <a href="{{ $url }}" @if ($on) aria-current="page" @endif>@include('partials.nav-icon', ['i' => $icon])<span>{{ $label }}</span></a>
    @endforeach
@endif
