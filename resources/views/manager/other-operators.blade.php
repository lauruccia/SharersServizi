@extends('layouts.area')
@section('title', 'Area manager: listino altri operatori')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<div class="ef-dash__head">
    <div>
        <div class="cr-head">
            <h1>Listino SIM altri operatori</h1>
            <x-page-help>Aggiungi tutti gli operatori che vuoi, ognuno con i suoi pacchetti e i suoi scaglioni. Lo scaglione si sceglie sui pezzi di quell'operatore nell'ordine e il suo prezzo vale per tutte le SIM del pacchetto. Costo Effepi e margine agente li vede solo il back office; il margine entra nei compensi dell'agente del dealer. Le modifiche valgono per gli ordini nuovi: quelli già fatti restano con i valori del momento.</x-page-help>
        </div>
    </div>
    <div class="ef-actions"><a class="ef-btn" href="{{ route('manager.other-operators', ['modifica' => 'nuovo']) }}">Nuovo operatore</a></div>
</div>

@if ($editing)
    @php
        $rows = old('tiers') ?? $editing->tiers->map(fn ($t) => ['min_qty' => $t->min_qty, 'price' => $t->price, 'cost' => $t->cost, 'agent_margin' => $t->agent_margin])->all();
        if (! $editing->exists && ! old('tiers')) {
            $rows = [['min_qty' => 1, 'price' => null, 'cost' => null, 'agent_margin' => null]];
        }
        // Tre righe vuote in più per aggiungere scaglioni; per averne altre salva e riapri.
        $rows = array_merge(array_values($rows), array_fill(0, 3, ['min_qty' => null, 'price' => null, 'cost' => null, 'agent_margin' => null]));
    @endphp
    <form class="ef-card ef-block" method="post" action="{{ $editing->exists ? route('manager.other-operators.update', $editing) : route('manager.other-operators.store') }}">@csrf
        <h3>{{ $editing->exists ? 'Modifica '.$editing->name : 'Nuovo operatore' }}</h3>
        <div class="ef-cols3">
            <div class="ef-field"><label for="name">Nome operatore</label><input class="ef-input" id="name" name="name" value="{{ old('name', $editing->name) }}" required maxlength="80"></div>
            <div class="ef-field"><label for="quantities">Pacchetti ordinabili (pezzi, separati da virgola)</label><input class="ef-input" id="quantities" name="quantities" value="{{ old('quantities', $editing->quantities) }}" required placeholder="50, 75, 100, 150, 200"></div>
            <div class="ef-field"><label for="sort_order">Ordine nell'elenco</label><input class="ef-input ef-input--num" id="sort_order" type="number" min="0" name="sort_order" value="{{ old('sort_order', $editing->sort_order ?? 0) }}"></div>
        </div>
        <label><input type="checkbox" name="active" value="1" @checked(old('active', $editing->active ?? true))> Ordinabile da dealer e agenti</label>

        <h3 style="margin-top:1rem">Scaglioni</h3>
        @error('tiers')<div class="ef-alert ef-alert--warn">{{ $message }}</div>@enderror
        @error('quantities')<div class="ef-alert ef-alert--warn">{{ $message }}</div>@enderror
        <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
            <thead><tr><th>Da pezzi</th><th>Prezzo al dealer per SIM (€)</th><th>Costo Effepi per SIM (€)</th><th>Margine agente per SIM (€)</th></tr></thead>
            <tbody>
            @foreach ($rows as $i => $r)
                <tr>
                    <td><input class="ef-input ef-input--num" type="number" min="1" name="tiers[{{ $i }}][min_qty]" value="{{ $r['min_qty'] }}" aria-label="Da pezzi"></td>
                    <td><input class="ef-input ef-input--num" type="number" min="0" step="0.01" name="tiers[{{ $i }}][price]" value="{{ $r['price'] }}" aria-label="Prezzo al dealer"></td>
                    <td><input class="ef-input ef-input--num" type="number" min="0" step="0.01" name="tiers[{{ $i }}][cost]" value="{{ $r['cost'] }}" aria-label="Costo Effepi"></td>
                    <td><input class="ef-input ef-input--num" type="number" min="0" step="0.01" name="tiers[{{ $i }}][agent_margin]" value="{{ $r['agent_margin'] }}" aria-label="Margine agente"></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <p class="ef-muted">Il primo scaglione parte da 1. Esempio: "da 1" a 9,00 € e "da 51" a 8,50 €: con 50 pezzi tutte a 9,00 €, con 75 tutte a 8,50 €. Lascia vuote le righe che non servono.</p>
        <div class="ef-actions">
            <button class="ef-btn" type="submit">Salva</button>
            <a class="ef-btn ef-btn--ghost" href="{{ route('manager.other-operators') }}">Annulla</a>
        </div>
    </form>
@endif

<div class="ef-card ef-block">
    @if ($operators->isEmpty())
        <div class="ef-empty">Nessun operatore nel listino.</div>
    @else
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Operatore</th><th>Pacchetti</th><th>Scaglioni (prezzo · costo · margine agente)</th><th>Stato</th><th></th></tr></thead>
        <tbody>
        @foreach ($operators as $op)
            <tr>
                <td><strong>{{ $op->name }}</strong></td>
                <td>{{ implode(', ', $op->quantityList()) }}</td>
                <td>@foreach ($op->tiers as $t)<div>da {{ $t->min_qty }} pz: {{ $euro($t->price) }} · {{ $euro($t->cost) }} · {{ $euro($t->agent_margin) }}</div>@endforeach</td>
                <td>@if ($op->active)<span class="ef-badge ef-badge--ok">Ordinabile</span>@else<span class="ef-badge">Disattivato</span>@endif</td>
                <td class="ef-actions">
                    <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.other-operators', ['modifica' => $op->id]) }}">Modifica</a>
                    <form method="post" action="{{ route('manager.other-operators.destroy', $op) }}" data-confirm="Togliere {{ $op->name }} dal listino? Se ha già ordini viene solo disattivato.">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
