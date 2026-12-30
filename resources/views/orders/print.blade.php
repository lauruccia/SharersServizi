<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Ordine {{ $ref }} · {{ $first->business_name }}</title>
<style>
    body{font-family:Poppins,Arial,sans-serif;color:#1d1d1f;margin:0;background:#f3f5f8;font-size:14px}
    .doc{max-width:820px;margin:24px auto;background:#fff;padding:40px 48px;box-shadow:0 2px 16px rgba(0,0,0,.08)}
    .head{display:flex;justify-content:space-between;gap:24px;align-items:flex-start}
    .head img{height:72px;width:auto}
    h1{font-size:22px;margin:0 0 4px}
    h2{font-size:15px;margin:28px 0 0}
    .muted{color:#666;font-size:13px}
    .parties{display:flex;flex-wrap:wrap;gap:24px 32px;margin:24px 0}
    .parties>div{flex:1 1 220px}
    .label{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#777;margin-bottom:4px}
    table{width:100%;border-collapse:collapse;margin-top:10px}
    th,td{padding:7px 6px;border-bottom:1px solid #e5e7eb;text-align:left;font-size:13px;vertical-align:top}
    td.num,th.num{text-align:right;white-space:nowrap}
    tr.strong td{font-weight:700;border-top:2px solid #1d1d1f;border-bottom:0}
    .grand{display:flex;justify-content:space-between;margin-top:22px;padding:12px 6px;border-top:2px solid #1d1d1f;border-bottom:2px solid #1d1d1f;font-size:17px;font-weight:700}
    .part{break-inside:avoid}
    .wrap{overflow-x:auto}
    .actions{max-width:820px;margin:16px auto;text-align:right}
    .actions button,.actions a{font:inherit;padding:10px 20px;border-radius:999px;border:2px solid #0086c8;background:#0086c8;color:#fff;cursor:pointer;text-decoration:none;margin-left:8px;display:inline-block}
    .actions a{background:#fff;color:#0086c8}
    @media (max-width:640px){.doc{margin:12px;padding:20px 16px}.actions{margin:12px}}
    @media print{body{background:#fff}.doc{box-shadow:none;margin:0;padding:0;max-width:none}.actions{display:none}.wrap{overflow:visible}@page{margin:14mm}}
</style>
</head>
<body>
@php
    $euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
    $company = config('effepi.company');
    $live = $orders->reject->isCancelled();
    $total = $live->sum(fn ($o) => (float) $o->total);
    $unknown = $live->contains(fn ($o) => $o->shipping_cost === null);
    $paid = $live->isNotEmpty() && $live->every->isPaid();
@endphp
<div class="actions">
    <a href="{{ route('orders.group', $ref) }}">← Torna all'ordine</a>
    <button type="button" onclick="window.print()">Stampa o salva in PDF</button>
</div>
<div class="doc">
    <div class="head">
        <div>
            <h1>Ordine {{ $ref }}</h1>
            <div class="muted">Del {{ $first->order_date->format('d/m/Y') }}@if ($first->user) · inserito da {{ $first->user->name }}@endif</div>
            <div class="muted">Agente: {{ $orders->pluck('agent_name')->filter()->unique()->implode(', ') ?: '—' }}</div>
        </div>
        <img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia">
    </div>

    <div class="parties">
        <div>
            <div class="label">Cliente</div>
            <strong>{{ $dealer?->business_name ?? $first->business_name }}</strong>
            @foreach (array_filter([
                $dealer?->legal_address ?: $dealer?->operating_address,
                $dealer?->vat_number ? 'P. IVA '.$dealer->vat_number : null,
                $dealer?->sdi_code ? 'Codice SDI '.$dealer->sdi_code : null,
                $dealer?->pec ? 'PEC '.$dealer->pec : null,
                $dealer?->email ?: $first->customer_email,
            ]) as $row)<div class="muted">{{ $row }}</div>@endforeach
        </div>
        <div>
            <div class="label">Consegna</div>
            @if ($first->delivery_contact)<strong>{{ $first->delivery_contact }}</strong>@endif
            <div class="muted">{{ $first->fullAddress() }}</div>
            @if ($first->delivery_phone)<div class="muted">Tel. {{ $first->delivery_phone }}</div>@endif
        </div>
        <div>
            <div class="label">Fornitore</div>
            <strong>{{ $company['name'] }}</strong>
            @foreach (array_filter([$company['address'], $company['vat'] ? 'P. IVA '.$company['vat'] : null]) as $row)<div class="muted">{{ $row }}</div>@endforeach
        </div>
    </div>

    @foreach ($orders as $order)
        @php
            $t = $fiscal->totals($order);
            $notes = $order->items->pluck('note')->values();
        @endphp
        <section class="part">
            <h2>{{ $order->typeLabel() }} · {{ $order->number }}@if ($order->isCancelled()) · ANNULLATO @endif</h2>
            <div class="wrap"><table>
                <thead><tr><th>Descrizione</th><th class="num">Q.tà</th><th class="num">Prezzo</th><th class="num">Importo</th><th class="num">IVA</th></tr></thead>
                <tbody>
                @foreach ($fiscal->lines($order) as $i => $l)
                    <tr><td>{{ $l['description'] }}@if ($notes[$i] ?? null)<div class="muted">{{ $notes[$i] }}</div>@endif</td>
                        <td class="num">{{ $l['quantity'] }}</td><td class="num">{{ $euro($l['unit_price']) }}</td><td class="num">{{ $euro($l['amount']) }}</td>
                        <td class="num">{{ $l['nature'] ? $l['nature'] : rtrim(rtrim(number_format($l['rate'], 2, ',', ''), '0'), ',').'%' }}</td></tr>
                @endforeach
                @if ($order->shipping_cost === null)<tr><td colspan="3">Spese di trasporto</td><td class="num" colspan="2">da comunicare</td></tr>@endif
                <tr><td colspan="3">Imponibile</td><td class="num">{{ $euro($t['taxable']) }}</td><td></td></tr>
                <tr><td colspan="3">IVA</td><td class="num">{{ $euro($t['vat']) }}</td><td></td></tr>
                <tr class="strong"><td colspan="3">Totale {{ $order->number }}</td><td class="num">{{ $euro($order->total) }}</td><td></td></tr>
                </tbody>
            </table></div>
            @if ($order->vat_note)<p class="muted">{{ $order->vat_note }}</p>@endif
            @if ($order->tracking_number || $order->carrier)<p class="muted">Spedizione: {{ trim($order->carrier.' '.$order->tracking_number) }}@if ($order->shipped_at), {{ $order->shipped_at->format('d/m/Y') }}@endif</p>@endif
        </section>
    @endforeach

    @if ($otherParts > 0)<p class="muted">Questo ordine ha altre {{ $otherParts }} parti seguite da un altro agente, non comprese in questa stampa.</p>@endif
    <div class="grand"><span>Totale ordine{{ $unknown ? ' (trasporto da comunicare escluso)' : '' }}</span><span>{{ $euro($total) }}</span></div>

    <p>Pagamento: <strong>{{ $first->paymentLabel() }}</strong>, {{ $live->isEmpty() ? 'ordine annullato' : ($paid ? 'pagato il '.$live->max('paid_at')?->format('d/m/Y') : 'da pagare') }}.
        @if (! $paid && $live->isNotEmpty() && $first->payment_method === 'bonifico' && config('effepi.bank.iban'))<br>Bonifico a {{ config('effepi.bank.holder') }}, IBAN {{ config('effepi.bank.iban') }}, causale {{ $ref }}.@endif</p>
    @if ($first->notes)<p>Note: {{ $first->notes }}</p>@endif
    <p class="muted">Riepilogo dell'ordine, non è un documento fiscale. Stampato il {{ now()->format('d/m/Y H:i') }}.</p>
</div>
</body>
</html>
