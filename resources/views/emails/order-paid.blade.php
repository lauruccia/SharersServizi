@extends('emails.layout')
@section('content')
<p><strong>L'ordine {{ $order->groupRef() }} è stato pagato: si può preparare e spedire.</strong></p>
<p>Ragione sociale: <strong>{{ $order->business_name }}</strong><br>
Spedire a: @if ($order->delivery_contact){{ $order->delivery_contact }}, @endif{{ $order->fullAddress() }}@if ($order->delivery_phone) · tel. {{ $order->delivery_phone }}@endif<br>
Pagamento: {{ $order->paymentLabel() }}, {{ number_format($grandTotal, 2, ',', '.') }} €, registrato il {{ $order->paid_at?->format('d/m/Y') }} alle {{ $order->paid_at?->format('H:i') }}<br>
Agente: {{ $orders->pluck('agent_name')->filter()->unique()->implode(', ') ?: '—' }}</p>
@foreach ($orders as $part)
<p style="margin:18px 0 6px"><strong>{{ $part->typeLabel() }} {{ $part->number }}</strong>@if ($part->goods_type) · {{ $part->goods_type }}@endif</p>
<table style="width:100%;border-collapse:collapse;font-size:14px">
    <tr style="background:#f2f3f7"><th align="left" style="padding:8px">Da preparare</th><th align="right" style="padding:8px">Q.tà</th></tr>
    @foreach ($part->items as $item)
        <tr><td style="padding:8px;border-bottom:1px solid #dfe2e8">{{ $item->description }}</td>
            <td align="right" style="padding:8px;border-bottom:1px solid #dfe2e8">{{ $item->quantity }}</td></tr>
    @endforeach
</table>
@endforeach
@if ($order->notes)<p>Note: {{ $order->notes }}</p>@endif
<p><a href="{{ route('orders.group', $order->groupRef()) }}">Apri l'ordine e segna la spedizione</a></p>
@endsection
