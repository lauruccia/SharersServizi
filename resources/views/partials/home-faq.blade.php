{{-- Domande frequenti: solo fatti già stabiliti (orari videocall, regioni, flusso di approvazione). --}}
<section class="en-section en-tone" id="domande" aria-labelledby="faq-title">
    <div class="en-wrap en-faqgrid">
        <div>
            <div class="en-eyebrow">Domande frequenti</div>
            <h2 id="faq-title">Prima di iniziare</h2>
            <p class="en-lead">Le informazioni essenziali. Se hai un dubbio specifico, ci trovi ai recapiti qui sotto.</p>
            <a class="ef-link" href="mailto:{{ config('effepi.mail.info') }}">Scrivici una domanda</a>
        </div>
        <div class="en-faqs">
            <details class="en-faq"><summary>Chi può diventare dealer?</summary>
                <p>Lavoriamo con negozi di telefonia multibrand, specialisti dell'energia, CAF e agenzie immobiliari.</p></details>
            <details class="en-faq"><summary>In quali regioni siete presenti?</summary>
                <p>{{ implode(', ', array_slice($regions, 0, -1)) }} e {{ end($regions) }}.</p></details>
            <details class="en-faq"><summary>Come funziona la videocall?</summary>
                <p>La prenoti dalla pagina «Prenota una call». Ci vediamo su Google Meet per circa 30 minuti, il lunedì, il mercoledì e il venerdì dalle 14 alle 19.</p></details>
            <details class="en-faq"><summary>Cosa succede dopo la registrazione?</summary>
                <p>Dopo la videocall il nostro team valuta la richiesta. Se è approvata, ricevi via email le credenziali per l'area riservata e al primo accesso scegli la tua password.</p></details>
            <details class="en-faq"><summary>Come faccio a ordinare?</summary>
                <p>Prima registrati e fai la videocall di presentazione. Dopo l'approvazione ricevi le credenziali per la tua area riservata. Appena i tuoi dati fiscali e i documenti sono completi, puoi ordinare SIM e prodotti direttamente dal portale.</p></details>
            <details class="en-faq"><summary>Posso collaborare anche come agente?</summary>
                <p>Sì. Se conosci bene i negozi della tua zona, prenota una call come agente: ti affianchiamo nel costruire la tua rete sul territorio.</p></details>
        </div>
    </div>
</section>
