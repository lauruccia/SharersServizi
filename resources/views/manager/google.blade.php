@extends('layouts.area')
@section('title', 'Area manager: Google Calendar')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<h1>Google Calendar e Meet</h1>
<p>Collega il tuo account Google: le videocall prenotate dal sito e dall'area riservata compaiono sul tuo calendario con il link Meet, e gli orari già occupati non si possono prenotare.</p>

<div class="ef-card ef-block">
    <h2>Il tuo collegamento</h2>
    @if (! $configured)
        <p><span class="ef-badge ef-badge--warn">Non attivo</span></p>
        <p>Prima di collegare gli account va fatta una volta sola la configurazione qui sotto. Finché non è pronta le prenotazioni funzionano, ma senza calendario Google e senza link Meet automatico.</p>
    @elseif ($account && $account->isUsable())
        <p><span class="ef-badge ef-badge--ok">Collegato</span> a <strong>{{ $account->google_email }}</strong> dal {{ $account->created_at->format('d/m/Y') }}.</p>
        <form method="post" action="{{ route('manager.google.disconnect') }}" onsubmit="return confirm('Scollegare Google Calendar? Le nuove call non compariranno più sul tuo calendario.')">@csrf
            <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Scollega</button>
        </form>
    @else
        @if ($account)
            <p><span class="ef-badge ef-badge--warn">Da ricollegare</span> Google ha revocato l'accesso di <strong>{{ $account->google_email }}</strong>. Finché non lo ricolleghi le call non finiscono sul calendario e non hanno il link Meet.</p>
        @else
            <p><span class="ef-badge ef-badge--warn">Non collegato</span></p>
        @endif
        <a class="ef-btn" href="{{ route('manager.google.connect') }}">Collega il mio Google</a>
        <p class="ef-muted" style="margin-top:12px">Si apre la pagina di Google: accedi con il tuo account Gmail e consenti l'accesso al calendario. Se compare l'avviso «app non verificata» scegli «Avanzate» e poi «Vai a Effepi Master».</p>
    @endif
</div>

@if (! $configured)
<div class="ef-card ef-block">
    <h2>Configurazione (una volta sola, la fa Laura)</h2>
    <ol>
        <li>Su <strong>console.cloud.google.com</strong> crea un progetto, per esempio «Effepi Master».</li>
        <li>In «API e servizi» → «Libreria» attiva <strong>Google Calendar API</strong>.</li>
        <li>In «Schermata consenso OAuth» scegli il tipo <strong>Esterno</strong>, compila nome e email, e poi premi <strong>«Pubblica app»</strong> (stato «In produzione»). Se resta in «Test» l'accesso scade dopo 7 giorni.</li>
        <li>In «Credenziali» → «Crea credenziali» → «ID client OAuth» → «Applicazione web». Come <strong>URI di reindirizzamento autorizzato</strong> inserisci esattamente:<br><code>{{ $redirectUri }}</code></li>
        <li>Copia ID client e segreto nel file <code>.env</code> del sito (File Manager di cPanel):<br><code>GOOGLE_CLIENT_ID=…</code><br><code>GOOGLE_CLIENT_SECRET=…</code></li>
        <li>Ricarica questa pagina: comparirà il pulsante «Collega il mio Google». Lo premono Roberto e Stefania, ognuno con il proprio account.</li>
    </ol>
</div>
@endif
@endsection
