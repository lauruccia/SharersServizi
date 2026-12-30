{{-- Schede comuni alle pagine di piani compensi e listini: si passa dall'una all'altra senza tornare al menu. --}}
@php
    $planTabs = [
        ['Piani compensi', 'manager.pay-plans'],
        ['Compensi agenti', 'manager.agent-plan'],
        ['Compensi capoarea', 'manager.area-head-plan'],
        ['Piano del Master', 'manager.master-plan'],
        ['Contratti altri operatori', 'manager.compensation-operators'],
        ['Listino altri operatori', 'manager.other-operators'],
        ['Prezzi degli ordini', 'manager.order-prices'],
        ['Target', 'manager.targets'],
    ];
@endphp
<nav class="ef-tabs ef-block" aria-label="Piani compensi e listini">
    @foreach ($planTabs as [$label, $route])
        <a class="ef-tab" href="{{ route($route) }}" @if (request()->routeIs($route.'*')) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
