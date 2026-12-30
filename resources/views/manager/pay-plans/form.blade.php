@extends('layouts.area')
@section('title', 'Area manager: '.($editing ? 'modifica piano' : 'nuovo piano compensi'))
@section('nav')@include('partials.manager-nav')@endsection

@php
    $agent = $plan->isNetwork(); // agenti e capoarea: fisso, bonus e fasce sul target
    $who = mb_strtolower(\App\Models\PayPlan::KINDS[$plan->kind]);
    $items = old('items') ?? $plan->items->map(fn ($it) => [
        'label' => $it->label, 'category' => $it->category, 'services' => $it->services, 'customer' => $it->customer,
        'offer_mode' => $it->offer_mode, 'offer_codes' => $it->offer_codes, 'portability' => $it->portability, 'unit' => $it->unit,
        'tier_group' => $it->tier_group, 'tier_basis' => $it->tier_basis, 'tier_mode' => $it->tier_mode, 'extras' => $it->extras,
        'tiers' => $it->tiers->map(fn ($t) => ['min_qty' => $t->min_qty + 0, 'max_qty' => $t->max_qty === null ? null : $t->max_qty + 0,
            'amount' => $t->amount, 'mnp_amount' => $t->mnp_amount ?: null, 'bonus' => $t->bonus ?: null])->all(),
    ])->all();
    if ($items === []) {
        $items = [['label' => '', 'category' => 'sim', 'tiers' => [['min_qty' => $agent ? 0 : 1]]]];
    }
    $assigned = old('assign') ?? [
        'all' => $plan->assignments->contains('scope', 'all'),
        'region' => $plan->assignments->where('scope', 'region')->pluck('scope_value')->all(),
    ] + collect(['area', 'area_head', 'agent', 'dealer'])->mapWithKeys(fn ($s) => [$s => $plan->assignments->where('scope', $s)->pluck('scope_id')->map(fn ($v) => (string) $v)->all()])->all();
    if (! $editing && $plan->assignments->isEmpty() && ! old('assign')) {
        $assigned['all'] = true;
    }
    $scopes = $plan->kind === 'area_head' ? ['region' => 'Regioni', 'area_head' => 'Capoarea'] : ($agent ? ['region' => 'Regioni', 'area_head' => 'Capoarea', 'agent' => 'Agenti'] : ['region' => 'Regioni', 'area' => 'Aree', 'area_head' => 'Capoarea (tutti i dealer dei suoi agenti)', 'agent' => 'Agenti (tutti i loro dealer)', 'dealer' => 'Dealer']);
    $params = old('params') ?? ($plan->params ?? []);
    $p = fn (string $k) => $params[$k] ?? \App\Models\PayPlan::DEFAULT_PARAMS[$k] ?? null;
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<p><a class="ef-link" href="{{ route('manager.pay-plans', ['tipo' => $plan->kind]) }}">← Piani compensi {{ $who }}</a></p>
<h1>{{ $editing ? $plan->name : 'Nuovo piano compensi '.$who }}</h1>

@if ($errors->any())<div class="ef-card ef-block" style="border-color:var(--red)">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<form method="post" action="{{ $editing ? route('manager.pay-plans.update', $editing) : route('manager.pay-plans.store') }}" id="pp-form">@csrf
    <input type="hidden" name="kind" value="{{ $plan->kind }}">
    <div class="ef-card ef-block">
        <h3>Dati del piano</h3>
        <div class="ef-cols3">
            <div class="ef-field"><label for="name">Nome</label><input class="ef-input" id="name" name="name" value="{{ old('name', $plan->name) }}" required maxlength="120" placeholder="{{ $agent ? 'Es. '.ucfirst($who).' 2027' : 'Es. Optima negozi gennaio 2027' }}"></div>
            @unless ($agent)
            <div class="ef-field"><label for="op">Operatore / brand</label><select class="ef-input" id="op" name="compensation_operator_id">
                <option value="">Optima (dati dal ReportDealer)</option>
                @foreach ($operators as $o)<option value="{{ $o->id }}" @selected((string) old('compensation_operator_id', $plan->compensation_operator_id) === (string) $o->id)>{{ $o->name }} (contratti importati)</option>@endforeach
            </select><div class="ef-muted">Nuovi operatori: <a class="ef-link" href="{{ route('manager.compensation-operators') }}">Contratti altri operatori</a>.</div></div>
            @endunless
            <div class="ef-field"><label for="note">Nota</label><input class="ef-input" id="note" name="note" value="{{ old('note', $plan->note) }}" maxlength="190"></div>
            <div class="ef-field"><label for="vf">Valido dal mese</label><input class="ef-input" id="vf" type="month" name="valid_from" value="{{ old('valid_from', $plan->valid_from?->format('Y-m')) }}" required></div>
            <div class="ef-field"><label for="vt">Fino al mese (compreso)</label><input class="ef-input" id="vt" type="month" name="valid_to" value="{{ old('valid_to', $plan->valid_to?->format('Y-m')) }}"><div class="ef-muted">Vuoto = senza scadenza.</div></div>
        </div>
        <label class="ef-check"><input type="checkbox" name="active" value="1" @checked(old('active', $plan->active ?? true))> <span><strong>Abilitato</strong>: entra nei compensi. Disabilitato resta salvato ma non conta.</span></label>
        <label class="ef-check"><input type="checkbox" name="additive" value="1" @checked(old('additive', $plan->additive))> <span><strong>Aggiuntivo</strong>: si somma al piano principale invece di sostituirlo (es. premio extra per alcuni {{ $who }}).</span></label>
    </div>

    <div class="ef-card ef-block">
        <h3>{{ $agent ? 'Fisso, bonus e premi' : 'Regole di conteggio' }}</h3>
        @if ($agent)
        <div class="ef-cols3">
            <div class="ef-field"><label for="fixed">Fisso mensile €</label><input class="ef-input" id="fixed" type="number" step="0.01" min="0" name="params[fixed]" value="{{ $p('fixed') }}"></div>
            <div class="ef-field"><label for="bonus">Bonus se tutti i target del mese sono al 100% €</label><input class="ef-input" id="bonus" type="number" step="0.01" min="0" name="params[bonus]" value="{{ $p('bonus') }}"></div>
            <div class="ef-field"><label for="quarterly">Premio trimestrale (100% nei 3 mesi) €</label><input class="ef-input" id="quarterly" type="number" step="0.01" min="0" name="params[quarterly]" value="{{ $p('quarterly') }}"></div>
            <div class="ef-field"><label for="pmin">Attivazioni perché un dealer sia "produttivo"</label><input class="ef-input" id="pmin" type="number" min="1" name="params[productive_min]" value="{{ $p('productive_min') }}"></div>
        </div>
        @if ($plan->kind === 'agent')
        @php($fixedRows = array_pad(array_values((array) $p('fixed_tiers')), count((array) $p('fixed_tiers')) + 2, []))
        <h4>Fisso a fasce sul target di luce e gas</h4>
        <p class="ef-muted">Facoltativo: se compili le fasce, sostituiscono il fisso mensile qui sopra. Ogni fascia vale dalla percentuale indicata fino alla fascia successiva; l'ultima vale anche oltre il 100%. Senza target assegnato si paga la prima fascia. Per togliere una fascia svuota la riga.</p>
        <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
            <thead><tr><th>Da % del target</th><th>Fisso €</th></tr></thead>
            <tbody>
            @foreach ($fixedRows as $n => $row)
                <tr>
                    <td><input class="ef-input" type="number" step="0.1" min="0" max="1000" name="params[fixed_tiers][{{ $n }}][from]" value="{{ $row['from'] ?? '' }}" aria-label="Fascia {{ $n + 1 }}, da % del target"></td>
                    <td><input class="ef-input" type="number" step="0.01" min="0" name="params[fixed_tiers][{{ $n }}][amount]" value="{{ $row['amount'] ?? '' }}" aria-label="Fascia {{ $n + 1 }}, fisso in euro"></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
        @else
        <div class="ef-cols3">
            <div class="ef-field"><label for="fmnp">Fibra con portabilità si riconosce da</label><select class="ef-input" id="fmnp" name="params[fibra_mnp]">
                <option value="tipo_attivazione" @selected($p('fibra_mnp') === 'tipo_attivazione')>Tipo attivazione = MIGRASOLODATI</option>
                <option value="portabilita" @selected($p('fibra_mnp') === 'portabilita')>Colonna nSimPortabilita &gt; 0</option>
            </select></div>
            <div class="ef-field"><label class="ef-check"><input type="checkbox" name="params[count_pending]" value="1" @checked($p('count_pending'))> <span>Paga anche i contratti "in lavorazione" (di norma solo "OK Attivazione")</span></label></div>
        </div>
        <p class="ef-muted">Contratti KO (QCC KO, KO Solvibilità, cestinati) non si contano mai, salvo forzatura riga per riga in Produzione. VOIP non si conta.</p>
        @endif
    </div>

    <h2>Voci del piano</h2>
    <div id="pp-items">
        @foreach (array_values($items) as $i => $item)
            @include('manager.pay-plans._item', ['i' => $i, 'item' => $item, 'agent' => $agent])
        @endforeach
    </div>
    <button class="ef-btn ef-btn--ghost ef-block" type="button" data-pp-add="item">+ Aggiungi una voce</button>

    <div class="ef-card ef-block">
        <h3>A chi si applica</h3>
        @error('assign')<div class="ef-alert ef-alert--warn">{{ $message }}</div>@enderror
        <label class="ef-check"><input type="checkbox" name="assign[all]" value="1" @checked(! empty($assigned['all']))> <span><strong>Tutti</strong> i {{ $who }}</span></label>
        <p class="ef-muted">Oppure, o in più, scegli chi (tieni premuto Ctrl o ⌘ per sceglierne più di uno). Se un {{ $plan->kind === 'agent' ? 'agente' : $who }} rientra in più piani vince quello assegnato nel modo più mirato.</p>
        <div class="ef-cols3">
            @foreach ($scopes as $scope => $label)
                <div class="ef-field"><label for="as-{{ $scope }}">{{ $label }}</label>
                    <select class="ef-input" id="as-{{ $scope }}" name="assign[{{ $scope }}][]" multiple size="6">
                        @foreach ($choices[$scope] as $val => $name)
                            <option value="{{ $val }}" @selected(in_array((string) $val, array_map('strval', (array) ($assigned[$scope] ?? [])), true))>{{ $name }}</option>
                        @endforeach
                    </select></div>
            @endforeach
        </div>
    </div>

    <button class="ef-btn" type="submit">Salva il piano</button>
</form>

@if ($editing)
<div class="ef-card ef-block">
    <h3>Altre azioni</h3>
    <div class="ef-actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.pay-plans.create', ['copia' => $editing->id]) }}">Duplica (per una nuova versione o un piano simile)</a>
        <form method="post" action="{{ route('manager.pay-plans.destroy', $editing) }}" data-confirm="Eliminare il piano &quot;{{ $editing->name }}&quot;? I mesi che usavano questo piano verranno ricalcolati con gli altri piani.">@csrf
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina il piano</button></form>
    </div>
</div>
@endif

<template id="pp-tpl-item">@include('manager.pay-plans._item', ['i' => '__I__', 'item' => ['label' => '', 'category' => 'sim', 'tiers' => [['min_qty' => $agent ? 0 : 1]]], 'agent' => $agent])</template>
<template id="pp-tpl-tier">@include('manager.pay-plans._tier', ['i' => '__I__', 't' => '__T__', 'tier' => [], 'agent' => $agent])</template>
<template id="pp-tpl-extra">@include('manager.pay-plans._extra', ['i' => '__I__', 'x' => '__T__', 'extra' => []])</template>
<script>
(function () {
    var n = Date.now();
    function fromTpl(id, i) {
        var html = document.getElementById(id).innerHTML.split('__I__').join(i).split('__T__').join(n++);
        var box = document.createElement(id === 'pp-tpl-item' ? 'div' : 'tbody');
        box.innerHTML = html.trim();
        return box.firstElementChild;
    }
    document.getElementById('pp-form').addEventListener('click', function (e) {
        var add = e.target.closest('[data-pp-add]');
        var rem = e.target.closest('[data-pp-remove]');
        if (add) {
            var what = add.getAttribute('data-pp-add');
            if (what === 'item') {
                document.getElementById('pp-items').appendChild(fromTpl('pp-tpl-item', n++));
            } else {
                var item = add.closest('.pp-item');
                var i = item.getAttribute('data-pp-index');
                item.querySelector(what === 'tier' ? '[data-pp-tiers]' : '[data-pp-extras]').appendChild(fromTpl(what === 'tier' ? 'pp-tpl-tier' : 'pp-tpl-extra', i));
            }
        } else if (rem) {
            var sel = rem.getAttribute('data-pp-remove');
            var el = sel === 'tr' ? rem.closest('tr') : rem.closest(sel);
            if (sel !== 'tr' && document.querySelectorAll('#pp-items .pp-item').length <= 1) { return; }
            if (el) { el.remove(); }
        }
    });
})();
</script>
@endsection
