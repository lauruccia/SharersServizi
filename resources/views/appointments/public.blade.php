@extends('layouts.public')
@section('title', 'Prenota una call')

@php
    $regions = config('effepi.regions');
    $dealerActive = $errors->dealer->any();
    $agentActive = $errors->agent->any() || (! $dealerActive && request('profilo') === 'agente');
    $field = fn (string $bag, string $name) => ($bag === 'dealer' ? $dealerActive : $errors->agent->any()) ? old($name) : '';
@endphp

@section('content')
<section class="ef-section" id="registrati">
    <div class="ef-wrap">
        <h1>Prenota la tua call</h1>
        <p style="max-width:40em">Bastano pochi dati e un giorno: ti aspettiamo su Google Meet per una call di conoscenza di circa 30 minuti, con Roberto o Stefania in base alla tua regione. Dopo la call decidono loro come proseguire e ti mandano le credenziali di accesso.</p>
        <p class="ef-muted">Sei già registrato? <a class="ef-link" href="{{ route('login') }}">Accedi</a> per prenotare con i tuoi dati già compilati.</p>
        <div class="ef-regtabs" role="group" aria-label="Scegli il modulo">
            <button type="button" class="ef-regtab" data-regtab="dealer" aria-pressed="{{ $agentActive ? 'false' : 'true' }}">Sono un dealer</button>
            <button type="button" class="ef-regtab" data-regtab="agent" aria-pressed="{{ $agentActive ? 'true' : 'false' }}">Sono un agente</button>
        </div>
        <div class="ef-cols2 ef-regs" data-regs data-active="{{ $agentActive ? 'agent' : 'dealer' }}" style="margin-top:28px;align-items:start">

            <form class="ef-card" id="registrati-dealer" method="post" action="{{ route('registration.dealer') }}" data-booking="{{ route('videocall.slots') }}">
                @csrf
                <h3>Sono un dealer</h3>
                @if ($dealerActive)<div class="ef-alert ef-alert--error" role="alert">Controlla i campi segnalati qui sotto.</div>@endif
                @foreach ([['business_name', 'Nome del negozio o ragione sociale', 'text', 'organization'], ['name', 'Nome e cognome del referente', 'text', 'name'], ['phone', 'Telefono', 'tel', 'tel'], ['email', 'Email', 'email', 'email']] as [$name, $label, $type, $auto])
                    <div class="ef-field">
                        <label for="dealer-{{ $name }}">{{ $label }}</label>
                        <input class="ef-input" id="dealer-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $field('dealer', $name) }}" autocomplete="{{ $auto }}" required>
                        @error($name, 'dealer')<div class="ef-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <div class="ef-field">
                    <label for="dealer-region">Regione</label>
                    <select class="ef-input" id="dealer-region" name="region" required>
                        <option value="">Seleziona</option>
                        @foreach ($regions as $region)<option @selected($field('dealer', 'region') === $region)>{{ $region }}</option>@endforeach
                    </select>
                    @error('region', 'dealer')<div class="ef-error">{{ $message }}</div>@enderror
                </div>
                @include('partials.booking', ['bag' => 'dealer', 'active' => $dealerActive])
            </form>

            <form class="ef-card" id="registrati-agente" method="post" action="{{ route('registration.agent') }}" data-booking="{{ route('videocall.slots') }}">
                @csrf
                <h3>Sono un agente</h3>
                @if ($agentActive)<div class="ef-alert ef-alert--error" role="alert">Controlla i campi segnalati qui sotto.</div>@endif
                @foreach ([['name', 'Nome e cognome', 'text', 'name'], ['phone', 'Telefono', 'tel', 'tel'], ['email', 'Email', 'email', 'email']] as [$name, $label, $type, $auto])
                    <div class="ef-field">
                        <label for="agent-{{ $name }}">{{ $label }}</label>
                        <input class="ef-input" id="agent-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $field('agent', $name) }}" autocomplete="{{ $auto }}" required>
                        @error($name, 'agent')<div class="ef-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <div class="ef-field">
                    <label for="agent-region">Regione di interesse</label>
                    <select class="ef-input" id="agent-region" name="region" required>
                        <option value="">Seleziona</option>
                        @foreach ($regions as $region)<option @selected($field('agent', 'region') === $region)>{{ $region }}</option>@endforeach
                    </select>
                    @error('region', 'agent')<div class="ef-error">{{ $message }}</div>@enderror
                </div>
                @include('partials.booking', ['bag' => 'agent', 'active' => $agentActive])
            </form>
        </div>
    </div>
</section>
@endsection
