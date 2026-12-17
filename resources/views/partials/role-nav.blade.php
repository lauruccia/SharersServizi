@php($u = auth()->user())
@if ($u->isBackOffice())
    @include('partials.manager-nav')
@else
    @php($home = $u->homeRoute())
    <a href="{{ route($home) }}" @if (request()->routeIs($home)) aria-current="page" @endif>Home</a>
    <a href="{{ route('orders.index') }}" @if (request()->routeIs('orders.*')) aria-current="page" @endif>Ordini</a>
    <a href="{{ route('production.index') }}" @if (request()->routeIs('production.*')) aria-current="page" @endif>Produzione</a>
    <a href="{{ route('progress.index') }}" @if (request()->routeIs('progress.*')) aria-current="page" @endif>Scaglioni</a>
    <a href="{{ route('contests.index') }}" @if (request()->routeIs('contests.*')) aria-current="page" @endif>Gare</a>
    <a href="{{ route('materials.index') }}" @if (request()->routeIs('materials.*')) aria-current="page" @endif>Materiali</a>
    <a href="{{ route('billing-invites.index') }}" @if (request()->routeIs('billing-invites.*')) aria-current="page" @endif>Inviti a fatturare</a>
    @if (in_array($u->role, ['dealer', 'agent'], true))
        <a href="{{ route('tickets.index') }}" @if (request()->routeIs('tickets.*')) aria-current="page" @endif>Assistenza</a>
    @endif
    <a href="{{ route('appointments.index') }}" @if (request()->routeIs('appointments.*')) aria-current="page" @endif>Prenota una call</a>
@endif
