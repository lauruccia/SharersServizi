@extends('layouts.area')
@section('title', 'Prenota una call')
@section('nav')@include('partials.role-nav')@endsection

@section('content')
<h1>Prenota una call</h1>
<p>Una videocall di allineamento di circa 30 minuti su Google Meet con {{ $manager?->name ?? 'Roberto o Stefania' }}, per fare il punto, risolvere dubbi e chiarire le prossime attività. Si prenota il lunedì, il mercoledì e il venerdì, dalle 14 alle 19.</p>

@if ($upcoming->isNotEmpty())
    <div class="ef-block">
        <h2>La tua prossima call</h2>
        @foreach ($upcoming as $a)
            <div class="ef-card">
                <p><strong>{{ $a->meeting_at->isoFormat('dddd D MMMM YYYY') }} alle {{ $a->meeting_at->format('H:i') }}</strong>
                    <span class="ef-badge ef-badge--ok">Confermata</span></p>
                <p class="ef-muted">{{ $a->typeLabel() }} con {{ $a->manager?->name ?? 'il back office' }}</p>
                @if ($a->meet_url)
                    <p><a class="ef-btn ef-btn--small" href="{{ $a->meet_url }}" target="_blank" rel="noopener">Apri Google Meet</a></p>
                @else
                    <p class="ef-muted">Il link per collegarti arriverà via email prima dell'appuntamento.</p>
                @endif
                <form method="post" action="{{ route('appointments.cancel', $a) }}" onsubmit="return confirm('Annullare la call? L\'orario tornerà disponibile.')">@csrf
                    <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Annulla la call</button>
                </form>
            </div>
        @endforeach
        <p class="ef-muted" style="margin-top:12px">Per prenotarne un'altra annulla prima questa.</p>
    </div>
@else
    <form class="ef-card ef-block" method="post" action="{{ route('appointments.store') }}" data-booking="{{ route('videocall.slots') }}">
        @csrf
        <h2>Scegli data e ora</h2>

        <p class="ef-muted">Useremo questi dati: {{ collect([$user->name, $user->email, $phone, $region])->filter()->implode(', ') }}. Se non sono corretti scrivi a <a href="mailto:{{ config('effepi.mail.backoffice') }}">{{ config('effepi.mail.backoffice') }}</a>.</p>

        @if ($region)
            <input type="hidden" name="region" value="{{ $region }}">
        @else
            <div class="ef-field">
                <label for="appt-region">Regione</label>
                <select class="ef-input" id="appt-region" name="region" required>
                    <option value="">Seleziona</option>
                    @foreach (config('effepi.regions') as $r)
                        <option value="{{ $r }}" @selected(old('region') === $r)>{{ $r }}</option>
                    @endforeach
                </select>
                @error('region')<div class="ef-error">{{ $message }}</div>@enderror
            </div>
        @endif

        <div class="ef-cols2">
            <div class="ef-field">
                <label for="appt-date">Data</label>
                <input class="ef-input" type="date" id="appt-date" name="meeting_date" required
                       min="{{ now()->toDateString() }}" max="{{ now()->addDays(config('effepi.videocall.max_days_ahead'))->toDateString() }}"
                       value="{{ old('meeting_date') }}">
                @error('meeting_date')<div class="ef-error">{{ $message }}</div>@enderror
            </div>
            <div class="ef-field">
                <label for="appt-time">Ora</label>
                <select class="ef-input" id="appt-time" name="meeting_time" required data-old="{{ old('meeting_time') }}">
                    <option value="">Seleziona</option>
                </select>
                @error('meeting_time')<div class="ef-error">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="ef-muted" data-booking-hint aria-live="polite">{{ $region ? 'Scegli la data.' : 'Scegli prima la regione e la data.' }}</div>

        <div class="ef-field" style="margin-top:12px">
            <label for="appt-note">Di cosa vuoi parlare? (facoltativo)</label>
            <textarea class="ef-input" id="appt-note" name="note" rows="3" maxlength="500">{{ old('note') }}</textarea>
        </div>

        <button class="ef-btn" type="submit">Prenota la call</button>
    </form>
@endif

@if ($history->isNotEmpty())
    <div class="ef-block">
        <h2>Call precedenti</h2>
        <ul class="ef-list">
            @foreach ($history as $a)
                <li>{{ $a->meeting_at->isoFormat('ddd D MMM YYYY') }} alle {{ $a->meeting_at->format('H:i') }} con {{ $a->manager?->name ?? 'il back office' }}
                    <span class="ef-muted">· {{ $a->status === 'annullato' ? 'annullata' : 'svolta' }}</span></li>
            @endforeach
        </ul>
    </div>
@endif
@endsection
