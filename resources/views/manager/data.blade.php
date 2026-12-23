@extends('layouts.area')
@section('title', 'Dati '.$title)
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<p><a class="ef-link" href="{{ route('manager.dashboard', ['scheda' => $area]) }}">← {{ $title }} nella Panoramica</a></p>
<h1>Dati {{ $title }}</h1>
<p>Carica un file Excel o CSV e scegli le colonne, oppure inserisci i dati a mano. Lo stesso file caricato due volte non raddoppia i dati.</p>

<div class="ef-cols2 ef-block">
    @foreach ($kinds as $kind => $spec)
        <form class="ef-card" method="post" action="{{ route('manager.data.upload', $kind) }}" enctype="multipart/form-data">@csrf
            <h2 class="ef-h2-small">Carica: {{ lcfirst($spec['title']) }}</h2>
            <p class="ef-muted">Colonne necessarie: {{ collect($spec['fields'])->filter(fn ($f) => $f[1])->map(fn ($f) => mb_strtolower($f[0]))->implode(', ') }}.</p>
            <div class="ef-field"><input class="ef-input" type="file" name="file" accept=".xls,.xlsx,.csv" required aria-label="File: {{ $spec['title'] }}"></div>
            <button class="ef-btn ef-btn--small" type="submit">Avanti: scegli le colonne</button>
        </form>
    @endforeach
    @if ($area === 'sharers')
        <form class="ef-card" method="post" action="{{ route('manager.data.purchase') }}">@csrf
            <h2 class="ef-h2-small">Aggiungi un acquisto a mano</h2>
            <div class="ef-field"><label for="p-dealer">Dealer</label>@include('manager.partials.dealer-select', ['id' => 'p-dealer'])</div>
            <div class="ef-cols2">
                <div class="ef-field"><label for="p-date">Data</label><input class="ef-input" id="p-date" type="date" name="purchased_at" value="{{ old('purchased_at', now()->toDateString()) }}" required></div>
                <div class="ef-field"><label for="p-ref">Numero ordine o fattura</label><input class="ef-input" id="p-ref" name="reference" maxlength="80" value="{{ old('reference') }}"></div>
                <div class="ef-field"><label for="p-amount">Importo senza trasporto (€)</label><input class="ef-input" id="p-amount" name="amount" inputmode="decimal" value="{{ old('amount') }}" required></div>
                <div class="ef-field"><label for="p-vat">L'importo è</label><select class="ef-input" id="p-vat" name="vat"><option value="esclusa">IVA esclusa</option><option value="inclusa" @selected(old('vat') === 'inclusa')>IVA compresa</option></select></div>
            </div>
            <button class="ef-btn ef-btn--small" type="submit">Registra l'acquisto</button>
        </form>
    @else
        <form class="ef-card" method="post" action="{{ route('manager.data.card') }}">@csrf
            <h2 class="ef-h2-small">Aggiungi una carta a mano</h2>
            <div class="ef-field"><label for="c-dealer">Negozio</label>@include('manager.partials.dealer-select', ['id' => 'c-dealer'])</div>
            <div class="ef-cols2">
                <div class="ef-field"><label for="c-number">Numero carta</label><input class="ef-input" id="c-number" name="number" maxlength="60" value="{{ old('number') }}" required></div>
                <div class="ef-field"><label for="c-type">Tipo</label><select class="ef-input" id="c-type" name="type">@foreach (\App\Models\FidelityCard::TYPES as $k => $label)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="ef-field"><label for="c-name">Cliente</label><input class="ef-input" id="c-name" name="customer_name" maxlength="190" value="{{ old('customer_name') }}"></div>
                <div class="ef-field"><label for="c-date">Attivata il</label><input class="ef-input" id="c-date" type="date" name="activated_at" value="{{ old('activated_at', now()->toDateString()) }}"></div>
            </div>
            <button class="ef-btn ef-btn--small" type="submit">Registra la carta</button>
        </form>
        <form class="ef-card" method="post" action="{{ route('manager.data.movement') }}">@csrf
            <h2 class="ef-h2-small">Aggiungi punti a mano</h2>
            <div class="ef-cols2">
                <div class="ef-field"><label for="m-card">Numero carta</label><input class="ef-input" id="m-card" name="card_number" value="{{ old('card_number') }}" required></div>
                <div class="ef-field"><label for="m-date">Data</label><input class="ef-input" id="m-date" type="date" name="moved_at" value="{{ old('moved_at', now()->toDateString()) }}" required></div>
                <div class="ef-field"><label for="m-dir">Punti</label><select class="ef-input" id="m-dir" name="direction"><option value="issued">emessi</option><option value="redeemed" @selected(old('direction') === 'redeemed')>riscattati</option></select></div>
                <div class="ef-field"><label for="m-points">Quanti</label><input class="ef-input" id="m-points" type="number" name="points" min="1" value="{{ old('points') }}" required></div>
            </div>
            <button class="ef-btn ef-btn--small" type="submit">Registra i punti</button>
        </form>
    @endif
</div>

@if ($unmatched->isNotEmpty())
<section class="ef-card ef-block">
    <h2 class="ef-h2-small">Negozi da abbinare</h2>
    <p class="ef-muted">Questi nomi non corrispondono a un dealer del portale. Finché non li abbini, restano senza agente.</p>
    @foreach ($unmatched as $i => $u)
        <form class="ef-actions" method="post" action="{{ route('manager.data.match', $area) }}" style="margin-bottom:8px">@csrf
            <input type="hidden" name="dealer_name" value="{{ $u->dealer_name }}">
            <strong style="min-width:200px">{{ $u->dealer_name }} <span class="ef-muted">· {{ $u->n }}</span></strong>
            @include('manager.partials.dealer-select', ['id' => 'u-'.$i, 'style' => 'width:auto;max-width:280px', 'noOld' => true])
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Abbina</button>
        </form>
    @endforeach
</section>
@endif

@if ($area === 'sharers')
@include('manager.partials.data-sharers-sites')
@php
    $resellers = $dealers->filter(fn ($d) => $d->sharers_since);
@endphp
<section class="ef-card ef-block">
    <h2 class="ef-h2-small">Dealer abilitati su Sharers ({{ $resellers->count() }})</h2>
    <form class="ef-actions" method="post" action="{{ route('manager.data.reseller') }}">@csrf
        @include('manager.partials.dealer-select', ['id' => 'r-dealer', 'style' => 'width:auto;max-width:280px', 'noOld' => true])
        <input class="ef-input" type="date" name="sharers_since" value="{{ now()->toDateString() }}" required aria-label="Abilitato dal" style="width:auto">
        <button class="ef-btn ef-btn--small" type="submit">Abilita</button>
    </form>
    @if ($resellers->isNotEmpty())
    <details class="ef-details" style="margin-top:12px"><summary>Vedi l'elenco</summary>
        @foreach ($resellers as $d)
            <form class="ef-order-line ef-order-line--split" method="post" action="{{ route('manager.data.reseller') }}" data-confirm="Togliere {{ $d->business_name }} dai rivenditori Sharers? I suoi acquisti restano.">@csrf
                <input type="hidden" name="dealer_id" value="{{ $d->id }}">
                <span>{{ $d->business_name }} <span class="ef-muted">· dal {{ $d->sharers_since->format('d/m/Y') }}</span></span>
                <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Togli</button>
            </form>
        @endforeach
    </details>
    @endif
</section>
@if ($recent->isNotEmpty())
<section class="ef-card ef-block"><h2 class="ef-h2-small">Ultimi acquisti inseriti a mano</h2>
    @foreach ($recent as $p)
        <form class="ef-order-line ef-order-line--split" method="post" action="{{ route('manager.data.purchase.destroy', $p) }}" data-confirm="Eliminare questo acquisto?">@csrf
            <span>{{ $p->purchased_at->format('d/m/Y') }} · {{ $p->dealer?->business_name ?? $p->dealer_name }}@if ($p->reference) · {{ $p->reference }}@endif</span>
            <span><strong>{{ \App\Services\ProductionReport::eur($p->taxable_cents) }}</strong> <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></span>
        </form>
    @endforeach
</section>
@endif
@endif

@if ($imports->isNotEmpty())
<h2 class="ef-h2-small ef-block">File caricati</h2>
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Quando</th><th>File</th><th>Contenuto</th><th>Righe</th><th>Da</th><th></th></tr></thead>
    <tbody>
    @foreach ($imports as $i)
        <tr>
            <td data-label="Quando">{{ $i->created_at->format('d/m/Y H:i') }}</td><td data-label="File">{{ $i->filename }}</td>
            <td data-label="Contenuto">{{ \App\Services\DataFileImporter::KINDS[$i->kind]['title'] ?? $i->kind }}</td><td data-label="Righe">{{ $i->rows_count }}</td><td data-label="Da">{{ $i->user?->name ?? '—' }}</td>
            <td class="ef-td-actions"><form method="post" action="{{ route('manager.data.destroy', $i) }}" data-confirm="Eliminare questo caricamento e tutte le righe che ha creato?{{ $i->kind === 'fidelity-carte' ? ' Con le carte si eliminano anche i loro punti.' : '' }}">@csrf<button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina</button></form></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endif
@endsection
