{{-- Filtro per linea di business. Variabili: $current (linea scelta o null), $url (indirizzo di una linea), $lineCounts ("" = tutti). --}}
<nav class="cr-lines ef-block" aria-label="Linea di business">
    @foreach (['' => 'Tutti'] + \App\Support\DealerFilters::lines() as $key => $label)<a class="cr-line" href="{{ $url($key) }}" @if ((string) $current === (string) $key) aria-current="true" @endif>{{ $label }} <b>{{ $lineCounts[$key] }}</b></a>@endforeach
</nav>
