@extends('layouts.area')
@section('title', 'Area manager: inviti Optima ai dealer')
@section('nav')@include('partials.manager-nav')@endsection

@php($eur = fn (int $c) => \App\Services\ProductionReport::eur($c))
@section('content')
<div class="cr-head">
    <h1>Inviti Optima ai dealer</h1>
    <x-page-help>Carica gli inviti a fatturare che Optima manda ai dealer: il PDF di Optima (uno o più insieme), oppure un Excel o CSV con le colonne Dealer, Id Ctr, Data Stipula, Id Cliente, Ragione Sociale, Bus-Con, Tipo Contratto, TotaleACtr, Note. Il portale li confronta con i compensi che calcola dal ReportDealer e dal piano compensi. Ricaricare l'invito dello stesso dealer e mese lo sostituisce.</x-page-help>
</div>

<form class="ef-card ef-block" method="post" action="{{ route('manager.optima-invites.store') }}" enctype="multipart/form-data">@csrf
    <div class="ef-cols3">
        <div class="ef-field">
            <label for="files">File (PDF, Excel o CSV; anche più di uno)</label>
            <input class="ef-input" id="files" type="file" name="files[]" accept=".pdf,.xls,.xlsx,.csv" multiple required>
            @error('files')<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror
        </div>
        <div class="ef-field">
            <label for="month">Mese dei compensi (solo per Excel e CSV)</label>
            <input class="ef-input" id="month" type="month" name="month" value="{{ old('month', $month->format('Y-m')) }}">
            <div class="ef-muted">Nei PDF il mese si legge da solo ("compensi maturati mese ...").</div>
        </div>
    </div>
    <button class="ef-btn" type="submit">Importa</button>
</form>

<div class="ef-dash__head ef-block">
    <h3>{{ ucfirst($month->translatedFormat('F Y')) }}</h3>
    <form method="get" action="{{ route('manager.optima-invites') }}"><input class="ef-input" type="month" name="mese" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" aria-label="Mese"></form>
</div>
@if ($rows->isEmpty())
    <div class="ef-empty">Nessun invito caricato per questo mese.@if ($months->isNotEmpty()) Mesi caricati: @foreach ($months as $m)<a class="ef-link" href="{{ route('manager.optima-invites', ['mese' => \Illuminate\Support\Carbon::parse($m->month)->format('Y-m')]) }}">{{ \Illuminate\Support\Carbon::parse($m->month)->translatedFormat('M Y') }}</a> ({{ $m->n }})@if (! $loop->last), @endif @endforeach @endif</div>
@else
    @php($sumInv = $rows->sum(fn ($r) => $r['invite']->total_cents))
    @php($sumPortal = $rows->sum(fn ($r) => $r['portal'] ?? 0))
    <div class="ef-cols3 ef-block">
        <div class="ef-card"><div class="ef-label">Inviti Optima</div><p class="ef-kpi">{{ $eur($sumInv) }}</p><div class="ef-muted">{{ $rows->count() }} dealer</div></div>
        <div class="ef-card"><div class="ef-label">Calcolato dal portale</div><p class="ef-kpi">{{ $eur($sumPortal) }}</p><div class="ef-muted">ReportDealer + piano compensi dealer Optima</div></div>
        <div class="ef-card"><div class="ef-label">Differenza</div><p class="ef-kpi {{ $sumInv - $sumPortal === 0 ? 'ef-kpi--good' : 'ef-kpi--risk' }}">{{ $eur($sumInv - $sumPortal) }}</p><div class="ef-muted">Optima meno portale</div></div>
    </div>
    <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
        <thead><tr><th>Dealer</th><th>ID invito</th><th>Righe</th><th>Invito Optima</th><th>Portale</th><th>Differenza</th><th></th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
            @php($inv = $r['invite'])
            <tr>
                <td><strong>{{ $inv->dealer?->business_name ?? $inv->dealer_name }}</strong>@unless ($inv->dealer_id)<br><span class="ef-badge ef-badge--warn">non abbinato</span>@endunless</td>
                <td>{{ $inv->invite_number ?? '—' }} <span class="ef-muted">{{ strtoupper($inv->format) }}</span></td>
                <td>{{ $inv->rows_count }}</td>
                <td>{{ $eur($inv->total_cents) }}@if ($inv->declared_cents !== null && $inv->declared_cents !== $inv->total_cents)<br><span class="ef-badge ef-badge--warn">nel PDF {{ $eur($inv->declared_cents) }}</span>@endif</td>
                <td>{{ $r['portal'] === null ? '—' : $eur($r['portal']) }}</td>
                <td>@if ($r['diff'] === null) — @elseif ($r['diff'] === 0)<span class="ef-good">0,00 €</span>@else<span class="ef-risk">{{ $eur($r['diff']) }}</span>@endif</td>
                <td class="ef-actions"><a class="ef-btn ef-btn--small ef-btn--ghost" href="{{ route('manager.optima-invites.show', $inv) }}">Dettaglio</a>
                    <form method="post" action="{{ route('manager.optima-invites.destroy', $inv) }}" data-confirm="Eliminare l'invito di {{ $inv->dealer_name }}?">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></form></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
@endif
@endsection
