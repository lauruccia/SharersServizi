{{-- Dealer più vicini allo scaglione successivo nel mese. Riceve $closest (TierProgress::closest). --}}
<div class="ef-card ef-block cr-closest">
    <div class="ef-dash__head">
        <h3 style="margin:0">Vicini allo scaglione successivo</h3>
        <a class="ef-link" href="{{ route('progress.index', ['vicini' => 1]) }}">Tutti gli scaglioni →</a>
    </div>
    @if ($closest->isEmpty())
        <div class="ef-muted">Nessun dealer con pratiche nel mese e uno scaglione da raggiungere.</div>
    @else
        @foreach ($closest as $l)
            <div class="ef-order-line"><span><strong>{{ $l['dealer']->business_name }}</strong> · {{ $l['label'] }}: {{ $l['missing'] === 1 ? 'manca 1 pezzo' : 'mancano '.$l['missing'].' pezzi' }} per {{ number_format((float) $l['next'], 2, ',', '.') }} € a pezzo</span>
                <strong>{{ $l['extra'] ? '+'.\App\Services\ProductionReport::eur($l['extra']) : '' }}</strong></div>
        @endforeach
    @endif
</div>
