@if ($user && auth()->user()->canManageUser($user))
<details class="ef-details">
    <summary>Accesso</summary>
    @if (auth()->user()->canImpersonate($user) && ! session('impersonator_id'))
    <form method="post" action="{{ route('manager.impersonate.start', $user) }}" style="margin-bottom:8px">@csrf
        <button class="ef-btn ef-btn--small" type="submit">Accedi come {{ $user->name }}</button>
    </form>
    @endif
    <form method="post" action="{{ route('manager.network.password', $user) }}" style="margin-bottom:8px" data-confirm="Inviare una nuova password provvisoria a {{ $user->name }}? Quella attuale smetterà di funzionare.">@csrf
        <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Invia nuova password provvisoria</button>
    </form>
    <form method="post" action="{{ route('manager.network.toggle', $user) }}" data-confirm="{{ $user->active ? 'Sospendere l\'accesso di '.$user->name.'? Non potrà più entrare finché non lo riattivi.' : 'Riattivare l\'accesso di '.$user->name.'?' }}">@csrf
        <button class="ef-btn ef-btn--small ef-btn--danger" type="submit">{{ $user->active ? 'Sospendi accesso' : 'Riattiva accesso' }}</button>
    </form>
</details>
@endif
