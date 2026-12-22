{{-- Collegamenti a Sharers. Il dealer con lo store lo gestisce da qui; chi non lo ha vede solo il link a sharers.it (lo segna il back office in Rete).
     Agente, capoarea e back office vedono quali dealer sotto di loro hanno lo store. --}}
@php
    $sharersUser = auth()->user();
    $isDealer = $sharersUser->role === 'dealer';
    $hasStore = $isDealer && $sharersUser->dealer?->has_sharers_store;
    $dealersInView = $isDealer ? null : \App\Models\Dealer::query()->visibleTo($sharersUser);
@endphp
<div class="ef-block ef-card" id="sharers">
    <h2 class="ef-h2-small">Sharers</h2>
    @if ($hasStore)
        <p>Il tuo store online è attivo: prodotti, ordini e clienti si gestiscono dall'area amministrativa di Sharers.</p>
    @elseif ($isDealer)
        <p>Visita il sito di Sharers.</p>
    @else
        <p>Dealer con lo store online: <strong>{{ (clone $dealersInView)->where('has_sharers_store', true)->count() }}</strong> su {{ (clone $dealersInView)->count() }}.</p>
        @if (! $sharersUser->isBackOffice())
            @php($storeNames = (clone $dealersInView)->where('has_sharers_store', true)->orderBy('business_name')->pluck('business_name'))
            @if ($storeNames->isNotEmpty())<p class="ef-muted">{{ $storeNames->implode(' · ') }}</p>@endif
        @endif
    @endif
    <div class="ef-actions">
        @if ($hasStore)
            <a class="ef-btn" href="{{ config('effepi.links.sharers_admin') }}" target="_blank" rel="noopener">Gestisci il tuo store</a>
        @elseif (! $isDealer)
            @if ($sharersUser->isBackOffice())<a class="ef-btn" href="{{ route('manager.network', 'dealer') }}">Segna chi ha lo store</a>@endif
            <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.sharers_admin') }}" target="_blank" rel="noopener">Area gestione store</a>
        @endif
        <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.sharers') }}" target="_blank" rel="noopener">Vai su sharers.it</a>
    </div>
</div>
