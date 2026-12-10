@if ($paginator->hasPages())
<nav class="ef-actions ef-block" role="navigation" aria-label="Pagine">
    @if ($paginator->onFirstPage())
        <span class="ef-muted">‹ Precedente</span>
    @else
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Precedente</a>
    @endif
    <span class="ef-muted">Pagina {{ $paginator->currentPage() }} di {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())
        <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ $paginator->nextPageUrl() }}" rel="next">Successiva ›</a>
    @else
        <span class="ef-muted">Successiva ›</span>
    @endif
</nav>
@endif
