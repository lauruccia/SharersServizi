@extends('layouts.area')
@section('title', 'Area manager: anagrafiche')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<div class="cr-head">
    <h1>Anagrafiche dealer</h1>
    <x-page-help>Le anagrafiche inviate dagli agenti. Verifica dati e documenti, poi attiva il dealer: da quel momento può ordinare.</x-page-help>
</div>

@include('manager.partials.dealer-export')

<div class="ef-block">
<h3>Da verificare ({{ $pending->count() }})</h3>
@forelse ($pending as $dealer)
    <div class="ef-card" style="margin-bottom:16px">
        <div class="ef-band">
            <div><h3 style="margin:0">{{ $dealer->business_name }}</h3>
                <span class="ef-muted">Inviata il {{ $dealer->registry_submitted_at->format('d/m/Y H:i') }} da {{ $dealer->agent?->user?->name ?? '—' }}
                · {{ $dealer->user ? 'ha già un accesso' : 'riceverà le credenziali all\'attivazione' }}</span></div>
            <form method="post" action="{{ route('manager.registries.activate', $dealer) }}">@csrf<button class="ef-btn" type="submit">Attiva il dealer</button></form>
        </div>
        <div class="ef-cols3" style="margin-top:16px">
            <div><div class="ef-label">Partita IVA</div>{{ $dealer->vat_number }}<div class="ef-label" style="margin-top:10px">Codice SDI</div>{{ $dealer->sdi_code }}<div class="ef-label" style="margin-top:10px">IBAN</div>{{ $dealer->iban }}</div>
            <div><div class="ef-label">Sede legale</div>{{ $dealer->legal_address }}<div class="ef-label" style="margin-top:10px">Sede operativa</div>{{ $dealer->operating_address }}<div class="ef-label" style="margin-top:10px">PEC</div>{{ $dealer->pec }}</div>
            <div><div class="ef-label">Email</div>{{ $dealer->email }}<div class="ef-label" style="margin-top:10px">Cellulare legale rappresentante</div>{{ $dealer->legal_rep_mobile }}<div class="ef-label" style="margin-top:10px">Produttività mensile prevista</div>SIM {{ $dealer->expected_sim }} · Energy {{ $dealer->expected_energy }} · Fibra {{ $dealer->expected_fiber }}</div>
        </div>
        <div class="ef-cols3" style="margin-top:16px">
            <div><div class="ef-label">Titolare</div>{{ $dealer->owner_name ?? '—' }}@if ($dealer->owner_birth_date), nato/a il {{ $dealer->owner_birth_date->format('d/m/Y') }}@endif<div class="ef-label" style="margin-top:10px">Dipendenti</div>{{ $dealer->employees_count ?? '—' }}</div>
            <div><div class="ef-label">Linee di business</div>{{ implode(' · ', $dealer->businessLines()) ?: '—' }}<div class="ef-label" style="margin-top:10px">Territorio</div>{{ collect([$dealer->municipality, $dealer->region])->filter()->implode(', ') ?: '—' }}</div>
            <div><div class="ef-label">Competitor</div>{{ implode(', ', $dealer->competitors ?? []) ?: '—' }}<div class="ef-label" style="margin-top:10px">Attivazioni mensili con i competitor</div>@foreach (\App\Support\DealerProfile::COMPETITOR_VOLUMES as $name => $label){{ $label }} {{ $dealer->{$name} ?? '—' }}@if (! $loop->last) · @endif @endforeach</div>
        </div>
        <p style="margin-top:14px"><span class="ef-label">Aliquota di fatturazione</span>Il dealer dichiara {{ \App\Models\Dealer::BILLING_REGIMES[$dealer->billing_regime] ?? '—' }}.</p>
        <div class="ef-actions">
            @foreach ($dealer->documents as $document)
                <a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.registries.document', $document) }}" target="_blank" rel="noopener">{{ $document->label() }}</a>
            @endforeach
        </div>
        <details class="ef-details" style="margin-top:12px" @if ($errors->has('note') && old('dealer_id') == $dealer->id) open @endif>
            <summary>Qualcosa non va? Rimanda all'agente</summary>
            <form method="post" action="{{ route('manager.registries.return', $dealer) }}">@csrf
                <input type="hidden" name="dealer_id" value="{{ $dealer->id }}">
                <label class="ef-label" for="note-{{ $dealer->id }}">Cosa deve correggere {{ $dealer->agent?->user?->name ?? 'l\'agente' }}</label>
                <textarea class="ef-input" id="note-{{ $dealer->id }}" name="note" maxlength="1000" required placeholder="Es. il documento d'identità è scaduto, carica quello nuovo.">{{ old('dealer_id') == $dealer->id ? old('note') : '' }}</textarea>
                @if ($errors->has('note') && old('dealer_id') == $dealer->id)<div class="ef-error">{{ $errors->first('note') }}</div>@endif
                <button class="ef-btn ef-btn--small ef-btn--ghost" type="submit" style="margin-top:8px">Rimanda all'agente</button>
            </form>
            <p class="ef-muted" style="margin:8px 0 0">L'anagrafica torna "da completare": l'agente vede la nota nella sua area e, quando la corregge, ricompare qui.</p>
        </details>
    </div>
@empty
    <div class="ef-empty">Nessuna anagrafica da verificare.</div>
@endforelse
</div>

@if ($returned->isNotEmpty())
<div class="ef-block">
<h3>Rimandate all'agente ({{ $returned->count() }})</h3>
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Negozio</th><th>Agente</th><th>Rimandata il</th><th>Nota</th></tr></thead>
    <tbody>
    @foreach ($returned as $dealer)
        <tr><td data-label="Negozio"><strong>{{ $dealer->business_name }}</strong></td><td data-label="Agente">{{ $dealer->agent?->user?->name ?? '—' }}</td>
            <td data-label="Rimandata il">{{ $dealer->registry_returned_at->format('d/m/Y H:i') }}</td><td data-label="Nota">{{ $dealer->registry_return_note }}</td></tr>
    @endforeach
    </tbody>
</table></div>
</div>
@endif

@if ($completed->total() || $q !== '')
<div class="ef-block" id="attivi">
<h3>Dealer attivi ({{ $completed->total() }})</h3>
@include('partials.list-search', ['action' => route('manager.registries'), 'q' => $q, 'placeholder' => 'Negozio, partita IVA o agente'])
@if ($completed->isEmpty())<div class="ef-empty">Nessun dealer attivo con questa ricerca.</div>@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Negozio</th><th>Partita IVA</th><th>Agente</th><th>Attivato il</th><th>Documenti</th><th></th></tr></thead>
    <tbody>
    @foreach ($completed as $dealer)
        <tr><td><strong>{{ $dealer->business_name }}</strong></td><td>{{ $dealer->vat_number ?? '—' }}</td><td>{{ $dealer->agent?->user?->name ?? '—' }}</td><td>{{ $dealer->registry_completed_at->format('d/m/Y') }}</td>
            <td>@foreach ($dealer->documents as $document)<a class="ef-link" href="{{ route('manager.registries.document', $document) }}" target="_blank" rel="noopener">{{ $document->label() }}</a>@if (! $loop->last) · @endif @endforeach</td>
            <td><a class="ef-link" href="{{ route('manager.network.registry', $dealer) }}">Modifica dati</a></td></tr>
    @endforeach
    </tbody>
</table></div>
{{ $completed->fragment('attivi')->links() }}
@endif
</div>
@endif
@endsection
