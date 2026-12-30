{{-- Scheda di un materiale: anteprima, etichette, titolo e pulsanti grandi (comodi anche da telefono). Variabili: $r, $hideKind (facoltativa, nelle sezioni già divise per tipo). --}}
@php
    $preview = $r->previewUrl();
    $openUrl = $r->isFile() && $r->opensInBrowser() ? route('materials.download', [$r, 'apri' => 1]) : null;
@endphp
<article class="ef-mat">
    <a class="ef-mat__preview ef-mat__preview--{{ $r->formatTone() }} @if ($r->isPdf() && $preview) has-pdf-preview @endif" @if ($r->needsPdfPreview() && $r->file_size <= 5242880) data-pdf-preview="{{ $r->pdfSourceUrl() }}" @endif href="{{ $openUrl ?? route('materials.download', $r) }}" @if ($openUrl || ! $r->isFile()) target="_blank" rel="noopener" @endif aria-label="Apri {{ $r->title }}">
        @if ($preview)
            <img src="{{ $preview }}" alt="" loading="lazy" @if ($r->isPdf()) class="is-pdf" @endif onerror="this.remove()">
            @if ($r->youtubeId() || $r->formatLabel() === 'Video')<span class="ef-mat__play" aria-hidden="true">▶</span>@endif
        @else
            <span class="ef-mat__format">{{ $r->formatLabel() }}</span>
        @endif
        @if ($r->isNew())<span class="ef-mat__new">Nuovo</span>@endif
    </a>
    <div class="ef-mat__body">
        <div class="ef-mat__tags">
            @unless ($hideKind ?? false)<span class="ef-badge">{{ $r->kindLabel() }}</span>@endunless
            @if ($r->operatorLabel())<span class="ef-badge ef-badge--op">{{ $r->operatorLabel() }}</span>@endif
            @if ($r->featured)<span class="ef-badge ef-badge--warn">In evidenza</span>@endif
        </div>
        <h3 class="ef-mat__title">{{ $r->title }}</h3>
        @if ($r->description)<p class="ef-mat__desc">{{ $r->description }}</p>@endif
        <div class="ef-mat__meta">{{ $r->formatLabel() }}@if ($r->sizeLabel()) · {{ $r->sizeLabel() }}@endif · {{ $r->created_at?->format('d/m/Y') }}</div>
        <div class="ef-mat__actions">
            @if ($r->isFile())
                <a class="ef-btn ef-btn--small" href="{{ route('materials.download', $r) }}">Scarica</a>
                @if ($openUrl)<a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ $openUrl }}" target="_blank" rel="noopener">Apri</a>@endif
            @else
                <a class="ef-btn ef-btn--small" href="{{ route('materials.download', $r) }}" target="_blank" rel="noopener">{{ $r->formatLabel() === 'Video' ? 'Guarda il video' : 'Apri il link' }}</a>
            @endif
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="button" data-share="{{ $r->href() }}" data-share-title="{{ $r->title }}" hidden>Condividi</button>
        </div>
    </div>
</article>
