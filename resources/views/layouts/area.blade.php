@extends('layouts.base')
@section('noindex', '1')

@section('body')
<header class="ef-header ef-header--area">
    <div class="ef-header__in @yield('wrap', 'ef-wrap--full')">
        <a class="ef-logo" href="{{ route(auth()->user()->homeRoute()) }}"><img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia" width="427" height="261"></a>
        <nav class="ef-nav ef-nav--links ef-nav--area" id="ef-menu" aria-label="Menu area riservata">
            @hasSection('nav') @yield('nav') @else @include('partials.role-nav') @endif
            <span class="ef-nav__user">
                <span class="ef-muted">{{ auth()->user()->name }}</span>
                <form class="ef-inline-form" method="post" action="{{ route('logout') }}">@csrf
                    <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Esci</button>
                </form>
            </span>
        </nav>
        <button class="ef-burger" type="button" aria-expanded="false" aria-controls="ef-menu" aria-label="Apri il menu"><span></span><span></span><span></span></button>
    </div>
</header>
<main class="ef-area @unless (auth()->user()->isBackOffice()) ef-area--bottomnav @endunless">
    <div class="ef-wrap @yield('wrap', 'ef-wrap--full')">
        @include('partials.flash')
        @yield('content')
    </div>
</main>
@unless (auth()->user()->isBackOffice())
    @include('partials.bottom-nav')
@endunless
@include('partials.footer')
@endsection
