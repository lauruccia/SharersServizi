@extends('layouts.area')
@section('title', 'Area manager: Manutenzione')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<h1>Modalità manutenzione</h1>
<p>Con la manutenzione attiva tutti vedono la pagina «Torniamo subito», tranne Roberto, Stefania e te (admin e superadmin), che continuano a lavorare. Le pagine di accesso restano aperte.</p>

<div class="ef-card ef-block">
    @if ($active)
        <h2>Manutenzione attiva</h2>
        <p><span class="ef-badge ef-badge--warn">Sito chiuso al pubblico</span></p>
        @if ($info['since'])<p class="ef-muted">Dal {{ \Illuminate\Support\Carbon::parse($info['since'])->isoFormat('D MMMM [alle] HH:mm') }}@if ($info['by']) · attivata da {{ $info['by'] }}@endif.</p>@endif
        @if ($info['message'])<p>Messaggio mostrato: «{{ $info['message'] }}»</p>@endif
        <form method="post" action="{{ route('manager.maintenance.update') }}">@csrf
            <input type="hidden" name="action" value="off">
            <button class="ef-btn" type="submit">Riapri il sito</button>
        </form>
    @else
        <h2>Il sito è online</h2>
        <p><span class="ef-badge ef-badge--ok">Online</span></p>
        <form method="post" action="{{ route('manager.maintenance.update') }}" onsubmit="return confirm('Chiudere il sito al pubblico?')">@csrf
            <input type="hidden" name="action" value="on">
            <div class="ef-field">
                <label for="message">Messaggio per i visitatori (facoltativo)</label>
                <input class="ef-input" id="message" name="message" maxlength="300" value="{{ old('message') }}" placeholder="Esempio: Torniamo online entro le 18.">
            </div>
            <button class="ef-btn" type="submit">Attiva la manutenzione</button>
        </form>
    @endif
</div>

<div class="ef-card ef-block">
    <h2>Se non riesci ad entrare (o a uscire dalla manutenzione)</h2>
    <p>Da cPanel → File Manager, nella cartella <code>storage/app/</code> del portale:</p>
    <ul>
        <li><strong>Per chiudere il sito</strong>: crea un file vuoto di nome <code>maintenance.json</code>.</li>
        <li><strong>Per riaprirlo</strong>: cancella quel file.</li>
    </ul>
    <p class="ef-muted">Il file non va su Git: «Update from Remote» e «Deploy» non lo toccano.</p>
</div>
@endsection
