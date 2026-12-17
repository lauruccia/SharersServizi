@php
    $visibleMaterials = \App\Models\Resource::query()->visibleTo(auth()->user());
    $latestMaterials = (clone $visibleMaterials)->orderByDesc('featured')->orderByDesc('id')->limit(6)->get();
    $materialsCount = (clone $visibleMaterials)->count();
    $topFaqs = \App\Models\Faq::query()->where('active', true)->orderBy('position')->orderBy('id')->limit(4)->get();
@endphp
<div class="ef-block">
    <h2>Materiali</h2>
    @if ($latestMaterials->isEmpty())
        <p class="ef-muted">Moduli, grafiche, listini e video arriveranno qui appena il back office li pubblica.</p>
    @else
        <div class="ef-mat-grid ef-mat-grid--home">@foreach ($latestMaterials as $r)@include('partials.material-card')@endforeach</div>
        <p style="margin-top:14px"><a class="ef-btn ef-btn--ghost" href="{{ route('materials.index') }}">Tutti i materiali ({{ $materialsCount }}) →</a></p>
    @endif
</div>
<div class="ef-block">
    <h2>Domande e risposte</h2>
    <form class="ef-card ef-search" method="get" action="{{ route('assistant') }}">
        <label for="q">Chiedi all'assistente</label>
        <div class="ef-actions">
            <input class="ef-input" id="q" type="search" name="q" maxlength="200" placeholder="Per esempio: come si paga un ordine?" required style="flex:1;min-width:220px">
            <button class="ef-btn" type="submit">Cerca la risposta</button>
        </div>
        @if ($topFaqs->isNotEmpty())
            <ul class="ef-list" style="margin-top:12px">
                @foreach ($topFaqs as $faq)<li><a class="ef-link" href="{{ route('assistant', ['q' => $faq->question]) }}">{{ $faq->question }}</a></li>@endforeach
            </ul>
        @endif
    </form>
    <p style="margin-top:12px"><a class="ef-link" href="{{ route('tickets.create') }}">Non trovi la risposta? Apri una segnalazione</a> · <a class="ef-link" href="{{ route('tickets.index') }}">Le tue segnalazioni</a></p>
</div>
