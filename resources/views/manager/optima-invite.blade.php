@extends('layouts.area')
@section('title', 'Invito Optima: '.$invite->dealer_name)
@section('nav')@include('partials.manager-nav')@endsection

@php($eur = fn (int $c) => \App\Services\ProductionReport::eur($c))
@section('content')
<p><a class="ef-link" href="{{ route('manager.optima-invites', ['mese' => $invite->month->format('Y-m')]) }}">← Inviti Optima ai dealer</a></p>
<h1>{{ $invite->dealer?->business_name ?? $invite->dealer_name }} · {{ $invite->month->translatedFormat('F Y') }}</h1>
<p class="ef-muted">ID invito {{ $invite->invite_number ?? '—' }} · file {{ $invite->filename }} · {{ $invite->rows_count }} righe · totale {{ $eur($invite->total_cents) }}
    @if ($invite->dealer_id) · <a class="ef-link" href="{{ route('invites.dealer', [$invite->dealer_id, $invite->month->format('Y-m')]) }}">invito calcolato dal portale</a>@endif</p>

<div class="ef-cols2 ef-block">
    <div class="ef-card">
        <h3>Pagati da Optima ma non nel ReportDealer ({{ $not_in_report->count() }})</h3>
        @forelse ($not_in_report as $r)
            <div class="ef-order-line"><span>{{ $r->contract_id }} · {{ $r->signed_at?->format('d/m/Y') }} · {{ $r->customer_name }} · {{ $r->contract_type }}</span><strong>{{ $eur($r->amount_cents) }}</strong></div>
        @empty
            <div class="ef-muted">Nessuno.</div>
        @endforelse
    </div>
    <div class="ef-card">
        <h3>Attivi nel ReportDealer ma non nell'invito ({{ $not_in_invite->count() }})</h3>
        @forelse ($not_in_invite as $r)
            <div class="ef-order-line"><span>{{ $r->contract_id }} · {{ $r->signed_at?->format('d/m/Y') }} · {{ $r->customer_name }} · {{ $r->service_type }}</span></div>
        @empty
            <div class="ef-muted">Nessuno.</div>
        @endforelse
    </div>
</div>

<h3 class="ef-block">Righe dell'invito</h3>
<div class="ef-table-wrap"><table class="ef-table ef-table--compact ef-table--cards">
    <thead><tr><th>Id Ctr</th><th>Data Stipula</th><th>Cliente</th><th>Bus-Con</th><th>Tipo</th><th>Importo</th><th>Note</th></tr></thead>
    <tbody>
    @foreach ($invite->rows as $r)
        <tr><td>{{ $r->contract_id }}</td><td>{{ $r->signed_at?->format('d/m/Y') }}</td><td>{{ $r->customer_name }}</td><td>{{ $r->is_consumer ? 'CONSUMER' : 'BUSINESS' }}</td><td>{{ $r->contract_type }}</td><td>{{ $eur($r->amount_cents) }}</td><td>{{ $r->note }}</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
