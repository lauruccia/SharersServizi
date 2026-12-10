@extends('layouts.auth')
@section('title', 'Sito in manutenzione')

@section('content')
<h1>Torniamo subito</h1>
<p>Stiamo facendo una manutenzione al portale. {{ $message ?: 'Riprova tra poco: ci vorrà poco.' }}</p>
<p class="ef-muted">Se sei del back office puoi <a class="ef-link" href="{{ route('login') }}">accedere qui</a>.</p>
@endsection
