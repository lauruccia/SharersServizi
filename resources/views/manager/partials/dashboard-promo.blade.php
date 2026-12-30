<p class="ef-muted">Le promo dedicate sui prodotti del sito, con il conto alla rovescia.</p>
@if ($promos->isEmpty())
    <div class="ef-empty">Nessuna promo in corso. <a class="ef-link" href="{{ route('manager.promos') }}">Crea una promo</a>.</div>
@else
<div class="ef-cols3 ef-block">
    @foreach ($promos->take(9) as $p)
        <a class="ef-card ef-card--link" href="{{ route('manager.promos') }}">
            <h3>{{ $p->name }} @if ($p->audience)<span class="ef-badge ef-badge--warn">Riservata</span>@endif</h3>
            <p class="ef-kpi">{{ number_format($p->price, 2, ',', '.') }} €</p>
            <div class="ef-muted">scade il {{ $p->ends_at->format('d/m/Y H:i') }}</div>
            <span class="ef-go">Gestisci la promo</span>
        </a>
    @endforeach
</div>
@endif
<p class="ef-block"><a class="ef-link" href="{{ route('manager.promos') }}">{{ $promos->count() > 9 ? 'Vedi tutte le '.$promos->count().' promo in corso' : 'Gestisci le Promo Dedicate' }} →</a></p>
