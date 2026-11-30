{{-- Calendario di prenotazione: giorni liberi del mese, poi gli orari del giorno scelto. Scrive meeting_date e meeting_time.
     Serve un campo name="region" nello stesso modulo. $bag = bag degli errori (null = predefinito). --}}
@php
    $calErrors = $errors->getBag($bag ?? 'default');
    $calMax = now()->addDays(config('effepi.videocall.max_days_ahead'))->toDateString();
@endphp
<div class="ef-cal" data-cal data-days-url="{{ route('videocall.days') }}" data-slots-url="{{ route('videocall.slots') }}" data-max="{{ $calMax }}">
    <input type="hidden" name="meeting_date" value="{{ old('meeting_date') }}">
    <input type="hidden" name="meeting_time" value="{{ old('meeting_time') }}" data-old-time="{{ old('meeting_time') }}">
    <div class="ef-cal__head">
        <button type="button" class="ef-cal__nav" data-cal-prev aria-label="Mese precedente">‹</button>
        <strong data-cal-title aria-live="polite"></strong>
        <button type="button" class="ef-cal__nav" data-cal-next aria-label="Mese successivo">›</button>
    </div>
    <div class="ef-cal__grid" data-cal-grid></div>
    <div class="ef-cal__slots" data-cal-slots></div>
    <div class="ef-muted" data-booking-hint aria-live="polite">Scegli prima la regione.</div>
    @if ($calErrors->has('meeting_date') || $calErrors->has('meeting_time'))
        <div class="ef-error">{{ $calErrors->first('meeting_time') ?: $calErrors->first('meeting_date') }}</div>
    @endif
</div>
