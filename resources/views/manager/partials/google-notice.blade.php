{{-- Promemoria per Roberto e Stefania: senza Google collegato le call non finiscono sul calendario e non hanno il link Meet. Un clic porta direttamente alla pagina di Google. --}}
@if (auth()->user()->role === 'admin' && app(\App\Services\GoogleOAuth::class)->configured() && ! auth()->user()->googleAccount?->isUsable())
    <div class="ef-alert ef-alert--error" role="alert">
        Google Calendar non è collegato al tuo account: le nuove call non avranno il link Meet e non compariranno sul tuo calendario.
        <a class="ef-link" href="{{ route('manager.google.connect') }}">Collega Google</a>
    </div>
@endif
