{{-- Domande frequenti: solo fatti già stabiliti (orari videocall, regioni, flusso di approvazione). --}}
<section class="ef-section ef-soft" id="domande" aria-labelledby="faq-title">
    <div class="ef-wrap ef-narrow-lg">
        <div class="ef-eyebrow">Hai un dubbio?</div>
        <h2 id="faq-title">Domande frequenti</h2>
        <div class="ef-faqs">
            <details class="ef-faq"><summary>Chi può diventare dealer?</summary>
                <p>Lavoriamo con negozi di telefonia multibrand, specialisti dell'energia, CAF e agenzie immobiliari.</p></details>
            <details class="ef-faq"><summary>In quali regioni siete presenti?</summary>
                <p>{{ implode(', ', array_slice($regions, 0, -1)) }} e {{ end($regions) }}.</p></details>
            <details class="ef-faq"><summary>Come funziona la videocall?</summary>
                <p>La prenoti dalla pagina «Prenota una call». Ci vediamo su Google Meet per circa 30 minuti, il lunedì, il mercoledì e il venerdì dalle 14 alle 19.</p></details>
            <details class="ef-faq"><summary>Cosa succede dopo la registrazione?</summary>
                <p>Dopo la videocall il nostro team valuta la richiesta. Se è approvata, ricevi via email le credenziali per l'area riservata e al primo accesso scegli la tua password.</p></details>
            <details class="ef-faq"><summary>Come faccio a ordinare?</summary>
                <p>Prima registrati e fai la videocall di presentazione. Dopo l'approvazione ricevi le credenziali per la tua area riservata. Appena i tuoi dati fiscali e i documenti sono completi, puoi ordinare SIM e prodotti direttamente dal portale.</p></details>
            <details class="ef-faq"><summary>Posso collaborare anche come agente?</summary>
                <p>Sì. Se conosci bene i negozi della tua zona, prenota una call come agente: ti affianchiamo nel costruire la tua rete sul territorio.</p></details>
        </div>
        <p style="margin-top:24px"><a class="ef-btn" href="{{ route('appointments.index') }}">Prenota una call</a></p>
    </div>
</section>
