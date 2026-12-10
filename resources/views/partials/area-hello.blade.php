{{-- Saluto in testa alle aree riservate. Variabili: $name, $updatedAt (ultimo import), $note (facoltativa). --}}
@php
    $h = (int) now()->format('G');
    $hello = $h < 13 ? 'Buongiorno' : ($h < 18 ? 'Buon pomeriggio' : 'Buonasera');
@endphp
<div class="ef-hello">
    <h1>{{ $hello }}, {{ $name }}</h1>
    <p class="ef-muted">
        @if ($updatedAt)
            Dati aggiornati al {{ $updatedAt->format('d/m/Y') }} alle {{ $updatedAt->format('H:i') }}.
        @else
            I dati di produzione compariranno dopo il primo caricamento del back office.
        @endif
        @isset($note) {{ $note }} @endisset
    </p>
</div>
