@php
    $isSuper = auth()->user()->role === 'superadmin';
    $groups = [
        ['Rete', [
            ['Richieste', 'manager.requests', 'manager.requests*'],
            ['Anagrafiche', 'manager.registries', 'manager.registries*'],
            ['Rete', 'manager.network', 'manager.network*'],
            ['Elenchi', 'manager.directory', 'manager.directory*'],
        ]],
        ['Vendite', [
            ['Ordini', 'manager.orders', 'manager.orders*'],
            ['Promo Dedicate', 'manager.promos', 'manager.promos*'],
        ]],
        ['Produzione e compensi', [
            ['Produzione', 'production.index', 'production.*'],
            ['Import', 'manager.production.import', 'manager.production.*'],
            ['Compensi', 'manager.plan', 'manager.plan*'],
            ['Gare', 'contests.index', 'contests.*'],
        ]],
        ['Supporto', [
            ['Segnalazioni', 'manager.tickets', 'manager.tickets*|tickets.*'],
            ['Materiali e FAQ', 'manager.content', 'manager.content*'],
            ['Google Calendar', 'manager.google', 'manager.google*'],
        ]],
    ];
    if ($isSuper) {
        $groups[] = ['Sistema', [['Manutenzione', 'manager.maintenance', 'manager.maintenance*']]];
    }
@endphp
<a href="{{ route('manager.dashboard') }}" @if (request()->routeIs('manager.dashboard')) aria-current="page" @endif>Panoramica</a>
@foreach ($groups as [$title, $items])
    @php $on = collect($items)->contains(fn ($i) => request()->routeIs(...explode('|', $i[2]))); @endphp
    <details class="ef-dd @if ($on) ef-dd--on @endif">
        <summary>{{ $title }}</summary>
        <div class="ef-dd__menu">
            @foreach ($items as [$label, $route, $pattern])
                <a href="{{ route($route) }}" @if (request()->routeIs(...explode('|', $pattern))) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
    </details>
@endforeach
