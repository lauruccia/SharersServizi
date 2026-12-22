@extends('layouts.area')
@section('title', 'Documenti per contratti')

@section('content')
<p><a class="ef-link" href="{{ route('tickets.index') }}">← Assistenza</a></p>
<h1>Documenti per contratti</h1>
<p>Manda al back office i dati e i documenti del cliente: carica lui la pratica e qui ne segui lo stato.</p>
<p><a class="ef-btn" href="{{ route('contracts.create') }}">Nuovo invio</a></p>
@if ($contracts->isEmpty())
    <div class="ef-empty">Non hai ancora inviato pratiche.</div>
@else
<div class="ef-table-wrap ef-table-wrap--cards"><table class="ef-table ef-table--cards">
    <thead><tr><th>Inviata</th><th>Cliente</th><th>Servizi</th><th>Chiamata QCC</th><th>Stato</th></tr></thead>
    <tbody>
    @foreach ($contracts as $c)
        <tr>
            <td data-label="Inviata">{{ $c->created_at->format('d/m/Y H:i') }}</td>
            <td data-label="Cliente"><a class="ef-link" href="{{ route('contracts.show', $c) }}">{{ $c->customer_name }}</a></td>
            <td data-label="Servizi">{{ $c->servicesLabel() }}</td>
            <td data-label="Chiamata QCC">{{ $c->call_at->format('d/m/Y H:i') }}</td>
            <td data-label="Stato"><span class="ef-badge {{ $c->statusClass() }}">{{ $c->statusLabel() }}</span></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $contracts->links('vendor.pagination.ef') }}
@endif
@endsection
