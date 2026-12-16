@extends('layouts.area')
@section('title', 'Compensi dealer: '.$operator->name)
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $products = \App\Models\CompensationOperator::PRODUCTS;
@endphp
@section('content')
@include('manager.partials.plans-tabs')
<p><a class="ef-link" href="{{ route('manager.compensation-operators') }}">← Contratti altri operatori</a></p>
<h1>{{ $operator->name }}</h1>

<form class="ef-card ef-block" method="post" action="{{ route('manager.compensation-operators.update', $operator) }}">@csrf
    <div class="ef-cols3">
        <div class="ef-field"><label for="name">Nome</label><input class="ef-input" id="name" name="name" value="{{ old('name', $operator->name) }}" required></div>
    </div>
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $operator->active))> Attivo (entra nei compensi e negli inviti)</label>
    <button class="ef-btn" type="submit">Salva</button>
</form>

<div class="ef-card ef-block">
    <div class="ef-dash__head">
        <h3>Piani compensi di {{ $operator->name }}</h3>
        <a class="ef-btn ef-btn--small" href="{{ route('manager.pay-plans.create', ['operatore' => $operator->id]) }}">+ Nuovo piano</a>
    </div>
    @forelse ($plans as $pp)
        <div class="ef-order-line"><span><strong>{{ $pp->name }}</strong> · {{ $pp->periodLabel() }} · {{ $pp->assignments->map->label()->join(', ') }}@unless ($pp->active) · disabilitato @endunless</span>
            <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.pay-plans.edit', $pp) }}">Modifica</a></div>
    @empty
        <div class="ef-empty">Nessun piano: i contratti importati non danno compensi finché non ne crei uno.</div>
    @endforelse
</div>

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
        <thead><tr><th>Dealer</th><th>Voce</th><th>Pezzi</th><th>Medio a pezzo</th><th>Compenso</th><th>Importo nel file</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr><td>{{ $l['dealer_name'] }}@unless ($l['dealer_id'])<br><span class="ef-badge ef-badge--warn">non abbinato</span>@endunless</td>
                <td>{{ $products[$l['product']] ?? $l['product'] }}<br><span class="ef-muted">{{ $l['plan'] }}</span></td><td>{{ $l['qty'] }}</td>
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
