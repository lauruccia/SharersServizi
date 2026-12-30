@extends('layouts.area')
@section('title', 'Area manager: documenti per contratti')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<div class="cr-head">
    <h1>Documenti per contratti</h1>
    <x-page-help>Le pratiche inviate dai dealer con i dati e i documenti dei loro clienti. Prima quelle da lavorare, in ordine di chiamata QCC.</x-page-help>
</div>
@if ($toPurge)
    <div class="ef-alert ef-alert--warn">{{ $toPurge === 1 ? 'Una pratica chiusa conserva' : $toPurge.' pratiche chiuse conservano' }} ancora i documenti del cliente: quando non servono più, aprila e cancellali.</div>
@endif
<div class="cr-netbar">
<nav class="ef-tabs" aria-label="Stato della pratica">
    <a class="ef-tab" href="{{ route('manager.contracts') }}" @if (! $status) aria-current="page" @endif>Tutte</a>
    @foreach (\App\Models\ContractRequest::STATUSES as $key => $label)
        <a class="ef-tab" href="{{ route('manager.contracts', ['stato' => $key]) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}@if ($counts[$key] ?? 0) <span class="ef-count">{{ $counts[$key] }}</span>@endif</a>
    @endforeach
</nav>
<form method="get"><div class="ef-actions">@if ($status)<input type="hidden" name="stato" value="{{ $status }}">@endif<input class="ef-input" type="search" name="q" value="{{ $q }}" placeholder="Cliente o dealer" aria-label="Cerca cliente o dealer" style="width:auto;min-width:240px"><button class="ef-btn ef-btn--small ef-btn--ghost" type="submit">Cerca</button></div></form>
</div>
@if ($contracts->isEmpty())
    <div class="ef-empty">{{ $status || $q !== '' ? 'Nessuna pratica con questi filtri.' : 'I dealer non hanno ancora inviato pratiche.' }}</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Inviata</th><th>Cliente</th><th>Dealer</th><th>Servizi</th><th>Chiamata QCC</th><th>File</th><th>Stato</th></tr></thead>
    <tbody>
    @foreach ($contracts as $c)
        <tr>
            <td data-label="Inviata">{{ $c->created_at->format('d/m/Y H:i') }}</td>
            <td data-label="Cliente"><a class="ef-link" href="{{ route('manager.contracts.show', $c) }}">{{ $c->customer_name }}</a></td>
            <td data-label="Dealer">{{ $c->dealer->business_name }}</td>
            <td data-label="Servizi">{{ $c->servicesLabel() }}</td>
            <td data-label="Chiamata QCC">{{ $c->call_at->format('d/m/Y H:i') }}</td>
            <td data-label="File">{{ $c->files_count }}</td>
            <td data-label="Stato"><span class="ef-badge {{ $c->statusClass() }}">{{ $c->statusLabel() }}</span></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $contracts->links('vendor.pagination.ef') }}
@endif
@endsection
