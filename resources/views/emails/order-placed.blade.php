@extends('emails.layout')
@section('content')
@php
    $ref = $order->groupRef();
@endphp
<p><strong>Ordine {{ $ref }}</strong> del {{ $order->order_date->format('d/m/Y') }}@if ($orders->count() > 1) · {{ $orders->count() }} parti, una per tipo di prodotto @endif</p>
<p>Ragione sociale: <strong>{{ $order->business_name }}</strong><br>
Consegna: @if ($order->delivery_contact){{ $order->delivery_contact }}, @endif{{ $order->fullAddress() }}@if ($order->delivery_phone) · tel. {{ $order->delivery_phone }}@endif<br>
Email cliente: {{ $order->customer_email }}<br>
Agente: {{ $orders->pluck('agent_name')->filter()->unique()->implode(', ') ?: '—' }}</p>
@foreach ($orders as $part)
<p style="margin:18px 0 6px"><strong>{{ $part->typeLabel() }} {{ $part->number }}</strong>@if ($part->goods_type) · {{ $part->goods_type }}@endif</p>
<table style="width:100%;border-collapse:collapse;font-size:14px">
    <tr style="background:#f2f3f7"><th align="left" style="padding:8px">Descrizione</th><th align="right" style="padding:8px">Q.tà</th><th align="right" style="padding:8px">Prezzo</th><th align="right" style="padding:8px">Importo</th></tr>
    @foreach ($part->items as $item)
        <tr><td style="padding:8px;border-bottom:1px solid #dfe2e8">{{ $item->description }}@if ($item->note)<br><span style="color:#6b7280">{{ $item->note }}</span>@endif</td>
            <td align="right" style="padding:8px;border-bottom:1px solid #dfe2e8">{{ $item->quantity }}</td>
            <td align="right" style="padding:8px;border-bottom:1px solid #dfe2e8">{{ number_format($item->unit_price, 2, ',', '.') }} €</td>
            <td align="right" style="padding:8px;border-bottom:1px solid #dfe2e8">{{ number_format($item->amount, 2, ',', '.') }} €</td></tr>
    @endforeach
    <tr><td colspan="3" style="padding:8px">Spese di trasporto</td><td align="right" style="padding:8px">{{ $part->shipping_cost === null ? 'da quantificare' : number_format($part->shipping_cost, 2, ',', '.').' €' }}</td></tr>
    <tr><td colspan="3" style="padding:8px"><strong>Totale{{ $part->shipping_cost === null ? ' (trasporto escluso)' : '' }}</strong></td><td align="right" style="padding:8px"><strong>{{ number_format($part->total, 2, ',', '.') }} €</strong></td></tr>
</table>
@if ($part->vat_note)<p style="color:#6b7280;font-size:13px;margin:4px 0 0">{{ $part->vat_note }}</p>@endif
@endforeach
@if ($orders->count() > 1)
<p style="font-size:16px;margin-top:18px"><strong>Totale da pagare: {{ number_format($grandTotal, 2, ',', '.') }} €</strong>@if ($unknownShipping) (trasporto da comunicare escluso)@endif</p>
@endif
<p>Modalità di pagamento: <strong>{{ $order->paymentLabel() }}</strong>. La merce verrà evasa solo alla ricezione del pagamento.
@if ($order->payment_method === 'bonifico' && config('effepi.bank.iban'))<br>Bonifico a {{ config('effepi.bank.holder') }}, IBAN {{ config('effepi.bank.iban') }}, causale {{ $ref }}.@endif</p>
@if ($order->notes)<p>Note: {{ $order->notes }}</p>@endif
<p><a href="{{ route('orders.group', $ref) }}">Vedi l'ordine nel portale</a></p>
@endsection
