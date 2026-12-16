{{-- Schede comuni alle pagine di piani compensi e listini: si passa dall'una all'altra senza tornare al menu. --}}
@php
    $planTabs = [
        ['Dealer Optima (SIM, fibra, energia)', 'manager.plan'],
        ['Dealer altri operatori', 'manager.compensation-operators'],
        ['Listino altri operatori', 'manager.other-operators'],
        ['Agenti', 'manager.agent-plan'],
        ['Target', 'manager.targets'],
    ];
@endphp
<nav class="ef-tabs ef-block" aria-label="Piani compensi e listini">
    @foreach ($planTabs as [$label, $route])
        <a class="ef-tab" href="{{ route($route) }}" @if (request()->routeIs($route.'*')) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
