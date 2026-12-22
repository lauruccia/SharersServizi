@if ($user && auth()->user()->canManageUser($user))
<details class="ef-details">
    <summary>Accesso</summary>
    @include('partials.user-action-forms', ['user' => $user])
</details>
@endif
