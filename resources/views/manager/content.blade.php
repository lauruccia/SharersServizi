@extends('layouts.area')
@section('title', 'Area manager: materiali e FAQ')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
@php
    $R = \App\Models\Resource::class;
    $hiddenOps = (array) config('effepi.hidden_services', []);
    $keep = array_filter(['q' => $q, 'operatore' => $operator, 'stato' => $state, 'ordina' => $sort !== 'ordine' ? $sort : null]);
@endphp
<div class="cr-head">
    <h1>Materiali e FAQ</h1>
    <x-page-help>Quello che pubblichi qui compare subito nella pagina <a class="ef-link" href="{{ route('materials.index') }}" target="_blank" rel="noopener">Materiali</a> di dealer, agenti e capoarea, e gli ultimi nelle loro home.</x-page-help>
<nav class="ef-tabs" aria-label="Sezioni">
    <a class="ef-tab" href="{{ route('manager.content') }}" @if ($section === 'materiali') aria-current="page" @endif>Materiali ({{ $stats['total'] }})</a>
    <a class="ef-tab" href="{{ route('manager.content', ['sezione' => 'faq']) }}" @if ($section === 'faq') aria-current="page" @endif>Domande frequenti ({{ $faqs->count() }})</a>
</nav>
@if ($section === 'materiali')<div class="ef-actions cr-head__actions"><button class="ef-btn ef-btn--small" type="button" data-edit="mat-new" data-title="Nuovo materiale">+ Nuovo materiale</button></div>@endif
</div>

@if ($section === 'materiali')
<div class="ef-mat-admin" id="materiali">
    <div class="cr-listbar ef-mat-head">
        <p class="ef-muted" style="margin:0">{{ $stats['total'] }} materiali · {{ $stats['hidden'] }} nascosti · {{ $stats['downloads'] }} download in tutto</p>
    </div>

    {{-- Schede per tipo, con quanti materiali ci sono (con gli altri filtri applicati). --}}
    <nav class="ef-tabs ef-mat-kinds" aria-label="Tipo di materiale">
        <a class="ef-tab" href="{{ route('manager.content', $keep) }}" @unless ($kind) aria-current="page" @endunless>Tutti <span class="ef-mat-count">{{ $kindCounts->sum() }}</span></a>
        @foreach ($R::KINDS as $key => $label)
            <a class="ef-tab" href="{{ route('manager.content', $keep + ['tipo' => $key]) }}" @if ($kind === $key) aria-current="page" @endif>{{ $label }} <span class="ef-mat-count">{{ $kindCounts->get($key, 0) }}</span></a>
        @endforeach
    </nav>

    <form class="ef-filter ef-filter--bare ef-mat-adminfilter" method="get" action="{{ route('manager.content') }}">
        @if ($kind)<input type="hidden" name="tipo" value="{{ $kind }}">@endif
        <div class="ef-filter__field ef-mat-filter__q"><label for="fq">Cerca</label><input class="ef-input" id="fq" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Titolo, descrizione o nome del file"></div>
        <div class="ef-filter__field">
            <label for="fop">Operatore</label>
            <select class="ef-input" id="fop" name="operatore" onchange="this.form.submit()"><option value="">Tutti</option>@foreach ($R::OPERATORS as $key => $label)<option value="{{ $key }}" @selected($operator === $key)>{{ $label }}</option>@endforeach<option value="generali" @selected($operator === 'generali')>Generali Effepi</option></select>
        </div>
        <div class="ef-filter__field">
            <label for="fstato">Stato</label>
            <select class="ef-input" id="fstato" name="stato" onchange="this.form.submit()"><option value="">Tutti</option><option value="visibili" @selected($state === 'visibili')>Visibili</option><option value="nascosti" @selected($state === 'nascosti')>Nascosti</option></select>
        </div>
        <div class="ef-filter__field">
            <label for="fsort">Ordina per</label>
            <select class="ef-input" id="fsort" name="ordina" onchange="this.form.submit()">@foreach (\App\Http\Controllers\Manager\ContentController::SORTS as $key => $label)<option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>@endforeach</select>
        </div>
        <div class="ef-actions"><button class="ef-btn ef-btn--small" type="submit">Cerca</button>@if ($filtered)<a class="ef-link" href="{{ route('manager.content', array_filter(['tipo' => $kind])) }}">Azzera filtri</a>@endif</div>
    </form>

    @if ($resources->isEmpty())
        <div class="ef-empty">{{ $stats['total'] ? 'Nessun materiale con questi filtri.' : 'Nessun materiale pubblicato: inizia da «+ Nuovo materiale».' }}</div>
    @else
        {{-- Azioni sui selezionati: compare appena metti una spunta. --}}
        <form class="ef-mat-bulk" method="post" action="{{ route('manager.content.resource.bulk') }}" data-mat-bulk hidden>
            @csrf
            <input type="hidden" name="ids">
            <strong data-mat-count role="status"></strong>
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="mostra">Mostra</button>
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="nascondi">Nascondi</button>
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="evidenza">In evidenza</button>
            <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="no-evidenza">Togli evidenza</button>
            <span class="ef-mat-bulk__pair"><select class="ef-input ef-input--small" name="tipo" aria-label="Sposta nel tipo"><option value="">Sposta in…</option>@foreach ($R::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="tipo">Applica</button></span>
            <span class="ef-mat-bulk__pair"><select class="ef-input ef-input--small" name="operatore" aria-label="Operatore"><option value="">Operatore…</option><option value="generale">Generale Effepi</option>@foreach ($R::OPERATORS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="operatore">Applica</button></span>
            <span class="ef-mat-bulk__pair"><select class="ef-input ef-input--small" name="pubblico" aria-label="Chi lo vede"><option value="">Chi lo vede…</option>@foreach ($R::AUDIENCES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" name="azione" value="pubblico">Applica</button></span>
            <button class="ef-btn ef-btn--small ef-btn--danger" type="submit" name="azione" value="elimina" data-confirm="Eliminare i materiali selezionati? I file vengono cancellati.">Elimina</button>
            <button class="ef-link" type="button" data-mat-clear>Deseleziona</button>
        </form>

        <div class="ef-table-wrap ef-table-wrap--cards">
        <table class="ef-table ef-table--cards ef-table--compact ef-mat-table">
            <thead><tr>
                <th class="ef-mat-table__check"><input type="checkbox" data-mat-all aria-label="Seleziona tutti quelli della pagina"></th>
                <th>Materiale</th>@unless ($kind)<th>Tipo</th>@endunless<th>Operatore</th><th class="ef-number">Download</th><th>Caricato</th><th></th>
            </tr></thead>
            <tbody>
            @foreach ($resources as $r)
                <tr class="@unless ($r->active) is-off @endunless">
                    <td class="ef-mat-table__check" data-label=""><input type="checkbox" value="{{ $r->id }}" data-mat-row aria-label="Seleziona {{ $r->title }}"></td>
                    <td>
                        <div class="ef-mat-cell">
                            <a class="ef-mat-row__thumb ef-mat__preview--{{ $r->formatTone() }} @if ($r->isPdf() && $r->preview_path) has-pdf-preview @endif" @if ($r->needsPdfPreview()) data-pdf-preview="{{ $r->pdfSourceUrl() }}" data-pdf-save="{{ route('manager.content.resource.preview', $r) }}" data-csrf="{{ csrf_token() }}" @endif href="{{ $r->href() }}" target="_blank" rel="noopener" aria-label="Apri {{ $r->title }}">
                                @if ($r->previewUrl())<img src="{{ $r->previewUrl() }}" alt="" loading="lazy" @if ($r->isPdf()) class="is-pdf" @endif onerror="this.remove()">@else<span>{{ $r->formatLabel() }}</span>@endif
                            </a>
                            <div class="ef-mat-cell__text">
                                <strong>{{ $r->title }}</strong>
                                <span class="ef-muted">{{ $r->formatLabel() }}@if ($r->sizeLabel()) · {{ $r->sizeLabel() }}@endif</span>
                                @if ($r->featured || ! $r->active || ($r->operator && in_array($r->operator, $hiddenOps, true)))
                                    <span class="ef-mat__tags">
                                        @if ($r->featured)<span class="ef-badge ef-badge--warn">In evidenza</span>@endif
                                        @unless ($r->active)<span class="ef-badge">Nascosto</span>@endunless
                                        @if ($r->operator && in_array($r->operator, $hiddenOps, true))<span class="ef-badge">Servizio non visibile</span>@endif
                                    </span>
                                @endif
                            </div>
                        </div>
                    </td>
                    @unless ($kind)<td>{{ $r->kindLabel() }}</td>@endunless
                    <td>{{ $r->operatorLabel() ?? 'Generale' }}@if ($r->audience !== 'all')<br><span class="ef-muted">{{ $R::AUDIENCES[$r->audience] ?? $r->audience }}</span>@endif</td>
                    <td class="ef-number">{{ $r->downloads }}</td>
                    <td>{{ $r->created_at?->format('d/m/Y') }}</td>
                    <td class="ef-td-actions">
                        <div class="ef-actions">
                            @if ($canMove)
                                <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.move', $r) }}">@csrf<input type="hidden" name="dir" value="su"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" title="Sposta su" aria-label="Sposta su" @disabled($resources->onFirstPage() && $loop->first)>↑</button></form>
                                <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.move', $r) }}">@csrf<input type="hidden" name="dir" value="giu"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" title="Sposta giù" aria-label="Sposta giù" @disabled(! $resources->hasMorePages() && $loop->last)>↓</button></form>
                            @endif
                            <button class="ef-btn ef-btn--small" type="button" data-edit="mat-edit-{{ $r->id }}" data-title="{{ $r->title }}">Modifica</button>
                            <form class="ef-inline-form" method="post" action="{{ route('manager.content.resource.toggle', $r) }}">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">{{ $r->active ? 'Nascondi' : 'Mostra' }}</button></form>
                        </div>
                        <template id="mat-edit-{{ $r->id }}">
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
                                    <div class="ef-field"><label>Sostituisci il file (facoltativo)</label><input class="ef-input" type="file" name="file" accept=".{{ implode(',.', $R::EXTENSIONS) }}"><div class="ef-muted">Attuale: <a class="ef-link" href="{{ $r->href() }}" target="_blank" rel="noopener">{{ $r->file_name ?: basename($r->file_path) }}</a></div></div>
                                @else
                                    <div class="ef-field"><label>Link</label><input class="ef-input" type="url" name="url" value="{{ $r->url }}" maxlength="500" required></div>
                                @endif
                                <div class="ef-actions">
                                    <label><input type="checkbox" name="featured" value="1" @checked($r->featured)> In evidenza</label>
                                    <label><input type="checkbox" name="active" value="1" @checked($r->active)> Visibile</label>
                                </div>
                                <div class="ef-actions" style="margin-top:14px;justify-content:space-between">
                                    <button class="ef-btn" type="submit">Salva</button>
                                    <button class="ef-btn ef-btn--small ef-btn--danger" type="submit" form="mat-del-{{ $r->id }}">Elimina il materiale</button>
                                </div>
                            </form>
                            <form id="mat-del-{{ $r->id }}" method="post" action="{{ route('manager.content.resource.destroy', $r) }}" data-confirm="Eliminare il materiale? Il file viene cancellato.">@csrf</form>
                        </template>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        {{ $resources->links() }}
    @endif
</div>

<template id="mat-new">
    <form method="post" action="{{ route('manager.content.resource.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="ef-cols3" style="gap:10px">
            <div class="ef-field"><label for="kind">Tipo</label><select class="ef-input" id="kind" name="kind" required>@foreach ($R::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', $kind) === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="ef-field"><label for="operator">Operatore</label><select class="ef-input" id="operator" name="operator"><option value="">Generale Effepi</option>@foreach ($R::OPERATORS as $key => $label)<option value="{{ $key }}" @selected(old('operator') === $key)>{{ $label }}@if (in_array($key, $hiddenOps, true)) (nascosto)@endif</option>@endforeach</select></div>
            <div class="ef-field"><label for="audience">Chi lo vede</label><select class="ef-input" id="audience" name="audience">@foreach ($R::AUDIENCES as $key => $label)<option value="{{ $key }}" @selected(old('audience', 'all') === $key)>{{ $label }}</option>@endforeach</select></div>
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
</template>

<dialog id="ef-edit-dialog" class="ef-dialog" aria-labelledby="ef-edit-title" @if ($errors->hasAny(['files', 'files.*', 'url', 'title', 'kind'])) data-open-on-load="mat-new" @endif>
    <div class="ef-dialog__head">
        <h3 id="ef-edit-title" class="ef-dialog__title"></h3>
        <form method="dialog"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Chiudi</button></form>
    </div>
    <div class="ef-dialog__body"></div>
</dialog>
@else
<div class="ef-block" id="faq">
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
@endif
@endsection
