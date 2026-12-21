{{-- Righe di un ordine (o di una parte del carrello) come elenco: si legge bene anche sul telefono.
     $items: righe (array o modelli), $shipping: null = da quantificare, $total --}}
@php($euro = fn ($v) => number_format((float) $v, 2, ',', '.').' €')
<ul class="ef-lines">
    @foreach ($items as $item)
        <li>
            <span class="ef-lines__what">{{ $item['description'] }}
                <small>{{ $item['quantity'] }} × {{ $euro($item['unit_price']) }}@if (! empty($item['note'])) · {{ $item['note'] }}@endif</small></span>
            <span class="ef-lines__amount">{{ $euro($item['amount']) }}</span>
        </li>
    @endforeach
    <li class="ef-lines__ship"><span class="ef-lines__what">Spese di trasporto</span><span class="ef-lines__amount">{{ $shipping === null ? 'da quantificare' : $euro($shipping) }}</span></li>
    <li class="ef-lines__total"><span class="ef-lines__what">Totale{{ $shipping === null ? ' (trasporto escluso)' : '' }}</span><span class="ef-lines__amount">{{ $euro($total) }}</span></li>
</ul>
