{{-- Un prezzo da modificare. $key come in OrderPrices::FIELDS; con $label ha l'etichetta sopra, con $aria sta in una tabella. --}}
@php
    $field = str_replace('.', '__', $key);
@endphp
@isset($label)<div class="ef-field"><label for="{{ $field }}">{{ $label }} <span class="ef-muted">({{ $unit }})</span></label>@endisset
<input class="ef-input{{ isset($label) ? '' : ' ef-input--num' }}" id="{{ $field }}" type="text" inputmode="{{ ($int ?? false) ? 'numeric' : 'decimal' }}" name="{{ $field }}" value="{{ $val($key) }}" autocomplete="off" required @isset($aria) aria-label="{{ $aria }}" @endisset>
@isset($label)</div>@endisset
