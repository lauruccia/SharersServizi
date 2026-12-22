{{-- Collegamenti a Sharers: il sito e l'area amministrativa dove i negozi gestiscono il loro store. --}}
<div class="ef-block ef-card" id="sharers">
    <h2 class="ef-h2-small">Sharers</h2>
    <p>{{ $text ?? 'Sharers è la piattaforma degli store online dei negozi.' }}</p>
    <div class="ef-actions">
        <a class="ef-btn" href="{{ config('effepi.links.sharers_admin') }}" target="_blank" rel="noopener">Gestisci gli store</a>
        <a class="ef-btn ef-btn--ghost" href="{{ config('effepi.links.sharers') }}" target="_blank" rel="noopener">Vai su sharers.it</a>
    </div>
</div>
