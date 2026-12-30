@extends('layouts.area')
@section('title', 'Area manager: ordini')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<div class="cr-head">
    <h1>Ordini</h1>
    <x-page-help>Tutti gli ordini inviati da dealer, agenti e back office. Un carrello con più tipi di prodotto arriva in più parti con lo stesso riferimento: "Segna pagato" vale per tutte.</x-page-help>
    <div class="ef-actions cr-head__actions">
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.orders.export') }}">Esporta per la fatturazione</a>
        <a class="ef-btn ef-btn--small" href="{{ route('orders.shop') }}">Nuovo ordine per un dealer</a>
    </div>
</div>
<div class="cr-netbar">
<nav class="ef-tabs" aria-label="Tipo di ordine">
    <a class="ef-tab" href="{{ route('manager.orders', array_filter($filters)) }}" @if (! $type) aria-current="page" @endif>Tutti</a>
    @foreach (['optima' => 'Optima', 'altri_operatori' => 'SIM altri operatori', 'promo' => 'Promo Dedicate', 'generico' => 'Generici'] as $key => $label)
        <a class="ef-tab" href="{{ route('manager.orders', array_filter($filters + ['tipo' => $key])) }}" @if ($type === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
<div class="cr-todos">
@if ($toShip)
    <a class="cr-notice cr-todo cr-notice--ok" href="{{ route('manager.orders', ['pagamento' => 'pagato', 'stato' => 'ricevuto']) }}"><b>Da preparare e spedire: {{ $toShip }}</b><span class="cr-todo__text">{{ $toShip === 1 ? 'Un ordine pagato aspetta' : $toShip.' ordini pagati aspettano' }} la spedizione.</span><span class="cr-go">Vedi →</span></a>
@endif
@if ($toCollect)
    <a class="cr-notice cr-todo cr-notice--warn" href="{{ route('manager.orders', ['pagamento' => 'in_attesa']) }}"><b>Da incassare: {{ $toCollect }}</b><span class="cr-todo__text">{{ $toCollect === 1 ? 'Un ordine aspetta' : $toCollect.' ordini aspettano' }} il pagamento.</span><span class="cr-go">Vedi →</span></a>
@endif
@if ($proofsToCheck)
    <a class="cr-notice cr-todo cr-notice--warn" href="{{ route('manager.orders', ['pagamento' => 'contabile']) }}"><b>Bonifici da controllare: {{ $proofsToCheck }}</b><span class="cr-todo__text">{{ $proofsToCheck === 1 ? 'Per un ordine da incassare è stata caricata' : 'Per '.$proofsToCheck.' ordini da incassare è stata caricata' }} la contabile.</span><span class="cr-go">Vedi →</span></a>
@endif
</div>
</div>

<form class="ef-card ef-filters cr-more" method="get" action="{{ route('manager.orders') }}">
    @if ($type)<input type="hidden" name="tipo" value="{{ $type }}">@endif
    <div class="ef-field"><label for="f-q">Cerca</label><input class="ef-input" id="f-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Numero o dealer"></div>
    <input class="cr-more__check" type="checkbox" id="f-more" @checked(array_filter(\Illuminate\Support\Arr::except($filters, 'q')))>
    <label class="ef-btn ef-btn--small ef-btn--ghost cr-more__btn" for="f-more">Altri filtri</label>
    <div class="ef-field"><label for="f-p">Pagamento</label>
        <select class="ef-input" id="f-p" name="pagamento"><option value="">Tutti</option>
            <option value="in_attesa" @selected($filters['pagamento'] === 'in_attesa')>Da incassare</option>
            <option value="contabile" @selected($filters['pagamento'] === 'contabile')>Contabile caricata</option>
            <option value="pagato" @selected($filters['pagamento'] === 'pagato')>Pagati</option></select></div>
    <div class="ef-field"><label for="f-s">Spedizione</label>
        <select class="ef-input" id="f-s" name="stato"><option value="">Tutti</option>
            @foreach (config('effepi.order_statuses') as $key => $label)<option value="{{ $key }}" @selected($filters['stato'] === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="ef-field"><label for="f-d">Dal</label><input class="ef-input" id="f-d" type="date" name="dal" value="{{ $filters['dal'] }}"></div>
    <div class="ef-field"><label for="f-a">Al</label><input class="ef-input" id="f-a" type="date" name="al" value="{{ $filters['al'] }}"></div>
    <div class="ef-filters__go"><button class="ef-btn ef-btn--small" type="submit">Filtra</button>
        @if (array_filter($filters))<a class="ef-link ef-small" href="{{ route('manager.orders', array_filter(['tipo' => $type])) }}">Azzera</a>@endif</div>
</form>

@if ($orders->isEmpty())
    <div class="ef-empty">{{ $type || array_filter($filters) ? 'Nessun ordine con questi filtri.' : 'Ancora nessun ordine.' }}</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Data</th><th>Ordine</th><th>Dealer</th><th>Inserito da</th><th>Tipo</th><th>Totale</th><th>Pagamento</th><th>Spedizione</th><th>Fatturazione</th></tr></thead>
    <tbody>
    @foreach ($orders as $order)
        <tr>
            <td>{{ $order->order_date->format('d/m/Y') }}</td>
            <td><a class="ef-link" href="{{ route('orders.show', $order) }}">{{ $order->number }}</a>@if (isset($newIds[$order->id])) <span class="ef-count ef-count--new">nuovo</span>@endif @if ($order->groupRef()) · <a class="ef-link ef-small" href="{{ route('orders.print', $order->groupRef()) }}" target="_blank" rel="noopener">Stampa</a>@endif @if ($order->cart_ref && $order->cart_ref !== $order->number)<br><span class="ef-muted ef-small">carrello {{ $order->cart_ref }}</span>@endif
                @if (! $order->emailed_at)<br><span class="ef-badge ef-badge--warn">email non inviata</span>@endif</td>
            <td>{{ $order->business_name }}</td>
            <td>{{ $order->user?->name ?? '—' }}</td>
            <td>{{ $order->typeLabel() }}</td>
            <td>{{ number_format($order->total, 2, ',', '.') }} €@if ($order->shipping_cost === null)<br><span class="ef-muted">+ trasporto</span>@endif</td>
            <td>
                @if ($order->isPaid())
                    <span class="ef-badge ef-badge--ok">pagato il {{ $order->paid_at->format('d/m') }}</span>@if ($order->payment_method === 'carta')<br><span class="ef-muted ef-small">carta</span>@endif
                @elseif ($order->isCancelled())
                    <span class="ef-muted">—</span>
                @else
                    <form method="post" action="{{ route('manager.orders.paid', $order) }}" data-confirm="Segnare pagato l'ordine {{ $order->groupRef() }}{{ $order->cart_ref && $order->cart_ref !== $order->number ? ' (tutte le parti del carrello)' : '' }}?">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Segna pagato</button></form>
                @endif
                @if (isset($proofRefs[$order->groupRef()]))<a class="ef-link ef-small" href="{{ route('orders.group', $order->groupRef()) }}">contabile caricata</a>@endif
            </td>
            <td><span class="ef-badge {{ $order->isCancelled() ? 'ef-badge--warn' : (($order->status ?? 'ricevuto') === 'ricevuto' ? '' : 'ef-badge--ok') }}">{{ $order->statusLabel() }}</span>
                @if ($order->tracking_number)<br><span class="ef-muted ef-small">{{ $order->tracking_number }}</span>@endif</td>
            <td>@if ($order->isInvoiceExported())<span class="ef-muted">esportato il {{ $order->invoice_exported_at->format('d/m') }}</span>@else<span class="ef-muted">da esportare</span>@endif</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $orders->links('vendor.pagination.ef') }}
@endif
@endsection
