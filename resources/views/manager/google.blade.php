@extends('layouts.area')
@section('title', 'Area manager: Google Calendar')
@section('nav')@include('partials.manager-nav')@endsection

@section('content')
<h1>Google Calendar e Meet</h1>
<p>Collega il tuo Google una volta sola: le call prenotate dal sito compaiono da sole sul tuo calendario, con il link Meet, e gli orari in cui sei già occupato non si possono prenotare.</p>

<div class="ef-card ef-block">
    @if (! $configured)
        <h2>Collegamento non ancora pronto</h2>
        <p><span class="ef-badge ef-badge--warn">Non attivo</span></p>
        @if ($canConfigure)
            <p>Prima di far collegare Roberto e Stefania va fatta una volta sola la configurazione qui sotto. Finché non è pronta le prenotazioni funzionano, ma senza calendario Google e senza link Meet automatico.</p>
        @else
            <p>Laura deve ancora completare una piccola configurazione. Appena è pronta, qui comparirà il pulsante per collegare il tuo Google: non devi fare nulla adesso.</p>
        @endif
    @elseif ($account && $account->isUsable())
        <h2>Il tuo Google è collegato</h2>
        <p><span class="ef-badge ef-badge--ok">Collegato</span> a <strong>{{ $account->google_email }}</strong> dal {{ $account->created_at->format('d/m/Y') }}.</p>
        <p class="ef-muted">
            @if ($account->last_synced_at)
                Ultimo controllo del calendario: {{ $account->last_synced_at->isoFormat('D MMMM [alle] HH:mm') }}.
            @else
                Il primo controllo del calendario avverrà entro pochi minuti.
            @endif
            Se sposti o cancelli una call da Google Calendar, il portale se ne accorge da solo.
        </p>
        <div class="ef-actions">
            <form method="post" action="{{ route('manager.google.sync') }}">@csrf
                <button class="ef-btn ef-btn--small" type="submit">Aggiorna ora</button>
            </form>
            <form method="post" action="{{ route('manager.google.disconnect') }}" onsubmit="return confirm('Scollegare Google Calendar? Le nuove call non compariranno più sul tuo calendario.')">@csrf
                <button class="ef-btn ef-btn--ghost ef-btn--small" type="submit">Scollega</button>
            </form>
        </div>
    @else
        <h2>Collega il tuo Google</h2>
        @if ($account)
            <p><span class="ef-badge ef-badge--warn">Da ricollegare</span> Google ha chiuso il collegamento di <strong>{{ $account->google_email }}</strong>. Finché non lo ricolleghi le call non finiscono sul calendario e non hanno il link Meet.</p>
        @else
            <p><span class="ef-badge ef-badge--warn">Non collegato</span></p>
        @endif
        <p><a class="ef-btn" href="{{ route('manager.google.connect') }}">Collega il mio Google</a></p>
        <ol>
            <li>Premi il pulsante: si apre la pagina di Google.</li>
            <li>Scegli il tuo account Gmail.</li>
            <li>Premi <strong>Consenti</strong>, lasciando la casella del calendario attiva. Finito: torni qui.</li>
        </ol>
        <div class="ef-alert" role="note">
            <strong>Se Google mostra «Google non ha verificato questa app»:</strong> è normale, l'app è nostra e usata solo da noi due.
            Premi <strong>Avanzate</strong> (in basso a sinistra), poi <strong>Vai a Effepi Master</strong>, poi <strong>Consenti</strong>.
        </div>
    @endif
</div>

@if (! $configured && $canConfigure)
<div class="ef-card ef-block">
    <h2>Configurazione (una volta sola, la fa Laura)</h2>
    <ol>
        <li>Su <strong>console.cloud.google.com</strong> crea un progetto, per esempio «Effepi Master».</li>
        <li>In «API e servizi» → «Libreria» attiva <strong>Google Calendar API</strong>.</li>
        <li>In «Schermata consenso OAuth» scegli il tipo <strong>Esterno</strong>, compila nome e email, e poi premi <strong>«Pubblica app»</strong> (stato «In produzione»). Se resta in «Test» l'accesso scade dopo 7 giorni.</li>
        <li>In «Credenziali» → «Crea credenziali» → «ID client OAuth» → «Applicazione web». Come <strong>URI di reindirizzamento autorizzato</strong> inserisci esattamente:<br><code>{{ $redirectUri }}</code></li>
        <li>Copia ID client e segreto nel file <code>.env</code> del sito (File Manager di cPanel):<br><code>GOOGLE_CLIENT_ID=…</code><br><code>GOOGLE_CLIENT_SECRET=…</code></li>
        <li>Ricarica questa pagina: comparirà il pulsante «Collega il mio Google». Lo premono Roberto e Stefania, ognuno con il proprio account.</li>
        <li>Per la sincronizzazione automatica serve il cron di cPanel descritto in <code>docs/08-deploy-cpanel.md</code> (una riga, ogni minuto).</li>
    </ol>
</div>
@endif
@endsection
