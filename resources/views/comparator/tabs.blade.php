{{-- Schede del comparatore: confronto, confronti salvati e, per il back office, i prezzi. --}}
<nav class="ef-tabs" aria-label="Comparatore bollette">
    <a class="ef-tab" href="{{ route('tools.comparatore') }}" @if (request()->routeIs('tools.comparatore')) aria-current="page" @endif>Nuovo confronto</a>
    <a class="ef-tab" href="{{ route('comparator.saved') }}" @if (request()->routeIs('comparator.*')) aria-current="page" @endif>Confronti salvati</a>
    @if (auth()->user()->isBackOffice())<a class="ef-tab" href="{{ route('manager.comparator') }}" @if (request()->routeIs('manager.comparator')) aria-current="page" @endif>PUN, PSV e tariffe</a>@endif
</nav>
