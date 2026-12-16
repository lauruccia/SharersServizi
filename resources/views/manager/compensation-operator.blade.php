@extends('layouts.area')
@section('title', 'Compensi dealer: '.$operator->name)
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $products = \App\Models\CompensationOperator::PRODUCTS;
    $rows = old('tiers') ?? $operator->tiers->map(fn ($t) => ['product' => $t->product, 'min_qty' => $t->min_qty, 'amount' => $t->amount])->all();
    $rows = array_merge(array_values($rows), array_fill(0, 5, ['product' => null, 'min_qty' => null, 'amount' => null]));
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<p><a class="ef-link" href="{{ route('manager.compensation-operators') }}">← Compensi dealer per operatore</a></p>
<h1>{{ $operator->name }}</h1>

<form class="ef-card ef-block" method="post" action="{{ route('manager.compensation-operators.update', $operator) }}">@csrf
    <h3>Piano compensi dealer</h3>
    <div class="ef-cols3">
        <div class="ef-field"><label for="name">Nome</label><input class="ef-input" id="name" name="name" value="{{ old('name', $operator->name) }}" required></div>
    </div>
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $operator->active))> Attivo (entra nei compensi e negli inviti)</label>
    @error('tiers')<div class="ef-alert ef-alert--warn">{{ $message }}</div>@enderror
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
        <thead><tr><th>Prodotto</th><th>Da contratti nel mese</th><th>Compenso al dealer per contratto (€)</th></tr></thead>
        <tbody>
        @foreach ($rows as $i => $r)
            <tr>
                <td><select class="ef-input" name="tiers[{{ $i }}][product]" aria-label="Prodotto"><option value="">—</option>@foreach ($products as $k => $label)<option value="{{ $k }}" @selected(($r['product'] ?? null) === $k)>{{ $label }}</option>@endforeach</select></td>
                <td><input class="ef-input ef-input--num" type="number" min="1" name="tiers[{{ $i }}][min_qty]" value="{{ $r['min_qty'] }}" aria-label="Da contratti"></td>
                <td><input class="ef-input ef-input--num" type="number" min="0" step="0.01" name="tiers[{{ $i }}][amount]" value="{{ $r['amount'] }}" aria-label="Compenso"></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <p class="ef-muted">Esempio luce: "da 1" 40 €, "da 5" 65 €: con 6 contratti nel mese il dealer prende 65 € su tutti e 6. Ogni prodotto parte da 1. Per altri scaglioni salva e riapri: compaiono altre righe vuote.</p>
    <button class="ef-btn" type="submit">Salva il piano</button>
</form>

<form class="ef-card ef-block" method="post" action="{{ route('manager.compensation-operators.upload', $operator) }}" enctype="multipart/form-data">@csrf
    <h3>Importa i contratti di {{ $operator->name }}</h3>
    <p class="ef-muted">Excel o CSV dell'operatore. Al passo dopo scegli quali colonne sono dealer, data di stipula, codice contratto e prodotto; la scelta resta salvata per il file successivo. I contratti già importati (stesso codice) vengono saltati.</p>
    <div class="ef-field"><input class="ef-input" type="file" name="file" accept=".xls,.xlsx,.csv" required aria-label="File">
        @error('file')<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror</div>
    <button class="ef-btn" type="submit">Carica e scegli le colonne</button>
</form>

<div class="ef-card ef-block">
    <div class="ef-dash__head">
        <h3>Compensi di {{ $month->translatedFormat('F Y') }}</h3>
        <form method="get"><input class="ef-input" type="month" name="mese" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" aria-label="Mese"></form>
    </div>
    @if ($lines->isEmpty())
        <div class="ef-empty">Nessun contratto in questo mese.</div>
    @else
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Dealer</th><th>Prodotto</th><th>Contratti</th><th>Per contratto</th><th>Compenso</th><th>Importo nel file</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr><td>{{ $l['dealer_name'] }}@unless ($l['dealer_id'])<br><span class="ef-badge ef-badge--warn">non abbinato</span>@endunless</td>
                <td>{{ $products[$l['product']] ?? $l['product'] }}</td><td>{{ $l['qty'] }}</td>
                <td>{{ number_format($l['unit'], 2, ',', '.') }} €</td><td><strong>{{ $eur($l['cents']) }}</strong></td>
                <td>@if ($l['reported'] === null) — @else {{ $eur($l['reported']) }}@if ($l['reported'] !== $l['cents']) <span class="ef-risk">≠</span>@endif @endif</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="4">Totale</td><td><strong>{{ $eur($lines->sum('cents')) }}</strong></td><td></td></tr></tfoot>
    </table></div>
    @endif
</div>

@if ($imports->isNotEmpty())
<div class="ef-card ef-block">
    <h3>Ultimi import</h3>
    @foreach ($imports as $imp)
        <div class="ef-order-line"><span>{{ $imp->created_at?->format('d/m/Y H:i') }} · {{ $imp->filename }} · {{ $imp->rows_count }} contratti @if ($imp->unmatched_count)· {{ $imp->unmatched_count }} non abbinati @endif · {{ $imp->user?->name }}</span>
            <form method="post" action="{{ route('manager.compensation-operators.import.destroy', [$operator, $imp->id]) }}" data-confirm="Eliminare questo import e i suoi contratti?">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></form></div>
    @endforeach
</div>
@endif
@endsection
