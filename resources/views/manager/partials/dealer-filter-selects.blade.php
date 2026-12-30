{{-- Agente e territorio dei dealer. Variabili: $options (DealerFilters::options), $filters (null = nessuna scelta). --}}
@php($none = \App\Support\DealerFilters::NONE)
<div class="ef-field"><label for="f-agent">Agente</label><select class="ef-input" id="f-agent" name="agente">
    <option value="">Tutti</option>
    @foreach ($options['agents'] as $id => $name)<option value="{{ $id }}" @selected($filters?->agent === (string) $id)>{{ $name }}</option>@endforeach
    <option value="{{ $none }}" @selected($filters?->agent === $none)>Senza agente</option>
</select></div>
<div class="ef-field"><label for="f-region">Regione</label><select class="ef-input" id="f-region" name="regione">
    <option value="">Tutte</option>
    @foreach ($options['regions'] as $name)<option value="{{ $name }}" @selected($filters?->region === $name)>{{ $name }}</option>@endforeach
    <option value="{{ $none }}" @selected($filters?->region === $none)>Da indicare</option>
</select></div>
<div class="ef-field"><label for="f-area">Area</label><select class="ef-input" id="f-area" name="area">
    <option value="">Tutte</option>
    @foreach ($options['areas'] as $id => $name)<option value="{{ $id }}" @selected($filters?->area === (string) $id)>{{ $name }}</option>@endforeach
    <option value="{{ $none }}" @selected($filters?->area === $none)>Senza area</option>
</select></div>
