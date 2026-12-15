<h2>Altri operatori mobile</h2>
<div class="ef-cols3">
    @foreach (\App\Models\OtherOperator::forBrowser() as $op)
        <div class="ef-card"><h3>{{ $op['name'] }}</h3><p class="ef-muted">Pacchetti da {{ implode(', ', $op['quantities']) }} SIM.
            @foreach ($op['tiers'] as $t){{ $loop->first ? 'Prezzo per SIM' : ', da '.$t['min'].' pezzi' }} {{ number_format($t['price'], 2, ',', '.') }} €@endforeach.</p></div>
    @endforeach
</div>
<div class="ef-block">
    @if ($canOrder)
        <a class="ef-btn" href="{{ route('orders.create', 'sim') }}">Ordina adesso</a>
    @else
        @include('partials.cannot-order')
    @endif
</div>
