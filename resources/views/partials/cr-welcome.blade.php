{{-- Testata di benvenuto delle aree (stile Control Room). Variabili: $eyebrow, $name, $updatedAt (ultimo import, può essere null),
     $note (facoltativa), $actions (facoltativa: elenco di [etichetta, url, 'ghost'|null, esterno true/false]). --}}
@php
    $h = (int) now()->format('G');
    $hello = $h < 13 ? 'Buongiorno' : ($h < 18 ? 'Buon pomeriggio' : 'Buonasera');
@endphp
<div class="cr-welcome">
    <div>
        <div class="cr-eyebrow">{{ $eyebrow }}</div>
        <h1>{{ $hello }}, {{ $name }}</h1>
        <p>
            @if ($updatedAt)
                Dati aggiornati al {{ $updatedAt->format('d/m/Y') }} alle {{ $updatedAt->format('H:i') }} · {{ now()->translatedFormat('F Y') }}.
            @else
                I dati di produzione compariranno dopo il primo caricamento del back office.
            @endif
            @isset($note) {{ $note }} @endisset
        </p>
    </div>
    @if (! empty($actions))
        <div class="cr-welcome__actions">
            @foreach ($actions as [$label, $url, $style, $external])
                <a class="ef-btn @if ($style === 'ghost') ef-btn--ghost @endif" href="{{ $url }}" @if ($external) target="_blank" rel="noopener" @endif>{{ $label }}</a>
            @endforeach
        </div>
    @endif
</div>
