{{-- Mappa animata della rete: Effepi (Lazio) invia segnali alle regioni, le regioni si accendono a turno. --}}
@php
    // Coordinate in pixel sulla mappa di 520 x 579 (mappa-rete.png è la stessa sagoma al doppio della misura).
    $spots = [
        'Umbria' => [180, 140], 'Marche' => [292, 168], 'Abruzzo' => [362, 252], 'Molise' => [402, 288],
        'Puglia' => [458, 316], 'Basilicata' => [397, 352], 'Calabria' => [396, 418], 'Sicilia' => [296, 462],
        'Sardegna' => [76, 312],
    ];
    $hub = [228, 216]; // Lazio: la sede Effepi
    $pins = collect($spots)->filter(fn ($_, $name) => in_array($name, $regions, true));
    $pct = fn (int $v, int $max) => round($v / $max * 100, 2).'%';
@endphp
<div class="en-map">
    <div class="ef-map" data-map>
        <img src="{{ asset('img/mappa-rete.png') }}" alt="Mappa dell'Italia con le regioni del Centro Sud" width="520" height="579" loading="lazy">
        <svg class="ef-map__lines" viewBox="0 0 520 579" aria-hidden="true" focusable="false">
            @foreach ($pins as $name => [$x, $y])
                <line x1="{{ $hub[0] }}" y1="{{ $hub[1] }}" x2="{{ $x }}" y2="{{ $y }}"/>
            @endforeach
        </svg>
        @foreach ($pins as $name => [$x, $y])
            <span class="ef-pin" data-pin style="--x:{{ $pct($x, 520) }};--y:{{ $pct($y, 579) }};--d:{{ 0.9 + $loop->index * 0.18 }}s" aria-hidden="true"><b>{{ $name }}</b></span>
        @endforeach
        @if (in_array('Lazio', $regions, true))
            <span class="ef-pin ef-pin--hub" style="--x:{{ $pct($hub[0], 520) }};--y:{{ $pct($hub[1], 579) }};--d:.5s" aria-hidden="true"><b>Effepi · Lazio</b></span>
        @endif
    </div>
</div>
