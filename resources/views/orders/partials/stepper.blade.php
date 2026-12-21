{{-- Campo quantità con − e + grandi (comodi col pollice). $name, $id, $value, $step, $max, $label --}}
<div class="ef-stepper">
    <button class="ef-stepper__btn" type="button" data-step="-{{ $step }}" aria-label="Togli {{ $step }}" aria-controls="{{ $id }}">−</button>
    <input class="ef-input ef-stepper__input" id="{{ $id }}" type="number" inputmode="numeric" pattern="[0-9]*" name="{{ $name }}"
           min="0" max="{{ $max }}" step="{{ $step }}" value="{{ $value ?: 0 }}" aria-label="{{ $label }}" data-calc {{ $attrs ?? '' }}>
    <button class="ef-stepper__btn" type="button" data-step="{{ $step }}" aria-label="Aggiungi {{ $step }}" aria-controls="{{ $id }}">+</button>
</div>
