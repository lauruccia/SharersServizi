{{-- Agente e territorio dei dealer. Variabili: $options (DealerFilters::options), $filters (null = nessuna scelta), $compact (senza etichette sopra: il menu dice da solo cosa filtra). --}}
@php($compact = $compact ?? false)
@php($none = \App\Support\DealerFilters::NONE)
<div class="ef-field">@unless ($compact)<label for="f-agent">Agente</label>@endunless<select class="ef-input" id="f-agent" @if ($compact) aria-label="Agente" @endif name="agente">
    <option value="">{{ $compact ? 'Tutti gli agenti' : 'Tutti' }}</option>
    @foreach ($options['agents'] as $id => $name)<option value="{{ $id }}" @selected($filters?->agent === (string) $id)>{{ $name }}</option>@endforeach
    <option value="{{ $none }}" @selected($filters?->agent === $none)>Senza agente</option>
</select></div>
<div class="ef-field">@unless ($compact)<label for="f-region">Regione</label>@endunless<select class="ef-input" id="f-region" @if ($compact) aria-label="Regione" @endif name="regione">
    <option value="">{{ $compact ? 'Tutte le regioni' : 'Tutte' }}</option>
    @foreach ($options['regions'] as $name)<option value="{{ $name }}" @selected($filters?->region === $name)>{{ $name }}</option>@endforeach
    <option value="{{ $none }}" @selected($filters?->region === $none)>Da indicare</option>
</select></div>
<div class="ef-field">@unless ($compact)<label for="f-area">Area</label>@endunless<select class="ef-input" id="f-area" @if ($compact) aria-label="Area" @endif name="area">
    <option value="">{{ $compact ? 'Tutte le aree' : 'Tutte' }}</option>
    @foreach ($options['areas'] as $id => $name)<option value="{{ $id }}" @selected($filters?->area === (string) $id)>{{ $name }}</option>@endforeach
    <option value="{{ $none }}" @selected($filters?->area === $none)>Senza area</option>
</select></div>
