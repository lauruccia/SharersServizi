@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $t = $others['totals'];
@endphp
<p class="ef-muted">SIM Daily Telecom, Italia Power, E-mobile, Iliad e 1mobile ordinate dal portale dal {{ $from->format('d/m/Y') }}. Fatturato = prezzo al dealer (senza trasporto); costo e margine agente dal listino riservato.</p>
<div class="ef-cols4 ef-block">
    <div class="ef-card"><div class="ef-label">Fatturato dal 1° gennaio</div><p class="ef-kpi ef-kpi--good">{{ $eur($t['amount']) }}</p><div class="ef-muted">{{ $t['orders'] }} ordini</div></div>
    <div class="ef-card"><div class="ef-label">SIM vendute</div><p class="ef-kpi">{{ number_format($t['pieces'], 0, ',', '.') }}</p></div>
    <div class="ef-card"><div class="ef-label">Costo d'acquisto Effepi</div><p class="ef-kpi">{{ $eur($t['cost']) }}</p></div>
    <div class="ef-card"><div class="ef-label">Margine agenti</div><p class="ef-kpi">{{ $eur($t['agent_margin']) }}</p><div class="ef-muted">margine Effepi {{ $eur($t['amount'] - $t['cost'] - $t['agent_margin']) }}</div></div>
</div>
<p class="ef-block"><a class="ef-btn" href="{{ route('orders.create', 'sim') }}">Acquista adesso</a></p>

@foreach (['brands' => 'Per brand', 'dealers' => 'Per dealer', 'agents' => 'Per agente'] as $bucket => $title)
    <h3 class="ef-block">{{ $title }}</h3>
    @if (! $others[$bucket])
        <div class="ef-empty">Nessuna SIM altri operatori ordinata.</div>
    @else
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>{{ $bucket === 'brands' ? 'Brand' : ($bucket === 'dealers' ? 'Dealer' : 'Agente') }}</th><th>Pezzi</th><th>Fatturato</th><th>Costo Effepi</th><th>Margine agente</th></tr></thead>
        <tbody>
        @foreach ($others[$bucket] as $name => $r)
            <tr><td>{{ $name }}</td><td>{{ $r['pieces'] }}</td><td>{{ $eur($r['amount']) }}</td><td>{{ $eur($r['cost']) }}</td><td>{{ $eur($r['agent_margin']) }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
@endforeach
