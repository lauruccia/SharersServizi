@extends('layouts.area')
@section('title', 'Area manager: ordini da fatturare')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
    $query = [
        'dal' => $filters['from']->toDateString(), 'al' => $filters['to']->toDateString(),
        'stato' => $filters['only_new'] ? 'da_esportare' : 'tutti',
        'pagamento' => $filters['only_paid'] ? 'pagati' : 'tutti',
        'tipo' => $filters['type'],
    ];
    $withWarnings = $orders->filter(fn ($o) => $export->warnings($o));
@endphp
@section('content')
<p><a class="ef-link" href="{{ route('manager.orders') }}">← Ordini</a></p>
<div class="cr-head">
    <h1>Ordini da fatturare</h1>
    <x-page-help>Scegli il periodo, controlla l'elenco e scarica il file per il programma di fatturazione. L'Excel ha due fogli: <strong>Ordini</strong> (una riga per ordine, per caricarli a mano) e <strong>Righe</strong> (una riga per articolo con i dati del cliente, per l'import). Il CSV contiene le righe per articolo. Gli ordini scaricati risultano <strong>esportati</strong> e la volta dopo non ricompaiono, così nessuno viene fatturato due volte.</x-page-help>
</div>

<form class="ef-card ef-block" method="get" action="{{ route('manager.orders.export') }}">
    <div class="ef-cols4">
        <div class="ef-field"><label for="dal">Ordini dal</label><input class="ef-input" id="dal" type="date" name="dal" value="{{ $query['dal'] }}"></div>
        <div class="ef-field"><label for="al">al</label><input class="ef-input" id="al" type="date" name="al" value="{{ $query['al'] }}"></div>
        <div class="ef-field"><label for="stato">Quali ordini</label>
            <select class="ef-input" id="stato" name="stato">
                <option value="da_esportare" @selected($filters['only_new'])>Solo quelli mai esportati</option>
                <option value="tutti" @selected(! $filters['only_new'])>Anche quelli già esportati</option>
            </select></div>
        <div class="ef-field"><label for="pagamento">Pagamento</label>
            <select class="ef-input" id="pagamento" name="pagamento">
                <option value="tutti" @selected(! $filters['only_paid'])>Pagati e in attesa</option>
                <option value="pagati" @selected($filters['only_paid'])>Solo pagati</option>
            </select></div>
        <div class="ef-field"><label for="tipo">Tipo di ordine</label>
            <select class="ef-input" id="tipo" name="tipo">
                <option value="">Tutti</option>
                @foreach (\App\Models\Order::TYPES as $key => $label)<option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>@endforeach
            </select></div>
    </div>
    <button class="ef-btn ef-btn--ghost" type="submit">Aggiorna l'elenco</button>
</form>

@if ($orders->isEmpty())
    <div class="ef-empty">Nessun ordine da fatturare con questi filtri.</div>
@else
    <div class="ef-cols4 ef-block">
        <div class="ef-card"><div class="ef-label">Ordini</div><p class="ef-kpi">{{ $orders->count() }}</p>@if ($withWarnings->isNotEmpty())<div class="ef-muted">{{ $withWarnings->count() }} da controllare</div>@endif</div>
        <div class="ef-card"><div class="ef-label">Imponibile</div><p class="ef-kpi">{{ $eur($totals['taxable']) }}</p></div>
        <div class="ef-card"><div class="ef-label">IVA</div><p class="ef-kpi">{{ $eur($totals['vat']) }}</p></div>
        <div class="ef-card"><div class="ef-label">Totale</div><p class="ef-kpi">{{ $eur($totals['total']) }}</p></div>
    </div>

    <form class="ef-card ef-block" method="post" action="{{ route('manager.orders.export.download') }}">
        @csrf
        @foreach ($query as $key => $value)@if ($value !== null)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
        <div class="ef-actions">
            <label><input type="checkbox" name="mark" value="1" checked> Segna questi {{ $orders->count() }} ordini come esportati</label>
            <button class="ef-btn" type="submit" name="formato" value="xlsx">Scarica Excel</button>
            <button class="ef-btn ef-btn--ghost" type="submit" name="formato" value="csv">Scarica CSV</button>
        </div>
    </form>

    <div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
        <thead><tr><th>Data</th><th>Ordine</th><th>Cliente</th><th>Partita IVA</th><th>Imponibile</th><th>IVA</th><th>Totale</th><th>Pagamento</th><th>Fatturazione</th></tr></thead>
        <tbody>
        @foreach ($orders as $order)
            @php($t = $export->totals($order))
            @php($warnings = $export->warnings($order))
            <tr>
                <td>{{ $order->order_date->format('d/m/Y') }}</td>
                <td><a class="ef-link" href="{{ route('orders.show', $order) }}">{{ $order->number }}</a><br><span class="ef-muted">{{ $order->typeLabel() }}</span></td>
                <td>{{ $order->dealer?->business_name ?? $order->business_name }}@if ($warnings)<br><span class="ef-badge ef-badge--warn">{{ implode(' · ', $warnings) }}</span>@endif</td>
                <td>{{ $order->dealer?->vat_number ?: '—' }}</td>
                <td>{{ $eur($t['taxable']) }}</td>
                <td>{{ $export->isArt74($order) ? 'art. 74' : $eur($t['vat']) }}</td>
                <td>{{ $eur($t['total']) }}</td>
                <td>@if ($order->isPaid())<span class="ef-badge ef-badge--ok">pagato il {{ $order->paid_at->format('d/m') }}</span>@else<span class="ef-muted">in attesa</span>@endif</td>
                <td>
                    @if ($order->isInvoiceExported())
                        <span class="ef-muted">esportato il {{ $order->invoice_exported_at->format('d/m/Y') }}</span>
                        <form class="ef-inline-form" method="post" action="{{ route('manager.orders.export.reset', $order) }}" data-confirm="Rimettere l'ordine {{ $order->number }} tra quelli da esportare?">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Da esportare</button></form>
                    @else
                        <span class="ef-badge">da esportare</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
@endif
@endsection
