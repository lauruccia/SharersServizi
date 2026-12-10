@extends('layouts.auth')
@section('title', 'Recupero accesso')

@section('content')
<h1>Recupero accesso</h1>

@if (session('recovered'))
    @php($r = session('recovered'))
    <div class="ef-alert" role="status">
        <strong>Nuova password provvisoria</strong> (si vede solo adesso: copiala).<br>
        Nome utente: <strong>{{ $r['username'] }}</strong> · Email: {{ $r['email'] }}<br>
        Password: <strong>{{ $r['password'] }}</strong><br>
        Al primo accesso il portale chiede di sceglierne una nuova.
    </div>
@endif

<p>Scegli l'account di cui hai perso la password. L'accesso torna attivo e la password provvisoria compare qui sopra.</p>
<div class="ef-table-wrap"><table class="ef-table">
    <thead><tr><th>Nome</th><th>Nome utente</th><th>Email</th><th>Ruolo</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    @forelse ($accounts as $a)
        <tr>
            <td>{{ $a->name }}</td><td>{{ $a->username }}</td><td>{{ $a->email }}</td>
            <td>{{ \App\Models\User::ROLE_LABELS[$a->role] ?? $a->role }}</td>
            <td>{{ $a->active ? 'Attivo' : 'Sospeso' }}</td>
            <td>
                <form method="post" action="{{ route('recovery.reset', $a) }}" onsubmit="return confirm('Generare una nuova password per {{ $a->username }}?')">@csrf
                    <button class="ef-btn ef-btn--small" type="submit">Nuova password</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="6">Nessun account admin trovato.</td></tr>
    @endforelse
    </tbody>
</table></div>

@unless ($hasSuperadmin)
<h2>Nessun superadmin attivo</h2>
<p>Creane uno (se il nome utente esiste già come admin viene promosso e ripristinato).</p>
<form method="post" action="{{ route('recovery.superadmin') }}">
    @csrf
    <div class="ef-field"><label for="name">Nome</label><input class="ef-input" id="name" name="name" value="{{ old('name', 'Laura') }}" required></div>
    <div class="ef-field"><label for="username">Nome utente</label><input class="ef-input" id="username" name="username" value="{{ old('username', 'laura') }}" required></div>
    <div class="ef-field"><label for="email">Email</label><input class="ef-input" id="email" type="email" name="email" value="{{ old('email') }}" required></div>
    <button class="ef-btn" type="submit">Crea superadmin</button>
</form>
@endunless

<div class="ef-alert" role="note">
    <strong>A lavoro finito</strong> togli la riga <code>RECOVERY_KEY</code> dal <code>.env</code>: la pagina torna invisibile.
</div>
<p><a class="ef-link" href="{{ route('login') }}">Vai all'accesso</a></p>
@endsection
