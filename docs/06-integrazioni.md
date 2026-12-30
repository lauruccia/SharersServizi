# Integrazioni

Tutte e quattro devono funzionare al lancio. Chiavi e credenziali solo nel file `.env`, mai nel repository.

## Stripe (pagamento con carta negli ordini)

**Stato (21/12/2026): scritto e coperto da test, spento finché nel `.env` manca `STRIPE_SECRET`.** Senza libreria (API REST
con `Http`, `App\Services\StripeCheckout`). Per accenderlo: `STRIPE_SECRET=sk_live_...` e `STRIPE_WEBHOOK_SECRET=whsec_...`
nel `.env`; su Stripe un webhook in formato Snapshot (non Thin) verso `https://fpmaster.it/stripe/webhook` con gli eventi `checkout.session.completed` e
`checkout.session.async_payment_succeeded`. L'ordine risulta pagato solo dopo una verifica lato server (rilettura della sessione
al ritorno o webhook firmato) e se l'importo torna. La carta non si offre per i carrelli con trasporto "da quantificare" (promo).

- **Stripe Checkout** (pagina di pagamento ospitata da Stripe): nessun dato di carta sul sito.
- Flusso: invio ordine → ordine salvato `in_attesa` → reindirizzamento a Checkout →
  **webhook** `checkout.session.completed` → ordine `pagato` → email a gestioneordini@ e al cliente.
- L'URL del webhook va escluso dalla protezione CSRF e verificato con la firma di Stripe.
- Con bonifico: email subito con le coordinate; il pagamento lo segna a mano un manager.
- Serve dal cliente: account Stripe intestato alla società giusta (Effepi o Sharers? gli ordini
  vanno a gestioneordini@sharers.it), chiavi di test e di produzione.

## Google Calendar e Meet (call con Roberto e Stefania)

**Stato (30/11/2026): scritto e coperto da test; manca solo la configurazione Google** (vedi sotto).
Calendario nativo in Laravel, non Calendly: gli slot e le prenotazioni stanno nel portale, Google è usato per
la disponibilità reale e per creare l'evento con il link Meet.

Regole (decise da Laura):
- **Due tipi di call, scelti dal sistema**: il candidato (da `/prenota-call` senza accesso, con i soli dati essenziali: nome, negozio, telefono, email, regione) prenota la
  *call di conoscenza*; dealer, agenti e capoarea già registrati prenotano la *call di allineamento* dalla stessa
  pagina `/prenota-call` (unica pagina pubblica di prenotazione: da loggati vedono i loro dati), con nome, email, telefono e regione già compilati. L'utente non sceglie il tipo.
- **Chi la fa**: per regione, da `config/effepi.php` (Stefania: Lazio e Sardegna; Roberto: le altre otto).
  Per gli utenti registrati la regione viene dalla loro scheda (dealer, agente o capoarea); se manca o non è una regione la si chiede.
  Le regioni fuori dall'elenco pubblico (es. Campania) vanno al manager predefinito.
- **Quando**: lunedì, mercoledì e venerdì, 14–19, slot da 30 minuti (stesse regole per i due tipi: un orario preso
  da un candidato non è più libero per un utente registrato e viceversa).
- Un utente registrato ha **una sola call futura alla volta**; può annullarla dalla stessa pagina (l'orario torna libero,
  l'evento sparisce da Google e il manager riceve un'email).

Come funziona:
- Ogni manager preme **«Collega il mio Google»** in *Area manager → Google Calendar*: autorizzazione OAuth una tantum,
  token di aggiornamento salvato **cifrato** (`google_accounts`). Se Google lo revoca, compare «Da ricollegare» e un
  avviso nella pagina delle richieste.
- Gli orari occupati si leggono dal calendario principale del manager (*freeBusy*, sola disponibilità, non i titoli).
- Alla prenotazione si crea l'evento con conferenza Meet e l'utente come invitato; si salvano `google_event_id` e `meet_url`.
  Google manda l'invito e i suoi promemoria: il portale **non ha cron per i promemoria**.
- **Sincronizzazione Google → portale** (`GoogleSync`, comando `google:sync`, ogni 5 minuti dallo scheduler, più subito dopo il collegamento
  e con il pulsante «Aggiorna ora»): se il manager **cancella** l'evento su Google la call si annulla nel portale (utenti registrati: `annullato`;
  candidati: `meeting_cancelled_at`, con avviso nell'elenco richieste) e l'orario torna libero; se lo **sposta**, il portale prende il nuovo orario;
  se la call era stata prenotata **senza Google** (non collegato o non raggiungibile) l'evento con il link Meet si crea al passaggio successivo
  (le prenotazioni di meno di 2 minuti si lasciano stare per non duplicare). Google manda da solo gli avvisi agli invitati. Richiede il cron di cPanel
  (`docs/08-deploy-cpanel.md`); senza cron il portale funziona lo stesso, ma cancellazioni e spostamenti fatti su Google si vedono solo con «Aggiorna ora».
- **Niente doppie prenotazioni**: alla conferma l'orario si ricontrolla su database e su Google dentro una transazione che blocca il manager
  (`VideocallSlots::lockManager`), quindi due persone che prenotano nello stesso istante non prendono lo stesso slot.
- **Mai bloccante**: se il manager non ha collegato Google, o Google non risponde, la prenotazione resta valida,
  l'email al manager dice di creare a mano evento e link, e nel log (`storage/logs`) resta una riga di avviso.
- Nessuna libreria Google: solo chiamate HTTP con il client di Laravel, quindi niente Composer sul server.
  Codice: `app/Services/GoogleOAuth.php`, `GoogleCalendar.php` (implementa `CalendarGateway`), `VideocallSlots.php`,
  `AppointmentController.php`, `Manager/GoogleController.php`.

Configurazione (una volta sola, Laura):
1. console.cloud.google.com → nuovo progetto → attivare **Google Calendar API**.
2. Schermata consenso OAuth: tipo *Esterno*, poi **«Pubblica app»** (in stato *Test* l'accesso scade dopo 7 giorni).
   L'app resta «non verificata»: va bene per due account, l'avviso si supera con «Avanzate».
3. Credenziali → ID client OAuth → *Applicazione web* → URI di reindirizzamento: `https://<dominio>/manager/google/callback`.
4. Nel `.env` del sito: `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET` (e `GOOGLE_REDIRECT_URI` solo se diverso da quello sopra).
5. Roberto e Stefania entrano in *Area manager → Google Calendar* e premono «Collega il mio Google».
Lo scope richiesto è `https://www.googleapis.com/auth/calendar` (modificabile in `config/services.php`).

SQL per cPanel, in quest'ordine: `database/sql/2026_11_30_calendario_google.sql` (tabelle `google_accounts` e `appointments`) e poi
`database/sql/2026_11_30_sincronizzazione_google.sql` (colonne `last_synced_at` e `meeting_cancelled_at`).

Pagina di collegamento: Roberto e Stefania vedono solo il pulsante «Collega il mio Google» (tre passi e l'avviso «app non verificata» spiegato);
le istruzioni di configurazione le vede solo il superadmin. Il banner nell'area manager porta direttamente alla pagina di Google.
Se nella pagina di Google si toglie la spunta del calendario il collegamento viene rifiutato con un messaggio chiaro.

Ancora da fare / da decidere: festività e giorni di chiusura, spostamento (oggi si annulla e si riprenota),
elenco delle call per i manager (oggi le vedono su Google Calendar e nelle email).

## Assistente virtuale ("Chiedi all'assistente")

- Risponde **solo** a partire dalle domande frequenti e dai materiali caricati da Effepi; se non
  trova la risposta rimanda alla segnalazione (dealer) o al back office (agente).
- **Deciso il 12/11/2026: al lancio senza API.** L'assistente cerca nelle FAQ di Effepi e
  mostra le risposte più vicine alla domanda (ricerca per parole, senza accenti e senza parole
  vuote, con parole chiave aggiuntive che i manager possono associare a ogni FAQ).
  Nessun risultato → invito ad aprire una segnalazione.
- **Più avanti**: modello linguistico via API con le FAQ come unica fonte. Per non riscrivere
  nulla, la logica sta dietro un'unica interfaccia (es. `AssistantResponder`) con oggi
  l'implementazione "ricerca FAQ" e domani quella "API". Quando si farà serviranno: fornitore,
  chiave in `.env`, limite di domande per utente, tetto di spesa; chiamata sempre dal server.
- Testo "Assistente virtuale automatico" sempre visibile (già in bozza), registro
  delle domande per arricchire le FAQ, nessun dato personale inviato a servizi esterni.

## Dati Sharers

Iscritti e ordini dei siti dei negozi. Al lancio via import di file (`05-import-dati.md`);
collegamento diretto solo se sharers.it lo consente.

## Email

SMTP delle caselle del dominio. Invio sincrono (nessun worker): messaggi brevi, allegati
dell'anagrafica con limite di dimensione, oppure link protetto ai documenti al posto degli allegati.

## Link esterni (modificabili dai manager)

Optimaster · Comparatore bollette · sharers.it · rapicom.it
