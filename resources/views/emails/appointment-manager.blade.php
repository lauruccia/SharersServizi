@extends('emails.layout')
@section('content')
@php $user = $appointment->user; @endphp
<p>{{ $cancelled ? 'Una call di allineamento è stata annullata.' : 'È stata prenotata una nuova call di allineamento.' }}</p>
<p>
    <strong>{{ $appointment->meeting_at->isoFormat('dddd D MMMM YYYY') }} alle {{ $appointment->meeting_at->format('H:i') }}</strong><br>
    {{ $user->name }} ({{ $user->roleLabel() }}), {{ $appointment->region }}<br>
    <a href="mailto:{{ $user->email }}">{{ $user->email }}</a>@if ($user->bookingPhone()) · {{ $user->bookingPhone() }}@endif
</p>
@if ($appointment->note)
    <p>Note: {{ $appointment->note }}</p>
@endif
@unless ($cancelled)
    @if ($appointment->meet_url)
        <p>Link Meet: <a href="{{ $appointment->meet_url }}">{{ $appointment->meet_url }}</a> (l'evento è anche sul tuo Google Calendar).</p>
    @else
        <p>Google Calendar non è collegato o non ha risposto: l'evento e il link Meet vanno creati a mano.</p>
    @endif
@endunless
@endsection
