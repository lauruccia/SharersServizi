@extends('emails.layout')
@section('content')
<p><strong>{{ $headline }}</strong></p>
<p>Pratica #{{ $contract->id }} del {{ $contract->created_at->format('d/m/Y') }}<br>
@if ($toStaff)Dealer: {{ $contract->dealer->business_name }}<br>@endif
Contratto: {{ $contract->is_business ? 'Business' : 'Consumer' }} · {{ $contract->servicesLabel() }}<br>
Chiamata QCC scelta dal cliente: {{ $contract->call_at->translatedFormat('l j F Y') }} alle {{ $contract->call_at->format('H:i') }}<br>
Stato: {{ $contract->statusLabel() }}</p>
@if (! $toStaff && $contract->staff_note)
<p style="white-space:pre-line;border-left:4px solid #dfe2e8;padding-left:12px">{{ $contract->staff_note }}</p>
@endif
<p>Per riservatezza i dati del cliente e i documenti si vedono solo nel portale.</p>
<p><a href="{{ $toStaff ? route('manager.contracts.show', $contract) : route('contracts.show', $contract) }}" style="display:inline-block;padding:12px 22px;background:#98c23a;color:#ffffff;text-decoration:none;border-radius:30px;font-weight:bold">Apri la pratica</a></p>
@endsection
