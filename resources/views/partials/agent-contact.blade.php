{{-- Contatti di un agente per il suo dealer. Variabili: $agent (con user), $role (facoltativo, es. "per Optima"). --}}
@php
    $digits = \App\Support\Links::phoneDigits($agent->phone);
@endphp
<div class="ef-agent">
    <strong>{{ $agent->user->name }}</strong>@isset($role) <span class="ef-muted">{{ $role }}</span>@endisset
    <span class="ef-agent__links">
        @if ($digits)
            <a class="ef-link" href="tel:+{{ $digits }}">Chiama {{ $agent->phone }}</a>
            <a class="ef-link" href="https://wa.me/{{ $digits }}" target="_blank" rel="noopener">WhatsApp</a>
        @endif
        <a class="ef-link" href="mailto:{{ $agent->user->email }}">{{ $agent->user->email }}</a>
    </span>
</div>
