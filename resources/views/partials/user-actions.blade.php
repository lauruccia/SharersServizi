@if ($user && auth()->user()->canManageUser($user))
<details class="ef-details">
    <summary>Accesso</summary>
    @if (auth()->user()->canImpersonate($user) && ! session('impersonator_id'))
    <form method="post" action="{{ route('manager.impersonate.start', $user) }}" style="margin-bottom:8px">@csrf
        <button class="ef-btn ef-btn--small" type="submit">Accedi come {{ $user->name }}</button>
    </form>
    @endif
    <form method="post" action="{{ route('manager.network.password', $user) }}" style="margin-bottom:8px">@csrf
        <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Invia nuova password provvisoria</button>
    </form>
    <form method="post" action="{{ route('manager.network.toggle', $user) }}">@csrf
        <button class="ef-btn ef-btn--small ef-btn--danger" type="submit">{{ $user->active ? 'Sospendi accesso' : 'Riattiva accesso' }}</button>
    </form>
</details>
@endif
