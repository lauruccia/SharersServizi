{{-- Agente per i prodotti diversi da Optima. Variabili: $dealer (null = nuovo), $agents, $class. --}}
@php
    $choice = $dealer?->productsAgentChoice() ?? 'same';
@endphp
<select class="ef-input {{ $class }}" name="products_agent" aria-label="Agente per gli altri prodotti{{ $dealer ? ' di '.$dealer->business_name : '' }}">
    <option value="same">Altri prodotti: lo stesso</option>
    <option value="none" @selected($choice === 'none')>Altri prodotti: nessuno (Effepi)</option>
    @foreach ($agents as $a)<option value="{{ $a->id }}" @selected($choice === (string) $a->id)>Altri prodotti: {{ $a->user->name }}</option>@endforeach
</select>
