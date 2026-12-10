{{-- Quattro riquadri del mese con l'aggiunta di oggi. Variabili: $m (metrics mese), $t (metrics oggi, può essere null), $d (derived mese). --}}
@php
    $t = $t ?? null;
    $tiles = [
        ['SIM', $m['sim'] ?? 0, $t['sim'] ?? 0, ($m['sim_mnp'] ?? 0).' in portabilità'],
        ['Luce', $m['luce'] ?? 0, $t['luce'] ?? 0, null],
        ['Gas', $m['gas'] ?? 0, $t['gas'] ?? 0, null],
        ['Fibra', $m['fibra'] ?? 0, $t['fibra'] ?? 0, ($m['fibra_mnp'] ?? 0).' con portabilità'],
    ];
@endphp
<div class="ef-tiles">
    @foreach ($tiles as [$label, $month, $today, $sub])
        <div class="ef-tile">
            <div class="ef-label">{{ $label }}</div>
            <div class="ef-tile__num">{{ $month }}</div>
            <div class="ef-tile__sub">
                @if ($today > 0)<span class="ef-up">+{{ $today }} oggi</span>@else<span class="ef-muted">nessuna oggi</span>@endif
                @if ($sub)<br><span class="ef-muted">{{ $sub }}</span>@endif
            </div>
        </div>
    @endforeach
</div>
@if (($d['pending'] ?? 0) > 0)
    <p class="ef-muted" style="margin-top:8px">In lavorazione: {{ $d['pending'] }} {{ $d['pending'] === 1 ? 'contratto' : 'contratti' }} (si contano quando vengono attivati).</p>
@endif
