@extends('layouts.base')
@section('theme', 'cr-theme cr-theme--auth')
@section('noindex', '1')

@section('body')
<main class="ef-section">
    <div class="ef-wrap ef-narrow">
        <a class="ef-logo" href="{{ route('home') }}"><img src="{{ asset('img/logo-effepi-telefonia.png') }}" alt="Effepi Telefonia" width="427" height="261" style="height:90px;margin-bottom:28px"></a>
        @include('partials.flash')
        @yield('content')
    </div>
</main>
@endsection
