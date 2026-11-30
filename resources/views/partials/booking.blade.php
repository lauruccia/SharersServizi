{{-- Fine del modulo di prenotazione pubblico: calendario, privacy e invio. $bag = dealer | agent (errori) --}}
<fieldset class="ef-fieldset">
    <legend>Scegli giorno e ora della call</legend>
    <p class="ef-muted">Su Google Meet, circa 30 minuti. Disponibile lunedì, mercoledì e venerdì, dalle 14 alle 19.</p>
    @include('partials.calendar', ['bag' => $bag])
</fieldset>
<div class="ef-hp" aria-hidden="true">
    <label>Lascia vuoto questo campo <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
</div>
<label class="ef-check">
    <input type="checkbox" name="privacy" value="1" required>
    <span>Ho letto l'<a href="{{ route('privacy') }}" target="_blank" rel="noopener">informativa privacy</a> e acconsento a essere ricontattato.</span>
</label>
@error('privacy', $bag)<div class="ef-error">{{ $message }}</div>@enderror
<button class="ef-btn" type="submit">Prenota la call</button>
