@extends('layouts.area')
@section('title', 'Area manager: rete')
@section('nav')@include('partials.manager-nav')@endsection
@section('wrap', 'ef-wrap--full')

@section('content')
<div class="cr-nethead">
<h1>Rete</h1>
<nav class="ef-tabs" aria-label="Rete">
    @foreach ($tabs as $key => $label)<a class="ef-tab" href="{{ route('manager.network', $key) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>@endforeach
</nav>
</div>

@if ($tab === 'dealer')
    <template id="new-dealer">
        <form method="post" action="{{ route('manager.directory.dealer.store') }}">@csrf
            @include('manager.partials.dealer-fields', ['dealer' => null])
            <button class="ef-btn" type="submit">Inserisci dealer</button>
        </form>
    </template>
    <template id="business-lines">
        <p class="ef-muted">Optima, Sharers e Altri operatori ci sono sempre. Le linee che aggiungi qui si spuntano sui dealer da «Gestisci» e si usano nei filtri di dealer e agenti.</p>
        @foreach ($customLines as $custom)
            <div class="ef-actions" style="margin-bottom:10px">
                <form class="ef-actions" method="post" action="{{ route('manager.business-lines.update', $custom) }}">@csrf
                    <input class="ef-input" name="line_name" value="{{ $custom->name }}" maxlength="60" required aria-label="Nome della linea {{ $custom->name }}" style="width:auto">
                    <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Rinomina</button>
                </form>
                <form method="post" action="{{ route('manager.business-lines.destroy', $custom) }}" data-confirm="Eliminare la linea «{{ $custom->name }}»? Si toglie anche dai dealer che ce l'hanno ({{ $custom->dealers_count }}).">@csrf<button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina</button></form>
                <span class="ef-muted">{{ $custom->dealers_count }} dealer</span>
            </div>
        @endforeach
        <form class="ef-actions" method="post" action="{{ route('manager.business-lines.store') }}">@csrf
            <input class="ef-input" name="line_name" maxlength="60" required placeholder="Nome della nuova linea" aria-label="Nome della nuova linea" style="width:auto;min-width:240px">
            <button class="ef-btn ef-btn--small" type="submit">Aggiungi linea</button>
        </form>
    </template>
    <div class="cr-netbar">
        @include('manager.partials.line-filter', ['current' => $filters->line, 'url' => fn ($key) => route('manager.network', ['tab' => 'dealer'] + $filters->query(['linea' => $key]))])
        <div class="ef-actions">
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-edit="business-lines" data-title="Linee di business">Linee di business</button>
            <button class="ef-btn ef-btn--small" type="button" data-edit="new-dealer" data-title="Nuovo dealer">Nuovo dealer</button>
        </div>
    </div>
    <form method="get" action="{{ route('manager.network', 'dealer') }}">
        @if ($filters->line)<input type="hidden" name="linea" value="{{ $filters->line }}">@endif
        <div class="cr-filters cr-filters--compact">
            <div class="ef-field"><input class="ef-input" id="f-q" name="q" value="{{ $filters->q }}" placeholder="Cerca per nome o codice" aria-label="Cerca per nome o codice"></div>
            @include('manager.partials.dealer-filter-selects', ['options' => $filterOptions, 'filters' => $filters, 'compact' => true])
            <div class="ef-actions">
                <button class="ef-btn ef-btn--small" type="submit">Filtra</button>
                @if ($filters->active())<a class="ef-link" href="{{ route('manager.network', 'dealer') }}">Azzera</a>@endif
            </div>
        </div>
    </form>

    <div class="cr-listbar">
        <h3>Dealer ({{ $items->total() }})</h3>
        @if ($items->total())
    <form class="cr-select" method="post" action="{{ route('manager.network.export-selected') }}" data-select-bar="dealer" hidden>@csrf
        <input type="hidden" name="dealer_ids">
        <label class="ef-check"><input type="checkbox" data-select-all> <span>Seleziona tutti i visibili ({{ $items->count() }})</span></label>
        <span class="ef-muted" data-select-count role="status"></span>
        <div class="ef-actions" data-select-actions hidden>
            <button class="ef-btn ef-btn--small" type="submit" name="formato" value="xlsx">Excel dei selezionati</button>
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="formato" value="csv">CSV dei selezionati</button>
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-select-clear>Deseleziona tutti</button>
        </div>
    </form>
        <div class="ef-actions" data-select-export><span class="ef-muted">Esporta {{ $filters->active() ? 'i dealer filtrati' : 'tutte le anagrafiche' }}:</span>
            <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.network.export', $filters->query()) }}">Excel</a>
            <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.network.export', $filters->query(['formato' => 'csv'])) }}">CSV</a></div>
        @endif
    </div>
    @if ($items->isEmpty())
        <div class="ef-empty">Nessun dealer trovato.</div>
    @else
    <div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--compact ef-table--wrap ef-table--cards cr-dealers">
        <thead><tr><th class="cr-col-pick">Negozio</th><th>Area · ambassador</th><th>Agente</th><th>Anagrafica</th><th class="cr-col-dot" title="Verde: può entrare · Rosso: senza accesso o sospeso">Accesso</th><th class="cr-col-dot" title="Store online Sharers: clicca per segnarlo o toglierlo">Store</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $dealer)
            <tr>
                @php
                    $dealerSub = collect([$dealer->external_code, $dealer->contact_name, $dealer->region, $dealer->municipality])->filter()->implode(' · ');
                    $productsAgent = match ($dealer->productsAgentChoice()) {
                        'same' => null,
                        'none' => 'nessuno (Effepi)',
                        default => $dealer->productsAgent?->user->name ?? 'nessuno (Effepi)',
                    };
                @endphp
                <td class="cr-col-name cr-col-pick"><label class="cr-pick"><input type="checkbox" value="{{ $dealer->id }}" data-select-row aria-label="Seleziona {{ $dealer->business_name }}"></label><strong>{{ $dealer->business_name }}</strong><span class="cr-sub">{{ $dealerSub }}</span>@if ($dealer->businessLines())<span class="cr-sub cr-taglines">@foreach ($dealer->businessLines() as $line)<span class="ef-badge">{{ $line }}</span>@endforeach</span>@endif</td>
                <td><div>{{ $dealer->area?->name ?: '—' }}@if ($dealer->ambassador)<span class="cr-sub">{{ $dealer->ambassador->name }}</span>@endif</div></td>
                <td><div>
                    <button class="cr-agent-btn" type="button" data-edit="agents-dealer-{{ $dealer->id }}" data-title="Agenti di {{ $dealer->business_name }}" title="Clicca per cambiare agente">{{ $dealer->agent?->user->name ?? 'Assegna agente' }}</button>
                    @if ($productsAgent)<span class="cr-sub">solo Optima</span><span class="cr-sub">Sharers e altri operatori: {{ $productsAgent }}</span>@elseif ($dealer->agent)<span class="cr-sub">Optima, Sharers e altri operatori</span>@endif
                    <template id="agents-dealer-{{ $dealer->id }}">
                    <form method="post" action="{{ route('manager.network.assign', $dealer) }}">@csrf
                        <div class="ef-field"><label>Agente Optima</label><select class="ef-input" name="agent_id" data-optima-agent="{{ $dealer->business_name }}" aria-label="Agente Optima di {{ $dealer->business_name }}">
                            <option value="">Nessuno</option>
                            @foreach ($agents as $agent)<option value="{{ $agent->id }}" @selected($dealer->agent_id === $agent->id)>{{ $agent->user->name }}</option>@endforeach
                        </select></div>
                        <div class="ef-field"><label>Agente Sharers e altri operatori</label>@include('manager.partials.products-agent-select', ['dealer' => $dealer, 'class' => ''])</div>
                        <p class="ef-muted">Per affidare a un altro agente solo Sharers e altri operatori, lascia invariato l'agente Optima e cambia il secondo menu.</p>
                        <button class="ef-btn ef-btn--small" type="submit">Salva</button>
                    </form>
                    </template>
                </div></td>
                <td><div class="cr-anag">@if ($dealer->registryState() === 'completa')<span class="ef-badge ef-badge--ok">completa</span><a class="ef-link" href="{{ route('manager.network.registry', $dealer) }}">Modifica dati</a>@elseif ($dealer->registryState() === 'in_verifica')<a class="ef-badge" href="{{ route('manager.registries') }}">da verificare</a>@else<span class="ef-badge ef-badge--warn">da completare</span><a class="ef-link" href="{{ route('manager.network.registry', $dealer) }}">Completa dati</a>@endif</div></td>
                <td class="cr-col-dot">@include('partials.user-dot', ['user' => $dealer->user])</td>
                <td class="cr-col-dot">
                    @php
                        $storeText = $dealer->has_sharers_store ? 'Ha lo store Sharers: clicca per togliere la spunta' : 'Senza store Sharers: clicca se lo ha';
                    @endphp
                    <form class="ef-inline-form" method="post" action="{{ route('manager.network.sharers-store', $dealer) }}">@csrf
                        <input type="hidden" name="has_store" value="{{ $dealer->has_sharers_store ? 0 : 1 }}">
                        <button class="cr-dot cr-dot--btn {{ $dealer->has_sharers_store ? 'cr-dot--ok' : 'cr-dot--off' }}" type="submit" title="{{ $storeText }}" aria-label="{{ $dealer->business_name }}: {{ $storeText }}">{{ $dealer->has_sharers_store ? '✓' : '–' }}</button>
                    </form>
                </td>
                <td>
                        <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-edit="edit-dealer-{{ $dealer->id }}" data-title="{{ $dealer->business_name }}">Gestisci</button>
                        <template id="edit-dealer-{{ $dealer->id }}">
                        <form method="post" action="{{ route('manager.directory.dealer.update', $dealer) }}">@csrf
                            @include('manager.partials.dealer-fields', ['dealer' => $dealer])
                            <div class="ef-actions">
                                <button class="ef-btn ef-btn--small" type="submit">Salva</button>
                                <button class="ef-btn ef-btn--small ef-btn--danger" type="submit" formaction="{{ route('manager.directory.dealer.destroy', $dealer) }}" formnovalidate onclick="return confirm('Eliminare questo dealer?')">Elimina dealer</button>
                            </div>
                        </form>
                        <section class="cr-manage">
                            <h4>Accesso al portale</h4>
                            @if ($dealer->user)
                                <p class="ef-muted">Nome utente: {{ $dealer->user->username }}{{ $dealer->user->active ? '' : ' · sospeso' }}</p>
                                @include('partials.user-action-forms', ['user' => $dealer->user])
                            @elseif ($dealer->email)
                                <form method="post" action="{{ route('manager.network.dealer-access', $dealer) }}">@csrf
                                    <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Crea accesso e invia credenziali</button>
                                </form>
                            @else
                                <p class="ef-muted">Senza accesso. Per crearlo inserisci prima l'email qui sopra e salva.</p>
                            @endif
                        </section>
                        </template>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    {{ $items->links() }}
    @endif

@elseif ($tab === 'agenti')
    <template id="new-agent">
        <form method="post" action="{{ route('manager.directory.agent.store') }}">@csrf
            <div class="ef-cols3">
                <div class="ef-field"><label for="name">Nome e cognome</label><input class="ef-input" id="name" name="name" required></div>
                <div class="ef-field"><label for="email">Email</label><input class="ef-input" id="email" type="email" name="email" required></div>
                <div class="ef-field"><label for="phone">Telefono</label><input class="ef-input" id="phone" name="phone"></div>
                <div class="ef-field"><label for="region">Regione</label>@include('manager.partials.region-select', ['id' => 'region', 'value' => null])</div>
                <div class="ef-field"><label for="area_head_id">Capoarea</label><select class="ef-input" id="area_head_id" name="area_head_id"><option value="">—</option>@foreach ($areaHeads as $h)<option value="{{ $h->id }}">{{ $h->user->name }}</option>@endforeach</select></div>
                <div class="ef-field"><label for="billing_regime">Regime di fatturazione</label><select class="ef-input" id="billing_regime" name="billing_regime"><option value="">Da indicare</option>@foreach (\App\Models\Agent::BILLING_REGIMES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
            </div>
            <button class="ef-btn" type="submit">Crea agente e invia credenziali</button>
        </form>
    </template>

    <div class="cr-netbar">
        @include('manager.partials.line-filter', ['current' => $line, 'url' => fn ($key) => route('manager.network', array_filter(['tab' => 'agenti', 'linea' => $key]))])
        <button class="ef-btn ef-btn--small" type="button" data-edit="new-agent" data-title="Nuovo agente">Nuovo agente</button>
    </div>
    <div class="cr-listbar"><h3>Agenti ({{ $items->count() }})</h3></div>
    @if ($items->isEmpty())
        <div class="ef-empty">{{ $line ? 'Nessun agente segue dealer con questa linea.' : 'Ancora nessun agente.' }}</div>
    @else
    @include('partials.quick-filter', ['target' => '#qf-rete-agenti', 'count' => $items->count(), 'what' => 'agenti', 'placeholder' => 'Cerca un agente, una zona o un capoarea'])
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--wrap" id="qf-rete-agenti">
        <thead><tr><th>Agente</th><th>Zona</th><th>Accesso</th><th>Dealer in portafoglio</th><th>Capoarea</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $agent)
            <tr>
                <td><strong>{{ $agent->user->name }}</strong> <span class="ef-muted">· {{ $agent->user->email }}</span></td>
                <td>{{ collect([$agent->region, $agent->zones])->filter()->implode(' · ') }}<br><span class="ef-muted">{{ \App\Models\Agent::BILLING_REGIMES[$agent->billing_regime] ?? 'Regime da indicare' }}</span></td>
                <td>@include('partials.user-state', ['user' => $agent->user, 'inline' => true])</td>
                <td>{{ $agent->dealers_count }}@if (isset($agentLines[$agent->id]))<span class="cr-sub cr-taglines">@foreach (\App\Support\DealerFilters::lines() as $key => $label)@if ($key !== 'sim' && isset($agentLines[$agent->id][$key]))<a class="ef-badge" href="{{ route('manager.network', ['tab' => 'dealer', 'linea' => $key, 'agente' => $agent->id]) }}" title="Vedi i dealer {{ $label }} di {{ $agent->user->name }}">{{ $label }} {{ $agentLines[$agent->id][$key] }}</a>@endif @endforeach</span>@endif</td>
                <td>
                    <form class="ef-actions" method="post" action="{{ route('manager.network.area-head', $agent) }}">@csrf
                        <select class="ef-input" name="area_head_id" aria-label="Capoarea di {{ $agent->user->name }}" style="width:auto;min-width:150px">
                            <option value="">Nessuno</option>
                            @foreach ($areaHeads as $head)<option value="{{ $head->id }}" @selected($agent->area_head_id === $head->id)>{{ $head->user->name }}</option>@endforeach
                        </select>
                        <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Salva</button>
                    </form>
                </td>
                <td>
                    <div class="ef-actions">
                        <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-edit="edit-agent-{{ $agent->id }}" data-title="Modifica {{ $agent->user->name }}">Modifica</button>
                        <template id="edit-agent-{{ $agent->id }}">
                        <form method="post" action="{{ route('manager.directory.agent.update', $agent) }}">@csrf
                            <input type="hidden" name="area_head_id" value="{{ $agent->area_head_id }}">
                            <div class="ef-field"><label>Nome</label><input class="ef-input" name="name" value="{{ $agent->user->name }}" required></div>
                            <div class="ef-field"><label>Email</label><input class="ef-input" type="email" name="email" value="{{ $agent->user->email }}" required></div>
                            <div class="ef-field"><label>Telefono</label><input class="ef-input" name="phone" value="{{ $agent->phone }}"></div>
                            <div class="ef-field"><label>Regione</label>@include('manager.partials.region-select', ['id' => null, 'value' => $agent->region])</div>
                            <div class="ef-field"><label>Regime di fatturazione</label><select class="ef-input" name="billing_regime"><option value="">Da indicare</option>@foreach (\App\Models\Agent::BILLING_REGIMES as $k => $label)<option value="{{ $k }}" @selected($agent->billing_regime === $k)>{{ $label }}</option>@endforeach</select></div>
                            <button class="ef-btn ef-btn--small" type="submit">Salva</button>
                        </form>
                        </template>
                        @include('partials.user-actions', ['user' => $agent->user])
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif

@elseif ($tab === 'capoarea')
    <template id="new-head">
        <form method="post" action="{{ route('manager.network.staff') }}">@csrf
            <input type="hidden" name="role" value="capoarea">
            <div class="ef-cols2">
                <div class="ef-field"><label for="name">Nome e cognome</label><input class="ef-input" id="name" name="name" required></div>
                <div class="ef-field"><label for="email">Email</label><input class="ef-input" id="email" type="email" name="email" required></div>
                <div class="ef-field"><label for="phone">Telefono</label><input class="ef-input" id="phone" type="tel" name="phone" required></div>
                <div class="ef-field"><label for="region">Regione</label>@include('manager.partials.region-select', ['id' => 'region', 'value' => null])</div>
                <div class="ef-field"><label for="billing_regime">Regime di fatturazione</label><select class="ef-input" id="billing_regime" name="billing_regime"><option value="">Da indicare</option>@foreach (\App\Models\AreaHead::BILLING_REGIMES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
            </div>
            <button class="ef-btn" type="submit">Crea capoarea e invia credenziali</button>
        </form>
    </template>

    <div class="cr-listbar"><h3>Capoarea ({{ $items->count() }})</h3><button class="ef-btn ef-btn--small" type="button" data-edit="new-head" data-title="Nuovo capoarea">Nuovo capoarea</button></div>
    @if ($items->isEmpty())
        <div class="ef-empty">Ancora nessun capoarea.</div>
    @else
    @include('partials.quick-filter', ['target' => '#qf-rete-capoarea', 'count' => $items->count(), 'what' => 'capoarea', 'placeholder' => 'Cerca un capoarea'])
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--wrap" id="qf-rete-capoarea">
        <thead><tr><th>Capoarea</th><th>Accesso</th><th>Agenti</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $head)
            <tr>
                <td><strong>{{ $head->user->name }}</strong> <span class="ef-muted">· {{ $head->user->email }}</span><br><span class="ef-muted">{{ \App\Models\AreaHead::BILLING_REGIMES[$head->billing_regime] ?? 'Regime da indicare' }}</span></td>
                <td>@include('partials.user-state', ['user' => $head->user, 'inline' => true])</td>
                <td>{{ $head->agents_count }}</td>
                <td>
                    <div class="ef-actions">
                        <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-edit="edit-head-{{ $head->id }}" data-title="Modifica {{ $head->user->name }}">Modifica</button>
                        <template id="edit-head-{{ $head->id }}">
                        <form method="post" action="{{ route('manager.directory.areahead.update', $head) }}">@csrf
                            <div class="ef-field"><label>Nome</label><input class="ef-input" name="name" value="{{ $head->user->name }}" required></div>
                            <div class="ef-field"><label>Email</label><input class="ef-input" type="email" name="email" value="{{ $head->user->email }}" required></div>
                            <div class="ef-field"><label>Telefono</label><input class="ef-input" name="phone" value="{{ $head->phone }}"></div>
                            <div class="ef-field"><label>Regione</label>@include('manager.partials.region-select', ['id' => null, 'value' => $head->region])</div>
                            <div class="ef-field"><label>Regime di fatturazione</label><select class="ef-input" name="billing_regime"><option value="">Da indicare</option>@foreach (\App\Models\AreaHead::BILLING_REGIMES as $k => $label)<option value="{{ $k }}" @selected($head->billing_regime === $k)>{{ $label }}</option>@endforeach</select></div>
                            <button class="ef-btn ef-btn--small" type="submit">Salva</button>
                        </form>
                        <p class="ef-muted">Gli agenti si assegnano dalla scheda <a class="ef-link" href="{{ route('manager.network', 'agenti') }}">Agenti</a>.</p>
                        </template>
                        @include('partials.user-actions', ['user' => $head->user])
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif

@elseif ($tab === 'aree')
    <template id="new-area">
        <form method="post" action="{{ route('manager.directory.area.store') }}">@csrf
            <div class="ef-field"><label for="name">Nome area</label><input class="ef-input" id="name" name="name" required></div>
            <button class="ef-btn" type="submit">Crea area</button>
        </form>
    </template>

    <div class="cr-listbar"><h3>Aree ({{ $items->count() }})</h3><button class="ef-btn ef-btn--small" type="button" data-edit="new-area" data-title="Nuova area">Nuova area</button></div>
    @if ($items->isEmpty())
        <div class="ef-empty">Ancora nessuna area.</div>
    @else
    @include('partials.quick-filter', ['target' => '#qf-rete-aree', 'count' => $items->count(), 'what' => 'aree', 'placeholder' => 'Cerca un\'area'])
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--wrap" id="qf-rete-aree">
        <thead><tr><th>Area</th><th>Dealer</th><th>Ambassador</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $area)
            <tr>
                <td><form method="post" action="{{ route('manager.directory.area.update', $area) }}" class="ef-actions">@csrf<input class="ef-input" name="name" value="{{ $area->name }}" required aria-label="Nome area"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Salva</button></form></td>
                <td>{{ $area->dealers_count }}</td><td>{{ $area->ambassadors_count }}</td>
                <td><form method="post" action="{{ route('manager.directory.area.destroy', $area) }}" onsubmit="return confirm('Eliminare l\'area? I dealer restano senza area.')">@csrf<button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina</button></form></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif

@elseif ($tab === 'ambassador')
    <template id="new-ambassador">
        <form method="post" action="{{ route('manager.directory.ambassador.store') }}">@csrf
            <div class="ef-cols2">
                <div class="ef-field"><label for="name">Nome</label><input class="ef-input" id="name" name="name" required></div>
                <div class="ef-field"><label for="area_id">Area</label><select class="ef-input" id="area_id" name="area_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            </div>
            <button class="ef-btn" type="submit">Crea ambassador</button>
        </form>
    </template>

    <div class="cr-listbar"><h3>Ambassador ({{ $items->count() }})</h3><button class="ef-btn ef-btn--small" type="button" data-edit="new-ambassador" data-title="Nuovo ambassador">Nuovo ambassador</button></div>
    @if ($items->isEmpty())
        <div class="ef-empty">Ancora nessun ambassador.</div>
    @else
    @include('partials.quick-filter', ['target' => '#qf-rete-ambassador', 'count' => $items->count(), 'what' => 'ambassador', 'placeholder' => 'Cerca un ambassador'])
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--wrap" id="qf-rete-ambassador">
        <thead><tr><th>Ambassador</th><th>Dealer</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $amb)
            <tr>
                <td><form method="post" action="{{ route('manager.directory.ambassador.update', $amb) }}" class="ef-actions">@csrf
                    <input class="ef-input" name="name" value="{{ $amb->name }}" required aria-label="Nome ambassador" style="width:auto">
                    <select class="ef-input" name="area_id" aria-label="Area di {{ $amb->name }}" style="width:auto"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}" @selected($amb->area_id === $a->id)>{{ $a->name }}</option>@endforeach</select>
                    <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Salva</button></form></td>
                <td>{{ $amb->dealers_count }}</td>
                <td><form method="post" action="{{ route('manager.directory.ambassador.destroy', $amb) }}" onsubmit="return confirm('Eliminare l\'ambassador?')">@csrf<button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina</button></form></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif

@else
    <h3 class="ef-block">Accessi interni</h3>
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--wrap">
        <thead><tr><th>Nome</th><th>Ruolo</th><th>Accesso</th><th></th></tr></thead>
        <tbody>
        @foreach ($items as $member)
            <tr><td><strong>{{ $member->name }}</strong> <span class="ef-muted">· {{ $member->email }}</span></td><td>{{ $member->roleLabel() }}</td><td>@include('partials.user-state', ['user' => $member, 'inline' => true])</td><td>@include('partials.user-actions', ['user' => $member])</td></tr>
        @endforeach
        </tbody>
    </table></div>

    @if ($creatableRoles->isNotEmpty())
    <form class="ef-actions" method="post" action="{{ route('manager.network.staff') }}" style="margin-top:14px">@csrf
        <select class="ef-input" name="role" aria-label="Ruolo" style="width:auto">@foreach ($creatableRoles as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
        <input class="ef-input" name="name" placeholder="Nome e cognome" aria-label="Nome e cognome" required style="width:auto">
        <input class="ef-input" type="email" name="email" placeholder="Email" aria-label="Email" required style="width:auto">
        <button class="ef-btn ef-btn--small" type="submit">Crea accesso e invia password provvisoria</button>
    </form>
    @endif
@endif

<dialog id="ef-edit-dialog" class="ef-dialog" aria-labelledby="ef-edit-title">
    <div class="ef-dialog__head">
        <h3 id="ef-edit-title" class="ef-dialog__title"></h3>
        <form method="dialog"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Chiudi</button></form>
    </div>
    <div class="ef-dialog__body"></div>
</dialog>
@endsection
