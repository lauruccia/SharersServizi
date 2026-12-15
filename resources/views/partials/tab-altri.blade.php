<h2>Altri operatori mobile</h2>
<div class="ef-cols3">
    @php($altri = config('effepi.pricing.sim_altri'))
    @foreach ($altri['operators'] as $operator)
        <div class="ef-card"><h3>{{ $operator }}</h3><p class="ef-muted">Da {{ $altri['min_quantity'] }} a {{ max($altri['quantities']) }} SIM: {{ number_format($altri['prices'][$operator][0], 2, ',', '.') }} € a SIM con {{ $altri['min_quantity'] }} pezzi, {{ number_format($altri['prices'][$operator][1], 2, ',', '.') }} € oltre.</p></div>
    @endforeach
</div>
<div class="ef-block">
    @if ($canOrder)
        <a class="ef-btn" href="{{ route('orders.create', 'sim') }}">Ordina adesso</a>
    @else
        @include('partials.cannot-order')
    @endif
</div>
