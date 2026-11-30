@extends('emails.layout')
@section('content')
<p>Buongiorno {{ $appointment->user->name }},</p>
<p>la tua <strong>{{ strtolower($appointment->typeLabel()) }}</strong>@if ($appointment->manager) con {{ $appointment->manager->name }}@endif è confermata per <strong>{{ $appointment->meeting_at->isoFormat('dddd D MMMM YYYY') }} alle {{ $appointment->meeting_at->format('H:i') }}</strong>, su Google Meet, per circa 30 minuti.</p>
@if ($appointment->meet_url)
    <p>Link per collegarti: <a href="{{ $appointment->meet_url }}">{{ $appointment->meet_url }}</a></p>
@else
    <p>Riceverai il link per collegarti prima dell'appuntamento.</p>
@endif
<p>Se non puoi partecipare puoi annullarla dall'area riservata, alla pagina «Prenota una call»: l'orario torna disponibile per gli altri.</p>
@endsection
