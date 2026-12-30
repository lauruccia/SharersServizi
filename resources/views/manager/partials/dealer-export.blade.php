{{-- Esportazione delle anagrafiche dalla pagina Anagrafiche: stessi filtri della pagina Rete. Variabile: $filterOptions. --}}
<form class="ef-card ef-block" method="get" action="{{ route('manager.network.export') }}">
    <h3 style="margin-top:0">Esporta le anagrafiche</h3>
    <p class="ef-muted">Scegli linea di business, agente e territorio: il file contiene tutti i dati dei dealer, ordinati per agente e territorio.</p>
    <div class="cr-filters">
        <div class="ef-field"><label for="f-line">Linea di business</label><select class="ef-input" id="f-line" name="linea">
            <option value="">Tutte</option>
            @foreach (\App\Support\DealerFilters::lines() as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select></div>
        @include('manager.partials.dealer-filter-selects', ['options' => $filterOptions, 'filters' => null])
        <div class="ef-actions">
            <button class="ef-btn" type="submit">Excel</button>
            <button class="ef-btn ef-btn--ghost" type="submit" name="formato" value="csv">CSV</button>
        </div>
    </div>
</form>
