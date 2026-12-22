@extends('layouts.base')
@section('noindex', '1')
@section('theme', 'cr-theme cr-theme--area')

{{-- Aree riservate in stile "Control Room" (proposta 03 scelta dal cliente, 21/12/2026):
     menu a sinistra, testata con percorso e utente, contenuto su fondo blu notte.
     Sotto 1100px il menu laterale si apre dal pulsante a tre linee; su telefono resta la barra in basso. --}}
@php
    $u = auth()->user();
    $pageTitle = \Illuminate\Support\Str::ucfirst(trim(\Illuminate\Support\Str::after(html_entity_decode(trim($__env->yieldContent('title', 'Area riservata')), ENT_QUOTES), 'Area manager:')));
    $initials = collect(preg_split('/\s+/', trim($u->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp

@section('body')
<div class="cr-shell">
    <aside class="cr-side" id="ef-menu" aria-label="Menu area riservata">
        <a class="cr-brand" href="{{ route($u->homeRoute()) }}"><img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia" width="427" height="261"></a>
        <div class="cr-navlabel">{{ $u->isBackOffice() ? 'Area manager' : 'Il tuo spazio di lavoro' }}</div>
        <nav class="cr-nav">
            @hasSection('nav') @yield('nav') @else @include('partials.role-nav') @endif
            {{-- Il dealer vede la voce solo se ha lo store. --}}
            @unless (in_array('sharers', (array) config('effepi.hidden_services', []), true) || ($u->role === 'dealer' && ! $u->dealer?->has_sharers_store))
                <a href="{{ config('effepi.links.sharers_admin') }}" target="_blank" rel="noopener" title="Apre l'area amministrativa di Sharers in una nuova scheda">@include('partials.nav-icon', ['i' => 'globe'])<span>{{ $u->role === 'dealer' ? 'Il tuo store' : 'Store Sharers' }} ↗</span></a>
            @endunless
        </nav>
        <div class="cr-side__foot">
            Effepi Master · Centro Sud<br>
            Assistenza <a href="tel:+390773273136">0773 273136</a>
        </div>
    </aside>
    <div class="cr-scrim" data-menu-close hidden></div>

    <div class="cr-main">
        <header class="cr-top ef-header">
            <button class="ef-burger" type="button" aria-expanded="false" aria-controls="ef-menu" aria-label="Apri il menu"><span></span><span></span><span></span></button>
            <a class="cr-top__logo" href="{{ route($u->homeRoute()) }}"><img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia" width="427" height="261"></a>
            <div class="cr-crumb">Area riservata / <b>{{ $pageTitle !== '' ? $pageTitle : 'Panoramica' }}</b></div>
            <div class="cr-user">
                <span class="cr-avatar" aria-hidden="true">{{ $initials ?: '•' }}</span>
                <span class="cr-user__name">{{ $u->name }} <span>· {{ $u->roleLabel() }}</span></span>
                <form class="ef-inline-form" method="post" action="{{ route('logout') }}">@csrf
                    <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Esci</button>
                </form>
            </div>
        </header>
        <main class="ef-area @unless ($u->isBackOffice()) ef-area--bottomnav @endunless">
            <div class="ef-wrap @yield('wrap', 'ef-wrap--full')">
                @include('partials.flash')
                @yield('content')
            </div>
        </main>
        @include('partials.footer')
    </div>
</div>
@unless ($u->isBackOffice())
    @include('partials.bottom-nav')
@endunless
@endsection
