{{-- Agente per tutto ciò che non è Optima: Sharers, SIM altri operatori, promo. Variabili: $dealer (null = nuovo), $agents, $class. --}}
@php
    $choice = $dealer?->productsAgentChoice() ?? 'same';
@endphp
<select class="ef-input {{ $class }}" name="products_agent" aria-label="Agente Sharers e altri operatori{{ $dealer ? ' di '.$dealer->business_name : '' }}">
    <option value="same">Lo stesso di Optima</option>
    <option value="none" @selected($choice === 'none')>Nessuno (Effepi)</option>
    @foreach ($agents as $a)<option value="{{ $a->id }}" @selected($choice === (string) $a->id)>{{ $a->user->name }}</option>@endforeach
</select>
