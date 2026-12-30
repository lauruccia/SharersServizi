@php
    $isSuper = auth()->user()->role === 'superadmin';
    // Contatori "da fare" accanto alle voci del menu (solo back office: vede tutto).
    $badges = [
        'manager.requests' => \App\Models\RegistrationRequest::query()->where('status', \App\Models\RegistrationRequest::PENDING)->count(),
        'manager.registries' => \App\Models\Dealer::query()->whereNotNull('registry_submitted_at')->whereNull('registry_completed_at')->count(),
        'manager.orders' => \App\Models\Order::newForBackOfficeCount(auth()->user()), // solo quelli che non ha ancora aperto
        'manager.contracts' => \App\Models\ContractRequest::query()->where('status', 'ricevuta')->count(),
        'manager.comparator' => \App\Services\ComparatorRates::outdated() ? 1 : 0, // manca il PUN o il PSV del mese scorso
        'manager.tickets' => \App\Models\Ticket::query()->where('status', \App\Models\Ticket::OPEN)->count(),
    ];
    $groups = [
        ['Rete', [
            ['Richieste', 'manager.requests', 'manager.requests*'],
            ['Anagrafiche', 'manager.registries', 'manager.registries*'],
            ['Rete', 'manager.network', 'manager.network*'],
        ]],
        ['Vendite', [
            ['Ordini', 'manager.orders', 'manager.orders*|orders.group'],
            ['Nuovo ordine per un dealer', 'orders.shop', 'orders.shop|orders.checkout'],
            ['Promo Dedicate', 'manager.promos', 'manager.promos*'],
            ['Comparatore bollette', 'tools.comparatore', 'tools.comparatore|comparator.*'],
            ['Prezzi del comparatore', 'manager.comparator', 'manager.comparator'],
            ['Dati Sharers', 'manager.data', 'manager.data*', ['area' => 'sharers']],
            ['Dati Fidelity Card', 'manager.data', 'manager.data*', ['area' => 'fidelity']],
        ]],
        ['Produzione', [
            ['Produzione', 'production.index', 'production.*'],
            ['Guadagni del Master', 'manager.master-earnings', 'manager.master-*'],
            ['Analisi portafoglio', 'manager.analysis', 'manager.analysis*'],
            ['Analisi punto vendita', 'shop-analysis', 'shop-analysis'],
            ['Avanzamento scaglioni', 'progress.index', 'progress.*'],
            ['Import ReportDealer', 'manager.production.import', 'manager.production.*'],
            ['Fatture Optima', 'manager.invoices', 'manager.invoices*'],
            ['Storni', 'manager.reversals', 'manager.reversals'],
            ['Inviti a fatturare', 'manager.billing-invites', 'manager.billing-invites*'],
            ['Inviti Optima ai dealer', 'manager.optima-invites', 'manager.optima-invites*'],
            ['Gare', 'contests.index', 'contests.*'],
        ]],
        // Tutti i piani compensi e i listini in un solo posto (richiesta di Laura del 15/12/2026).
        ['Piani compensi e listini', [
            ['Piani compensi', 'manager.pay-plans', 'manager.pay-plans*'],
            ['Compensi agenti', 'manager.agent-plan', 'manager.agent-plan*'],
            ['Compensi capoarea', 'manager.area-head-plan', 'manager.area-head-plan*'],
            ['Contratti altri operatori', 'manager.compensation-operators', 'manager.compensation-operators*'],
            ['Listino altri operatori', 'manager.other-operators', 'manager.other-operators*'],
            ['Prezzi degli ordini', 'manager.order-prices', 'manager.order-prices*'],
            ['Target', 'manager.targets', 'manager.targets*'],
        ]],
        ['Supporto', [
            ['Documenti per contratti', 'manager.contracts', 'manager.contracts*'],
            ['Segnalazioni', 'manager.tickets', 'manager.tickets*|tickets.*'],
            ['Materiali e FAQ', 'manager.content', 'manager.content*'],
            ['Google Calendar', 'manager.google', 'manager.google*'],
        ]],
    ];
    // Servizi in sospeso (effepi.hidden_services): via la voce dei loro dati.
    $hiddenServices = (array) config('effepi.hidden_services', []);
    $groups = array_map(fn ($g) => [$g[0], array_filter($g[1], fn ($i) => ! in_array($i[3]['area'] ?? null, $hiddenServices, true))], $groups);
    if ($isSuper) {
        $groups[] = ['Sistema', [['Manutenzione', 'manager.maintenance', 'manager.maintenance*']]];
    }
@endphp
@php
    $groupIcons = ['Rete' => 'net', 'Vendite' => 'cart', 'Produzione' => 'chart', 'Piani compensi e listini' => 'euro', 'Supporto' => 'help', 'Sistema' => 'gear'];
@endphp
<a href="{{ route('manager.dashboard') }}" @if (request()->routeIs('manager.dashboard')) aria-current="page" @endif>@include('partials.nav-icon', ['i' => 'home'])<span>Panoramica</span></a>
@foreach ($groups as [$title, $items])
    @php
        $on = collect($items)->contains(fn ($i) => request()->routeIs(...explode('|', $i[2])));
        $groupBadge = collect($items)->sum(fn ($i) => $badges[$i[1]] ?? 0);
    @endphp
    {{-- Nel menu laterale il gruppo della pagina aperta resta aperto. --}}
    <details class="ef-dd @if ($on) ef-dd--on @endif" @if ($on) open @endif>
        <summary>@include('partials.nav-icon', ['i' => $groupIcons[$title] ?? 'list'])<span>{{ $title }}</span>@if ($groupBadge)<span class="ef-count" aria-label="{{ $groupBadge }} da fare">{{ $groupBadge }}</span>@endif</summary>
        <div class="ef-dd__menu">
            @foreach ($items as $item)
                @php
                    [$label, $route, $pattern] = $item;
                    $params = $item[3] ?? [];
                    // Due voci sulla stessa pagina (Sharers e Fidelity): conta anche il parametro.
                    $here = request()->routeIs(...explode('|', $pattern)) && (! $params || request()->route('area') === $params['area'] || str_starts_with((string) request()->route('kind'), $params['area']));
                @endphp
                <a href="{{ route($route, $params) }}" @if ($here) aria-current="page" @endif>{{ $label }}@if ($badges[$route] ?? 0)<span class="ef-count">{{ $badges[$route] }}</span>@endif</a>
            @endforeach
        </div>
    </details>
@endforeach
