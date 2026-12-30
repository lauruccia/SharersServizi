@extends('layouts.base')
@section('theme', 'cr-theme cr-theme--public')

{{-- Sito pubblico, impostazione "Executive navy" (30/12/2026) con i colori approvati del sito. --}}
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/sito-pubblico.css') }}?v={{ filemtime(public_path('css/sito-pubblico.css')) }}">
@endpush

@section('body')
<header class="ef-header">
    <div class="ef-header__in">
        <a class="ef-logo" href="{{ route('home') }}"><img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia, Master Dealer Centro Sud Italia" width="427" height="261"></a>
        <nav class="ef-nav ef-nav--links" id="ef-menu" aria-label="Menu principale">
            <a class="ef-nav__opt" href="{{ route('home') }}#territorio">La rete</a>
            <a class="ef-nav__opt" href="{{ route('home') }}#per-i-negozi">Servizi</a>
            <a class="ef-nav__opt" href="{{ route('home') }}#chi-siamo">Chi siamo</a>
            <a class="ef-nav__opt" href="{{ route('home') }}#diventa-agente">Diventa agente</a>
            <a class="ef-nav__opt" href="{{ route('home') }}#domande">FAQ</a>
            <a class="ef-nav__opt" href="{{ route('home') }}#contatti">Contatti</a>
            @auth
                <a href="{{ route(auth()->user()->homeRoute()) }}">Area riservata</a>
            @else
                <a href="{{ route('login') }}">Area riservata</a>
            @endauth
        </nav>
        <a class="ef-btn ef-btn--small ef-header__cta" href="{{ route('appointments.index') }}">Prenota una call</a>
        <button class="ef-burger" type="button" aria-expanded="false" aria-controls="ef-menu" aria-label="Apri il menu"><span></span><span></span><span></span></button>
    </div>
</header>
<main>@yield('content')</main>
@include('partials.footer-public')
@endsection
