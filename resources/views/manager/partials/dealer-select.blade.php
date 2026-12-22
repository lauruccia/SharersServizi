{{-- Scelta di un dealer. Variabili: $id, $dealers, $style (facoltativo), $noOld (facoltativo: non riproporre la scelta precedente). --}}
<select class="ef-input" id="{{ $id }}" name="dealer_id" required aria-label="Dealer" @isset($style) style="{{ $style }}" @endisset>
    <option value="">Scegli il dealer</option>
    @foreach ($dealers as $d)<option value="{{ $d->id }}" @selected(empty($noOld) && (int) old('dealer_id') === $d->id)>{{ $d->business_name }}</option>@endforeach
</select>
