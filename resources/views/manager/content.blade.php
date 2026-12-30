@extends('layouts.area')
@section('title', 'Area manager: materiali e FAQ')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<h1>Materiali e FAQ</h1>
<p>Quello che pubblichi qui compare subito nella pagina <a class="ef-link" href="{{ route('materials.index') }}" target="_blank" rel="noopener">Materiali</a> di dealer, agenti e capoarea, e gli ultimi nelle loro home.</p>
<nav class="ef-tabs" aria-label="Sezioni">
    <a class="ef-tab" href="#materiali" aria-current="page">Materiali ({{ $stats['total'] }})</a>
    <a class="ef-tab" href="#faq">Domande frequenti ({{ $faqs->count() }})</a>
</nav>

@php($R = \App\Models\Resource::class)
<div class="ef-block ef-mat-admin" id="materiali">
    <details class="ef-card ef-mat-new" @if ($errors->any() || ! $stats['total']) open @endif>
    <summary><span class="ef-btn">+ Nuovo materiale</span></summary>
    <form method="post" action="{{ route('manager.content.resource.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="ef-field">
            <label for="kind">Tipo</label>
            <select class="ef-input" id="kind" name="kind" required>
                @foreach ($R::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', $kind) === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="ef-cols2" style="gap:12px">
            <div class="ef-field">
                <label for="operator">Operatore</label>
                <select class="ef-input" id="operator" name="operator">
                    <option value="">Generale Effepi</option>
                    @foreach ($R::OPERATORS as $key => $label)<option value="{{ $key }}" @selected(old('operator') === $key)>{{ $label }}@if (in_array($key, (array) config('effepi.hidden_services', []), true)) (nascosto)@endif</option>@endforeach
                </select>
            </div>
            <div class="ef-field">
                <label for="audience">Chi lo vede</label>
                <select class="ef-input" id="audience" name="audience">
                    @foreach ($R::AUDIENCES as $key => $label)<option value="{{ $key }}" @selected(old('audience', 'all') === $key)>{{ $label }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="ef-field">
            <label for="files">File</label>
            <input class="ef-input" id="files" type="file" name="files[]" multiple accept=".{{ implode(',.', $R::EXTENSIONS) }}">
            <div class="ef-muted">Puoi sceglierne anche più di uno insieme: ognuno diventa un materiale con il nome del file come titolo. PDF, Office, immagini, ZIP o MP4, fino a {{ intdiv(config('effepi.upload_max_kb'), 1024) }} MB l'uno.</div>
        </div>
        <div class="ef-field"><label for="url">Oppure un link (video YouTube, cartella Drive...)</label><input class="ef-input" id="url" type="url" name="url" value="{{ old('url') }}" maxlength="500" placeholder="https://"></div>
        <div class="ef-field"><label for="title">Titolo</label><input class="ef-input" id="title" type="text" name="title" value="{{ old('title') }}" maxlength="255"><div class="ef-muted">Obbligatorio per un solo file o per un link.</div></div>
        <div class="ef-field"><label for="description">Descrizione (facoltativa)</label><input class="ef-input" id="description" type="text" name="description" value="{{ old('description') }}" maxlength="500" placeholder="A cosa serve, quando usarlo"></div>
        <div class="ef-field"><label><input type="checkbox" name="featured" value="1" @checked(old('featured'))> In evidenza (in cima alla pagina e nelle home)</label></div>
        <button class="ef-btn" type="submit">Pubblica</button>
    </form>
    </details>

    <div style="margin-top:24px">
        <h3>Materiali pubblicati</h3>
        <p class="ef-muted">{{ $stats['total'] }} materiali · {{ $stats['hidden'] }} nascosti · {{ $stats['downloads'] }} download in tutto</p>
        <form class="ef-filter ef-filter--bare ef-mat-adminfilter" method="get" action="{{ route('manager.content') }}">
            <div class="ef-filter__field"><label for="fq">Cerca</label><input class="ef-input" id="fq" type="search" name="q" value="{{ $q }}" maxlength="100"></div>
            <div class="ef-filter__field">
                <label for="ftipo">Tipo</label>
                <select class="ef-input" id="ftipo" name="tipo"><option value="">Tutti</option>@foreach ($R::KINDS as $key => $label)<option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="ef-filter__field">
                <label for="fop">Operatore</label>
                <select class="ef-input" id="fop" name="operatore"><option value="">Tutti</option>@foreach ($R::OPERATORS as $key => $label)<option value="{{ $key }}" @selected($operator === $key)>{{ $label }}</option>@endforeach<option value="generali" @selected($operator === 'generali')>Generali Effepi</option></select>
            </div>
            <div class="ef-actions"><button class="ef-btn ef-btn--small" type="submit">Filtra</button>@if ($kind || $operator || $q !== '')<a class="ef-link" href="{{ route('manager.content') }}">Azzera</a>@endif</div>
        </form>

        @php($byKind = $resources->groupBy('kind')->sortBy(fn ($items, $k) => array_search($k, array_keys($R::KINDS), true) === false ? 99 : array_search($k, array_keys($R::KINDS), true)))
        @forelse ($byKind as $k => $items)
            <h4 style="margin-top:18px">{{ $R::KINDS[$k] ?? $k }}</h4>
            <ul class="ef-mat-rows">
                @foreach ($items as $r)
                    <li class="ef-mat-row @unless ($r->active) is-off @endunless">
                        <a class="ef-mat-row__thumb ef-mat__preview--{{ $r->formatTone() }} @if ($r->isPdf() && $r->preview_path) has-pdf-preview @endif" @if ($r->needsPdfPreview()) data-pdf-preview="{{ $r->pdfSourceUrl() }}" data-pdf-save="{{ route('manager.content.resource.preview', $r) }}" data-csrf="{{ csrf_token() }}" @endif href="{{ $r->href() }}" target="_blank" rel="noopener" aria-label="Apri {{ $r->title }}">
                            @if ($r->previewUrl())<img src="{{ $r->previewUrl() }}" alt="" loading="lazy" @if ($r->isPdf()) class="is-pdf" @endif onerror="this.remove()">@else<span>{{ $r->formatLabel() }}</span>@endif
                        </a>
                        <div class="ef-mat-row__main">
                            <strong>{{ $r->title }}</strong>
                            <div class="ef-mat__tags">
                                @if ($r->operatorLabel())<span class="ef-badge ef-badge--op">{{ $r->operatorLabel() }}</span>@endif
                                @if ($r->audience !== 'all')<span class="ef-badge">{{ $R::AUDIENCES[$r->audience] ?? $r->audience }}</span>@endif
                                @if ($r->featured)<span class="ef-badge ef-badge--warn">In evidenza</span>@endif
                                @unless ($r->active)<span class="ef-badge">nascosto</span>@endunless
                                @if ($r->operator && in_array($r->operator, (array) config('effepi.hidden_services', []), true))<span class="ef-badge">servizio non visibile</span>@endif
                            </div>
                            <div class="ef-muted">{{ $r->formatLabel() }}@if ($r->sizeLabel()) · {{ $r->sizeLabel() }}@endif · {{ $r->downloads }} {{ $r->downloads === 1 ? 'download' : 'download' }} · {{ $r->created_at?->format('d/m/Y') }}</div>
                            <details class="ef-mat-edit">
                                <summary class="ef-link">Modifica</summary>
                                <form method="post" action="{{ route('manager.content.resource.update', $r) }}" enctype="multipart/form-data">
                                    @csrf
                                    <div class="ef-field"><label>Titolo</label><input class="ef-input" type="text" name="title" value="{{ $r->title }}" maxlength="255" required></div>
                                    <div class="ef-field"><label>Descrizione</label><input class="ef-input" type="text" name="description" value="{{ $r->description }}" maxlength="500"></div>
                                    <div class="ef-cols3" style="gap:10px">
                                        <div class="ef-field"><label>Tipo</label><select class="ef-input" name="kind">@foreach ($R::KINDS as $key => $label)<option value="{{ $key }}" @selected($r->kind === $key)>{{ $label }}</option>@endforeach</select></div>
                                        <div class="ef-field"><label>Operatore</label><select class="ef-input" name="operator"><option value="">Generale Effepi</option>@foreach ($R::OPERATORS as $key => $label)<option value="{{ $key }}" @selected($r->operator === $key)>{{ $label }}</option>@endforeach</select></div>
                                        <div class="ef-field"><label>Chi lo vede</label><select class="ef-input" name="audience">@foreach ($R::AUDIENCES as $key => $label)<option value="{{ $key }}" @selected($r->audience === $key)>{{ $label }}</option>@endforeach</select></div>
                                    </div>
                                    @if ($r->isFile())
                                        <div class="ef-field"><label>Sostituisci il file (facoltativo)</label><input class="ef-input" type="file" name="file" accept=".{{ implode(',.', $R::EXTENSIONS) }}"><div class="ef-muted">Attuale: {{ $r->file_name ?: basename($r->file_path) }}</div></div>
                                    @else
                                        <div class="ef-field"><label>Link</label><input class="ef-input" type="url" name="url" value="{{ $r->url }}" maxlength="500" required></div>
                                    @endif
                                    <div class="ef-actions">
                                        <label><input type="checkbox" name="featured" value="1" @checked($r->featured)> In evidenza</label>
                                        <label><input type="checkbox" name="active" value="1" @checked($r->active)> Visibile</label>
                                    </div>
                                    <button class="ef-btn ef-btn--small" type="submit" style="margin-top:10px">Salva</button>
                                </form>
                            </details>
                        </div>
                        <div class="ef-mat-row__actions">
                            <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.move', $r) }}">@csrf<input type="hidden" name="dir" value="su"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" title="Sposta su" aria-label="Sposta su" @disabled($loop->first)>↑</button></form>
                            <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.move', $r) }}">@csrf<input type="hidden" name="dir" value="giu"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" title="Sposta giù" aria-label="Sposta giù" @disabled($loop->last)>↓</button></form>
                            <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.toggle', $r) }}">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">{{ $r->active ? 'Nascondi' : 'Mostra' }}</button></form>
                            <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.destroy', $r) }}" data-confirm="Eliminare il materiale? Il file viene cancellato.">@csrf<button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina</button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @empty
            <div class="ef-empty">{{ $stats['total'] ? 'Nessun materiale con questi filtri.' : 'Nessun materiale pubblicato.' }}</div>
        @endforelse
    </div>
</div>

<div class="ef-block" id="faq">
    <h2>Domande frequenti</h2>
    <p>L'assistente cerca la risposta in queste domande. Le parole chiave (separate da virgola) aiutano a trovarla anche con altri termini.</p>
    <form class="ef-card" method="post" action="{{ route('manager.content.faq.store') }}" style="max-width:760px;margin-bottom:20px">
        @csrf
        <h3>Nuova domanda</h3>
        <div class="ef-field"><label for="question">Domanda</label><input class="ef-input" id="question" type="text" name="question" maxlength="255" required></div>
        <div class="ef-field"><label for="answer">Risposta</label><textarea class="ef-input" id="answer" name="answer" maxlength="5000" required></textarea></div>
        <div class="ef-field"><label for="keywords">Parole chiave (facoltative)</label><input class="ef-input" id="keywords" type="text" name="keywords" maxlength="255" placeholder="bonifico, iban, pagamento"></div>
        <button class="ef-btn" type="submit">Aggiungi</button>
    </form>

    @foreach ($faqs as $faq)
        <details class="ef-faq">
            <summary>{{ $faq->question }} @unless ($faq->active)<span class="ef-badge">nascosta</span>@endunless</summary>
            <form method="post" action="{{ route('manager.content.faq.update', $faq) }}" style="margin-top:10px;max-width:760px">
                @csrf
                <div class="ef-field"><label>Domanda</label><input class="ef-input" type="text" name="question" value="{{ $faq->question }}" maxlength="255" required></div>
                <div class="ef-field"><label>Risposta</label><textarea class="ef-input" name="answer" maxlength="5000" required>{{ $faq->answer }}</textarea></div>
                <div class="ef-field"><label>Parole chiave</label><input class="ef-input" type="text" name="keywords" value="{{ $faq->keywords }}" maxlength="255"></div>
                <div class="ef-field"><label><input type="checkbox" name="active" value="1" @checked($faq->active)> Visibile</label></div>
                <button class="ef-btn ef-btn--small" type="submit">Salva</button>
            </form>
            <form method="post" action="{{ route('manager.content.faq.destroy', $faq) }}" style="margin-top:8px" data-confirm="Eliminare la domanda?">@csrf<button class="ef-btn ef-btn--small ef-btn--danger" type="submit">Elimina</button></form>
        </details>
    @endforeach
</div>
@endsection
