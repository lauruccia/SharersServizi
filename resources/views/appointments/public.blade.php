@extends('layouts.public')
@section('title', 'Prenota una call')

@php
    $regions = config('effepi.regions');
    $role = old('profile') ?: (request('profilo') === 'agente' ? 'agent' : (request('profilo') === 'dealer' ? 'dealer' : ''));
    $bag = $role === 'agent' ? 'agent' : 'dealer';
    $err = $errors->getBag($bag);
@endphp

@section('content')
<section class="ef-section" id="registrati" style="padding-top:28px">
    <div class="ef-wrap">
        <h1 style="margin-bottom:.3em">Prenota la tua call</h1>
        <p class="ef-book__intro">Call di conoscenza su Google Meet, circa 30 minuti, con Roberto o Stefania in base alla tua regione. Sei già registrato? <a class="ef-link" href="{{ route('login') }}">Accedi</a>.</p>

        <form class="ef-card ef-book" method="post" action="{{ route('registration.book') }}" data-role-form style="margin-top:14px">
            @csrf
            @if ($errors->getBag($bag)->any())<div class="ef-alert ef-alert--error ef-book__alert" role="alert">Controlla i campi segnalati qui sotto.</div>@endif

            <div class="ef-book__fields">
            <div class="ef-field">
                <label for="book-profile">Sono un</label>
                <select class="ef-input" id="book-profile" name="profile" required data-role-select>
                    <option value="">Seleziona</option>
                    <option value="dealer" @selected($role === 'dealer')>Dealer (ho un negozio o un'attività)</option>
                    <option value="agent" @selected($role === 'agent')>Agente (conosco i negozi della mia zona)</option>
                </select>
                @if ($err->has('profile'))<div class="ef-error">{{ $err->first('profile') }}</div>@endif
            </div>

            <div class="ef-field" data-role-only="dealer">
                <label for="book-business_name">Nome del negozio o ragione sociale</label>
                <input class="ef-input" id="book-business_name" type="text" name="business_name" value="{{ old('business_name') }}" autocomplete="organization" required>
                @if ($err->has('business_name'))<div class="ef-error">{{ $err->first('business_name') }}</div>@endif
            </div>
            @foreach ([['name', 'Nome e cognome', 'text', 'name'], ['phone', 'Telefono', 'tel', 'tel'], ['email', 'Email', 'email', 'email']] as [$name, $label, $type, $auto])
                <div class="ef-field">
                    <label for="book-{{ $name }}">{{ $label }}</label>
                    <input class="ef-input" id="book-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name) }}" autocomplete="{{ $auto }}" required>
                    @if ($err->has($name))<div class="ef-error">{{ $err->first($name) }}</div>@endif
                </div>
            @endforeach
            <div class="ef-field">
                <label for="book-region">Regione</label>
                <select class="ef-input" id="book-region" name="region" required>
                    <option value="">Seleziona</option>
                    @foreach ($regions as $region)<option @selected(old('region') === $region)>{{ $region }}</option>@endforeach
                </select>
                @if ($err->has('region'))<div class="ef-error">{{ $err->first('region') }}</div>@endif
            </div>

            <div class="ef-field" data-role-only="dealer">
                <label for="book-activity">Tipo di attività <span class="ef-muted">(facoltativo)</span></label>
                <select class="ef-input" id="book-activity" name="activity_type">
                    <option value="">Seleziona</option>
                    @foreach (config('effepi.activity_types') as $type)<option @selected(old('activity_type') === $type)>{{ $type }}</option>@endforeach
                </select>
            </div>
            <div class="ef-field" data-role-only="dealer">
                <label for="book-municipality">Comune del negozio <span class="ef-muted">(facoltativo)</span></label>
                <input class="ef-input" id="book-municipality" type="text" name="municipality" value="{{ old('municipality') }}">
            </div>
            <div class="ef-field" data-role-only="agent">
                <label for="book-zones">Province o zone che conosci meglio <span class="ef-muted">(facoltativo)</span></label>
                <input class="ef-input" id="book-zones" type="text" name="zones" value="{{ old('zones') }}">
            </div>
            <div class="ef-field" data-role-only="agent">
                <label for="book-experience">La tua esperienza <span class="ef-muted">(facoltativo)</span></label>
                <textarea class="ef-input" id="book-experience" name="experience" placeholder="Settori, aziende e rapporti con i negozi">{{ old('experience') }}</textarea>
            </div>

            </div>

            <div class="ef-book__cal">
                @include('partials.booking', ['bag' => $bag])
                <p class="ef-muted" style="margin:14px 0 0;font-size:.85rem">Dopo la call valuteremo la collaborazione: in caso di esito positivo riceverai via email le credenziali per accedere all'area riservata.</p>
            </div>
        </form>
    </div>
</section>
@endsection
