@extends('layouts.area')
@section('title', 'Area manager: fatture Optima')
@section('nav')@include('partials.manager-nav')@endsection

@php
    $eur = fn (int $c) => \App\Services\ProductionReport::eur($c);
    $months = ['01' => 'Gennaio', '02' => 'Febbraio', '03' => 'Marzo', '04' => 'Aprile', '05' => 'Maggio', '06' => 'Giugno', '07' => 'Luglio', '08' => 'Agosto', '09' => 'Settembre', '10' => 'Ottobre', '11' => 'Novembre', '12' => 'Dicembre'];
    $year = now()->year;
@endphp
@section('content')
<div class="cr-head">
    <h1>Fatture Optima (fatturato del Master)</h1>
    <x-page-help>Carica l'invito a fatturare che Optima manda a Effepi ogni mese (lo stesso formato di "Effepi Telefonia.xlsx": DEALER, IdCtr, TipoCtr, # SIM, Totale a Ctr, Note). Ogni riga finisce da sola nel mese della sua DataStipula, anche se l'invito contiene contratti di mesi diversi; le righe già caricate con un invito precedente vengono saltate, quindi puoi ricaricare un file senza raddoppiare gli importi. La somma dal 1° gennaio è il fatturato del Master che vedi in Panoramica. Gli storni (righe negative) restano in negativo, nel mese di stipula del contratto stornato. Nei compensi della rete, invece, uno storno si toglie nel mese dell'invito: lo vedi in <a class="ef-link" href="{{ route('manager.reversals') }}">Storni</a>.</x-page-help>
</div>

<div class="ef-cols3 ef-block">
    <div class="ef-card">
        <div class="ef-label">Fatturato dal 1° gennaio {{ $year }}</div>
        <p class="ef-kpi ef-kpi--good">{{ $eur($ytd['total']) }}</p>
        <div class="ef-muted">@if ($ytd['last_month']) contratti stipulati fino a {{ $ytd['last_month']->translatedFormat('F Y') }} @else nessun invito caricato per il {{ $year }} @endif</div>
    </div>
    <div class="ef-card">
        <div class="ef-label">Stesso periodo {{ $year - 1 }}</div>
        <p class="ef-kpi">{{ $eur($ytd['previous_year_same_period']) }}</p>
        <div class="ef-muted">@if ($ytd['previous_year_same_period'] > 0) {{ $ytd['total'] >= $ytd['previous_year_same_period'] ? '+' : '' }}{{ number_format(($ytd['total'] - $ytd['previous_year_same_period']) / $ytd['previous_year_same_period'] * 100, 1, ',', '.') }}% sul {{ $year - 1 }} @else carica gli inviti del {{ $year - 1 }} per il confronto @endif</div>
    </div>
    <div class="ef-card">
        <div class="ef-label">Media mensile {{ $year }}</div>
        <p class="ef-kpi">{{ $eur(count($ytd['months']) ? intdiv($ytd['total'], count($ytd['months'])) : 0) }}</p>
        <div class="ef-muted">sui {{ count($ytd['months']) }} mesi caricati</div>
    </div>
</div>

<form class="ef-card ef-block" method="post" action="{{ route('manager.invoices.store') }}" enctype="multipart/form-data">@csrf
    <h3>Importa fatture</h3>
    <div class="ef-cols3">
        <div class="ef-field">
            <label for="file">File dell'invito (.xlsx, .xls o .csv)</label>
            <input class="ef-input" id="file" type="file" name="file" accept=".xls,.xlsx,.csv" required>
            @error('file')<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror
        </div>
        <div class="ef-field">
            <label for="month">Mese dell'invito (facoltativo)</label>
            <input class="ef-input" id="month" type="month" name="month" value="{{ old('month') }}">
            <div class="ef-muted">Decide in quale mese gli storni si tolgono dai compensi di dealer, agenti e capoarea; vale anche per le righe senza DataStipula. Se lo lasci vuoto si usa il mese di stipula più recente del file.</div>
            @error('month')<div class="ef-muted" style="color:var(--red)">{{ $message }}</div>@enderror
        </div>
    </div>
    <button class="ef-btn" type="submit">Importa</button>
</form>

<div class="ef-cols2 ef-block">
    <div class="ef-card">
        <h3>Mese per mese</h3>
        <div class="ef-table-wrap"><table class="ef-table ef-table--compact">
            <thead><tr><th>Mese</th><th>{{ $year }}</th><th>{{ $year - 1 }}</th><th>Differenza</th></tr></thead>
            <tbody>
            @foreach ($months as $mm => $label)
                @php($now = $ytd['months']["$year-$mm"] ?? null)
                @php($before = $previous[($year - 1)."-$mm"] ?? null)
                <tr><td>{{ $label }}</td><td>{{ $now === null ? '—' : $eur($now) }}</td><td>{{ $before === null ? '—' : $eur($before) }}</td>
                    <td>@if ($now !== null && $before)<span class="{{ $now >= $before ? 'ef-good' : 'ef-risk' }}">{{ $now >= $before ? '+' : '' }}{{ number_format(($now - $before) / $before * 100, 1, ',', '.') }}%</span>@else — @endif</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
    <div class="ef-card">
        <h3>Inviti caricati</h3>
        @if ($imports->isEmpty())
            <div class="ef-empty">Nessun invito caricato.</div>
        @else
        <div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
            <thead><tr><th>Invito</th><th>File</th><th>Righe</th><th>Totale</th><th>Mesi di stipula</th><th>Caricato</th><th></th></tr></thead>
            <tbody>
            @foreach ($imports as $i)
                <tr><td>{{ ucfirst($i->month->translatedFormat('F Y')) }}</td><td>{{ $i->filename }}</td><td>{{ $i->rows_count }}</td><td>{{ $eur($i->total_cents) }}</td>
                    <td>{{ ($split[$i->id] ?? collect())->map(fn ($r) => \Illuminate\Support\Carbon::parse($r->month)->translatedFormat('M Y').' '.$eur((int) $r->total))->implode(' · ') }}</td>
                    <td>{{ $i->created_at?->format('d/m/Y') }} · {{ $i->user?->name }}</td>
                    <td><form method="post" action="{{ route('manager.invoices.destroy', $i) }}" data-confirm="Eliminare l'invito {{ $i->filename }}? Le sue righe escono da tutti i mesi in cui erano state messe.">@csrf<button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Elimina</button></form></td></tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
</div>
@endsection
