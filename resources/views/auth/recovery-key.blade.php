@extends('layouts.auth')
@section('title', 'Recupero accesso')

@section('content')
<h1>Recupero accesso</h1>
<p>Inserisci la chiave di recupero scritta nel file <code>.env</code> del portale (voce <code>RECOVERY_KEY</code>).</p>
<form method="post" action="{{ route('recovery.unlock') }}" autocomplete="off">
    @csrf
    <div class="ef-field">
        <label for="key">Chiave di recupero</label>
        <input class="ef-input" id="key" type="password" name="key" required autofocus>
    </div>
    <div class="ef-actions">
        <button class="ef-btn" type="submit">Continua</button>
        <a class="ef-link" href="{{ route('login') }}">Torna all'accesso</a>
    </div>
</form>
@endsection
