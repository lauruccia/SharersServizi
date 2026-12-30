{{-- Filtro veloce nel browser per le tabelle già tutte nella pagina: compare solo da 'min' righe in su. --}}
@if (($count ?? 0) >= ($min ?? 10))
<div class="ef-quickfilter" data-quick-filter="{{ $target }}" @isset($rows) data-qf-rows="{{ $rows }}" @endisset>
    <input type="search" class="ef-input" placeholder="{{ $placeholder ?? 'Cerca nell\'elenco' }}" aria-label="{{ $placeholder ?? 'Cerca nell\'elenco' }}">
    <span class="ef-muted" data-qf-count>{{ $count }} {{ $what ?? 'righe' }}</span>
</div>
<p class="ef-empty ef-quickfilter__none" data-qf-none="{{ $target }}">Nessun risultato per questa ricerca.</p>
@endif
