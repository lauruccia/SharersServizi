@if (session('impersonator_id') && auth()->check())
<div class="ef-banner" role="status">
    <div class="ef-banner__in">
        <span>Stai operando come <b>{{ auth()->user()->name }}</b> ({{ auth()->user()->roleLabel() }}). Le azioni risultano a suo nome e restano tracciate a nome tuo.</span>
        <form class="ef-inline-form" method="post" action="{{ route('impersonate.stop') }}">@csrf
            <button class="ef-btn ef-btn--small" type="submit">Torna al tuo account</button>
        </form>
    </div>
</div>
@endif
