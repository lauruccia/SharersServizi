{{-- Card di una promo con conto alla rovescia. $promo, $orderUrl (facoltativo), slot = a chi è riservata --}}
<article class="ef-promo" data-ends-at="{{ $promo->ends_at->toIso8601String() }}">
    <div class="ef-promo__photo">
        @if ($promo->photoUrl())<img src="{{ $promo->photoUrl() }}" alt="{{ $promo->name }}" loading="lazy">@else Foto prodotto @endif
    </div>
    <div class="ef-promo__timer"><small>Scade tra</small> <b class="ef-promo__clock" data-clock aria-live="off">--:--:--</b></div>
    @if ($promo->category)<span class="ef-muted ef-promo__cat">{{ $promo->category }}</span>@endif
    <p class="ef-promo__name">{{ $promo->name }}</p>
    @if ($promo->description)<p class="ef-promo__desc">{{ $promo->description }}</p>@endif
    {{ $slot ?? '' }}
    <p class="ef-promo__price">{{ number_format($promo->price, 2, ',', '.') }} €</p>
    @isset($orderUrl)<a class="ef-btn ef-btn--small" href="{{ $orderUrl }}">Ordina adesso</a>@endisset
</article>
