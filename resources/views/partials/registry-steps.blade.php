{{-- Stato dell'attivazione del dealer: accesso → anagrafica dall'agente → verifica del back office → può ordinare. Variabile: $dealer. --}}
@php
    $state = $dealer->registryState();
    $current = ['da_completare' => 1, 'in_verifica' => 2, 'completa' => 3][$state];
    $steps = ['Accesso al portale', 'Anagrafica (la compila il tuo agente)', 'Verifica del back office', 'Puoi ordinare'];
@endphp
<div class="ef-card ef-steps-card">
    <h3>Attivazione del tuo negozio</h3>
    <ol class="ef-steps">
        @foreach ($steps as $i => $label)
            <li class="@if ($i < $current) is-done @elseif ($i === $current) is-now @endif">{{ $label }}</li>
        @endforeach
    </ol>
    <p class="ef-muted" style="margin:10px 0 0">
        @if ($dealer->registryReturned())
            Il back office ha chiesto una correzione all'anagrafica: @if ($dealer->agent) il tuo agente ({{ $dealer->agent->user->name }}) la sistemerà e la invierà di nuovo. @else la sistemerà l'agente che ti verrà assegnato. @endif
        @elseif ($state === 'da_completare')
            Potrai ordinare appena la tua anagrafica sarà completa:
            @if ($dealer->agent) i dati fiscali e i documenti li inserisce il tuo agente ({{ $dealer->agent->user->name }}).
            @else il back office ti assegnerà un agente che inserirà i dati fiscali e i documenti del negozio. @endif
        @else
            L'anagrafica è arrivata al back office: la verifica di solito richiede poco tempo.
        @endif
    </p>
</div>
