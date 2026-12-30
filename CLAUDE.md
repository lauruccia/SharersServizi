# Portale Effepi Master (effepimaster.it)

Sito e area riservata di **Effepi Telefonia Srls**, Master Dealer Optima per il Centro Sud.
Serve a tre cose: **acquisire** dealer e agenti (registrazione + videocall), **selezionarli**
(approvazione del back office e invio credenziali), **supportarli** (aree riservate con dati,
ordini, strumenti e materiali).

Obiettivo: **online entro il 1° gennaio 2027**.

## Grafica (26/11/2026)

Stile Optima (colori, layout, Poppins al posto di UniSans), logo Effepi Master originale: vedi `docs/07-design.md`.

## Decisioni prese (12/11/2026)

- **Tutto in Laravel**: home pubblica, aree riservate, ordini, area manager in un'unica app.
  (Le slide del cliente parlano di WordPress su Aruba: superato.)
- **Hosting Serverplan condiviso**, cPanel senza terminale (vedi `docs/08-deploy-cpanel.md`).
  Nessun sito di prova: si pubblica direttamente sul dominio vero.
- **`vendor/` committato** nel repository (sul server non c'è Composer).
- Target, avanzamenti e guadagni arrivano da **import di file Excel/CSV** caricati dai manager.
- I **guadagni si calcolano dal piano compensi** del mese, non si importano.
- SIM Optima: oltre le 40, 2,50 € su **tutte** le SIM dell'ordine.
- **Ordini**: li compilano sia i dealer (per sé) sia gli agenti (per conto di un loro dealer).
- **Assistente virtuale**: al lancio **senza API**, ricerca nelle FAQ di Effepi. Il passaggio a
  un modello linguistico via API è rimandato: il codice va scritto in modo da poterlo sostituire.
- **Anagrafica fiscale** del dealer: la inserisce sempre l'agente, anche per i dealer arrivati dalla home.
  Finché non è completa il dealer **non può ordinare**.
- Al lancio devono funzionare davvero: **Stripe**, **Google Calendar + Meet**,
  **assistente virtuale**, **dati Sharers**.

- **Ruoli** (23/11/2026): superadmin (Laura) > admin (Sharers; Roberto e Stefania) > capoarea >
  agente > dealer. Ognuno vede i dati di chi sta sotto, mai di chi sta sopra; vedi `docs/02`.
- **Credenziali**: dopo l'approvazione parte un'email con nome utente e **password provvisoria**;
  al primo accesso il portale obbliga a cambiarla (deciso da Laura, al posto del link della bozza).

## Stato del codice (26/11/2026)

Laravel 13 (PHP 8.3 o superiore), senza build: CSS e JS scritti a mano in `public/`.

Fatto e coperto da test (66 test):
- gerarchia a cinque ruoli (26/11): scope `visibleTo`, area capoarea in sola lettura, assegnazione agenti ai
  capoarea, creazione accessi interni, regole admin/superadmin. SQL per cPanel: `database/sql/2026_11_26_ruoli_gerarchia.sql`;
- home pubblica con i pulsanti verso `/prenota-call`, unica pagina pubblica: un modulo con la scelta «Sono un dealer/agente» (i campi extra, facoltativi, cambiano col ruolo) e un calendario mensile con i giorni liberi e gli orari (`/videocall/giorni`, `/videocall/orari`); il manager decide dopo la call e la prenotazione della videocall (lun/mer/ven 14–19, slot da 30 minuti,
  manager scelto per regione, niente doppie prenotazioni);
- accesso con nome utente o email, cambio password obbligatorio al primo accesso, password dimenticata;
- area manager: richieste (approva / chiedi informazioni / rifiuta), Promo Dedicate con conto alla
  rovescia, tre prodotti del catalogo Sharers, rete (assegna dealer → agente, nuova password
  provvisoria, sospendi accesso);
- aree dealer e agente con le cinque schede; l'agente vede solo i dealer del suo portafoglio;
- i quattro moduli d'ordine (Optima, SIM altri operatori, Promo Dedicate, generico): prezzi
  ricalcolati dal server (`OrderPricing`, `OrderBuilder`), email a gestioneordini@sharers.it con il
  cliente in copia, elenco ordini per dealer e agente, elenco completo per i manager con
  "Segna pagato". Pagamento: per ora solo bonifico;
- nuova anagrafica dealer compilata dall'agente (nuovo dealer o dealer arrivato dalla home), con i
  quattro documenti in archivio privato; i manager la verificano in "Anagrafiche" e attivano il
  dealer, che da quel momento può ordinare (se non aveva un accesso riceve le credenziali).

- produzione e compensi (26/11): import del ReportDealer (`ProductionImporter`), conteggi per dealer/agente/capoarea/
  ambassador/area con filtro mese-trimestre-anno-intervallo, calcolo compensi (`EarningsCalculator`) dal piano modificabile
  dall'admin, flag "forza calcolo" per riga, extra gare sulla portabilità, schede gestibili nella pagina Rete (dealer, agenti, capoarea, aree, ambassador, accessi interni); l'admin può correggere a mano ogni dato dei contratti, inserirne o escluderne e aggiungere rettifiche ai
  compensi (righe bloccate: l'import non le sovrascrive). SQL per cPanel: `database/sql/2026_11_26_produzione_compensi.sql` e
  poi `database/sql/2026_11_26_rettifiche_e_correzioni.sql`. Dettagli in `docs/05`.
  Richiede `phpoffice/phpspreadsheet` (in `vendor/`, committato).

- calendario call con Google Calendar e Meet (30/11): candidati (call di conoscenza, da `/prenota-call` senza login: i moduli dealer/agente non sono più nella home) e utenti
  registrati (call di allineamento, `/prenota-call`, dati precompilati, una call futura alla volta, annullabile); assegnazione
  per regione; collegamento OAuth dei due Gmail da *Area manager → Google Calendar*. Senza le chiavi Google nel `.env`
  tutto funziona lo stesso, ma senza calendario Google né link Meet. SQL per cPanel: `database/sql/2026_11_30_calendario_google.sql`
  e `database/sql/2026_11_30_sincronizzazione_google.sql`. Sincronizzazione Google → portale (`GoogleSync`, `google:sync` ogni 5 minuti
  con il cron di cPanel): cancellazioni e spostamenti fatti su Google, eventi mancanti. Pagina di collegamento per Roberto e Stefania a
  pulsante unico; le istruzioni di configurazione le vede solo il superadmin. Dettagli e configurazione in `docs/06`.

- pagina **Rete** unica a schede (10/12): dealer, agenti, capoarea, aree, ambassador, accessi interni (`/manager/rete/{scheda}`);
  i vecchi `/manager/elenchi` rimandano qui. Paginazione con vista propria (`resources/views/vendor/pagination/ef.blade.php`).
  «Accedi come» (10/12): l'admin entra nell'area di capoarea, agenti e dealer (il superadmin anche degli admin) dal pulsante
  nel menu «Accesso» della Rete; banner con «Torna al tuo account», avvio e fine nel registro attività, azioni intermedie
  con `impersonator_id`. Nessuna modifica al database.

- **aree riservate** (10/12): la home di dealer, agente e capoarea legge i numeri veri del mese e di oggi da `AreaSummary`
  (passa da `ProductionReport`, quindi rispetta `visibleTo`): compensi, SIM/luce/gas/fibra, prossimo scaglione SIM del dealer,
  dealer fermi, anagrafiche da completare, classifica agenti del capoarea. Mobile: menu a tre linee anche nell'area riservata
  (sotto 1100px), barra in basso per dealer/agente/capoarea (`partials/bottom-nav`), schede che scorrono, tabelle con
  `ef-table--cards` che diventano schede sotto 640px (le etichette le mette `app.js` dai titoli di colonna).
  Conferme con `data-confirm` sui form irreversibili; contatori "da fare" nel menu manager; approvazione di un dealer con scelta
  dell'agente nello stesso passo. Nessuna modifica al database.

- **richieste del cliente dell'11/12** (cartella Drive "EFFEPI MASTER"): Panoramica a schede (Optima, Sharers, Altri operatori
  mobile, Promo Dedicate, Punti Fidelity Card) con fatturato del Master dal 1° gennaio, previsto e perso (stime), target del Master
  e produttività della rete; **Fatture Optima** (`MasterInvoiceImporter`, invito Optima → Effepi, formato "Effepi Telefonia.xlsx");
  **Target** mensili del Master e degli agenti; **Compensi agenti** (`AgentPlan` in `settings`, `AgentEarnings`: fisso, provvigioni a
  fasce per prodotto, bonus, premio trimestrale) con vista nell'area agente; regime di fatturazione sull'agente (`BillingCalculator`
  per gli inviti); listino SIM altri operatori a 5 operatori con minimo 50; il back office può ordinare per un dealer; telefono
  obbligatorio nel «Nuovo capoarea». SQL per cPanel: `database/sql/2026_12_11_target_fatture_agenti.sql`.
  Sharers visibile dal 22/12/2026 con i link a sharers.it e sharers.it/admin
  (gestione store dei negozi), `effepi.links`; `dealers.has_sharers_store` (spunta in Rete) decide chi vede «Gestisci il tuo store».

- **anagrafica dealer ampliata e linee di business** (30/12): titolare, data di nascita, dipendenti, competitor con attivazioni mensili
  (luce, SIM, fibra), regione e comune nell'anagrafica dell'agente e nella finestra «Gestisci» (`DealerProfile`: regole uniche);
  linee `line_optima`, `line_sharers`, `line_operators` sul dealer, a mano o attivate da sole da contratti, ordini e Sharers
  (`Dealer::activateLine`). Filtri di *Rete → Dealer* in `DealerFilters` (linea, agente, regione, area; «SIM» = Optima o altri operatori;
  con una linea scelta l'agente è quello di quella linea), stessi filtri per l'esportazione Excel/CSV (`DealerExport`, solo back office,
  scritta nel registro attività). SQL per cPanel (prima dei file): `database/sql/2026_12_30_anagrafica_dealer_linee.sql`.
  In Rete si spuntano i dealer e si esportano solo quelli (`network.export-selected`; la scelta resta tra le pagine, `sessionStorage`).
  Linee aggiunte dal back office (`BusinessLine`, chiave `altra-{id}`, tabella `business_line_dealer`): elenco completo in
  `BusinessLine::options()`, filtri in `DealerFilters::lines()`; *Rete → Agenti* si filtra per linea dei dealer seguiti (`AgentLines`).
  SQL per cPanel (prima dei file): `database/sql/2026_12_30_linee_di_business.sql`.

- **promo riservate** (30/12): `promos.audience` (JSON, null = tutti; regole in `App\Support\PromoAudience`): chi la vede (dealer, agenti,
  capoarea), store Sharers sì/no, linee di business, regioni/aree/capoarea/agenti/dealer. I criteri diversi valgono insieme, dentro lo
  stesso gruppo ne basta uno. Pagine, conteggi, carrello e riordino passano da `PromoBoard`: mai leggere `Promo::active()` per mostrare
  o ordinare. Back office: tabella con filtri, azioni su più promo, modifica, ripubblicazione; `/promo` per dealer, agenti e capoarea.
  SQL per cPanel (prima dei file): `database/sql/2026_12_30_promo_destinatari.sql`.

- **piani compensi componibili** (16/12): un solo modello per dealer Optima, dealer altri operatori e agenti
  (`PayPlan` → `PayPlanItem` voci con servizi, clienti, codici offerta, portabilità, unità, gruppo di conteggio, scaglione
  retroattivo o progressivo, maggiorazioni a pezzo → `PayPlanTier` da/a, € a pezzo, + MNP, premio una tantum;
  `PayPlanAssignment` tutti/regione/area/capoarea/agente/dealer). Calcolo in `PlanEngine`, scelta del piano in `PlanResolver`:
  vince il piano principale più mirato (dealer > agente > capoarea > area > regione > tutti; a parità il mese di inizio più recente),
  i piani "aggiuntivi" si sommano (regola scelta da Laura il 16/12). Costruttore in *Area manager → Piani compensi*
  (`/manager/piani-compensi`). I vecchi piani (`commission_plans`, `compensation_tiers`, setting `agent_plan`) li converte
  `LegacyPlanImporter` una volta sola (migrazione o primo uso dopo lo SQL); le vecchie tabelle restano solo come storico.
  SQL per cPanel: `database/sql/2026_12_16_piani_compensi.sql`.

- **compensi dei capoarea** (22/12): piano dal file del cliente (`AreaHeadPlanSeed`, `PayPlan` di tipo `area_head`, da dicembre 2026),
  calcolo in `AreaHeadEarnings` (motore comune con gli agenti: `NetworkEarnings`), target del capoarea o somma dei suoi agenti,
  pagina *Compensi capoarea*, home del capoarea, avanzamento scaglioni, margine del Master.
  SQL per cPanel (prima dei file): `database/sql/2026_12_22_target_capoarea.sql`. Dettagli in `docs/05`.

- **avanzamento scaglioni** (16/12): pagina `/avanzamento-scaglioni` (`TierProgress`, `TierProgressController`) per tutti i ruoli
  con `visibleTo`: per ogni dealer e voce a scaglioni dei suoi piani (Optima e altri operatori) pezzi fatti, scaglione attuale,
  prossimo, pezzi mancanti e quanto rende in più sulle pratiche già fatte; per gli agenti le fasce del piano agenti
  (`AgentEarnings` → `progress`). Riquadro "Vicini allo scaglione successivo" nelle home di agente e capoarea. Nessuna modifica al database.

- **extra gare mirate e inviti in un file** (16/12): `contests.participants` (regole come i piani: regioni, aree, capoarea,
  agenti, dealer; vuoto = tutti; `App\Support\Audience`), la gara la vede solo chi ha dealer in gara; riepilogo Excel/CSV degli
  inviti a fatturare di tutti i dealer del mese (`invites.dealers-month`, dalla pagina Produzione) e link Excel/CSV accanto a
  ogni mese nella pagina del dealer. SQL per cPanel: `database/sql/2026_12_16_gare_partecipanti.sql`.

- **invio inviti a fatturare ai dealer** (16/12): *Area manager → Produzione → Inviti a fatturare ai dealer*: l'admin sceglie il
  mese, apre l'anteprima e clicca Invia. Si salva una copia del documento (`billing_invite_sends.payload`, uno per dealer e mese,
  reinvio = nuova versione); il dealer lo vede in `/inviti-a-fatturare` (prima dell'invio vede il calcolo come provvisorio, decisione del 17/12), lo riceve per
  email (`BillingInviteMail`) e l'admin lo manda su WhatsApp con un link wa.me già compilato (nessuna API). Documento sul modello
  Optima: layout della fattura, dettaglio per contratto (`PlanEngine` → `by_ref`), diciture del regime (`BillingCalculator::invoiceNotes`,
  nuovo regime `ritenuta_ordinaria` 23% sul 50%). SQL per cPanel: `database/sql/2026_12_16_inviti_a_fatturare_inviati.sql`.

- **export ordini per la fatturazione** (16/12): *Area manager → Ordini → Esporta per la fatturazione*: periodo, anteprima con
  imponibile/IVA e avvisi sui dati fiscali mancanti, Excel (fogli Ordini e Righe) o CSV; gli ordini scaricati risultano esportati
  e non ricompaiono. IVA da `effepi.invoicing` (art. 74 per Optima e altri operatori). Dettagli in `docs/04`.
  SQL per cPanel: `database/sql/2026_12_16_ordini_esportati_fatturazione.sql`.

- **guadagni del Master** (21/12): piano compensi del Master dal file "PIANO COMPENSI EFFEPI MASTER.xlsx" (Optima → Effepi, canale
  negozio): energy, fibra, SIM 4,95/6,95 in nuova attivazione e MNP, tre fasce (senza target, 100%, 135%) sul target totale del Master
  del mese, linea per linea, applicate a tutti i pezzi. `MasterPlan` (versioni per mese in `settings.master_plan`, modificabili in
  *Piani compensi e listini → Piano del Master*) e `MasterEarnings` (pezzi di tutta la rete, previsto con l'85% delle pratiche in
  lavorazione, perso sotto il 100%, margine dopo i compensi di dealer e agenti, confronto con le fatture Optima). Pagina
  `/manager/guadagni-master` (*Produzione → Guadagni del Master*) e Panoramica: **solo superadmin e admin**. Dettagli e
  interpretazioni da confermare in `docs/05` e `docs/10`. Nessuna modifica al database.

- **ordini come negozio online** (21/12): catalogo unico `/ordini/nuovo`, carrello in sessione (`OrderCart`), cassa con
  consegna strutturata e riepilogo, un ordine per tipo con lo stesso `cart_ref`, stati di spedizione, Riordina, filtri manager,
  protezione dai doppi invii, Stripe Checkout spento senza `STRIPE_SECRET`. Dettagli in `docs/04` e `docs/06`.
  SQL per cPanel: `database/sql/2026_12_21_ordini_carrello.sql`.

- **correzioni del cliente** (22/12, file "panoramica 21.12.docx"): fibra con portabilità = attivazione + 20 € da dicembre 2026
  (`FibraPortabilityFix`, gira da solo una volta al primo uso dei piani: il piano dealer Optima si divide in "fino a novembre 2026" e
  "da dicembre 2026"); regione a scelta da elenco nella Rete (`App\Support\Region`, 20 regioni) e calendario call che si carica per
  tutte le regioni; allegati dell'anagrafica conservati quando un campo è sbagliato (`RegistryDrafts`, archivio privato, 24 ore).
  Nessuna modifica al database.

- **richieste del cliente** (22/12, cartella Drive "EFFEPI MASTER"):
  - home del dealer con telefono dell'agente e *Vai a Optimaster – Comparatore bollette – Ordina adesso*; il comparatore dal 30/12
    è una pagina del portale (vedi sotto);
  - segnalazioni anche su Optima e Fidelity Card, con filtro per tipo;
  - ordine pagato (segnato a mano o con Stripe): email a `effepi.mail.orders` (`OrderPaidNotifier`) e avviso "Da preparare e spedire";
  - (30/12) nella Rete si chiama «Agente Sharers e altri operatori»; cambiare l'agente Optima chiede conferma e il registro attività salva prima e dopo;
  - agente degli altri prodotti: `dealers.products_agent_mode` (same/none/other) + `products_agent_id`; `Dealer::agentForOrder($type)` decide
    l'agente dell'ordine. Produzione, target e compensi Optima restano su `agent_id`;
  - *Invio documenti per contratti*: `ContractRequest` (IBAN cifrato, file in archivio privato, li vedono solo il dealer e il back office,
    cancellabili a pratica chiusa), `CustomerCall` per la chiamata QCC dopo 48 ore lavorative; l'email è solo un avviso senza dati del cliente;
  - *Produzione → Storni*: righe negative di fatture Optima e inviti ai dealer (`ReversalReport`), due conti che non si sommano; il mese è quello dell'invito, non della stipula;
  - Panoramica Optima con filtri per produzione, regione e agente (valgono per la parte "Il periodo");
  - Sharers e Fidelity Card: dati da file con scelta delle colonne (`DataFileImporter`) o a mano, *Vendite → Dati Sharers / Dati Fidelity Card*
    (Fidelity Card in sospeso dal 23/12/2026: nascosta con `effepi.hidden_services`, si riattiva togliendo `'fidelity'` da lì);
    1% dell'imponibile Sharers all'agente degli altri prodotti (`SharersReport`, `effepi.sharers.agent_rate`), nei compensi e nell'invito.
  SQL per cPanel: `database/sql/2026_12_22_richieste_cliente.sql`.

- **storni nei compensi e capoarea** (22/12, deciso da Laura): lo storno dell'invito Optima → Effepi toglie, nel mese dell'invito, il compenso
  che il contratto aveva dato nel mese di stipula (`InviteReversals`: dealer, provvigione a pezzo di agente e capoarea, tariffa del Master).
  Un contratto annullato nel ReportDealer dopo essere stato fatturato resta contato nel suo mese (`keepBilled`). Regole in `docs/05`.
  Se gli storni superano i compensi del mese, l'invito è a zero e la differenza passa al mese dopo (23/12, `BillingInvite::finish`).
  Il capoarea ordina per tutti i dealer dei suoi agenti, ha il regime fiscale e il suo invito a fatturare; gli inviti si inviano anche ad
  agenti e capoarea (`billing_invite_sends.agent_id` / `area_head_id`, *Produzione → Inviti a fatturare*, schede).
  SQL per cPanel (prima dei file): `database/sql/2026_12_22_inviti_agenti_capoarea.sql`.

- **dashboard del cliente nel portale** (23/12, dagli HTML e dai disegni della cartella Drive; Fidelity Card esclusa):
  - *Produzione → Analisi portafoglio* (`/manager/analisi`, solo back office) e *Analisi punto vendita* (`/analisi-punto-vendita`, back office,
    capoarea, agenti e dealer con `visibleTo`; importi di Effepi e note interne li riceve solo il back office). Calcoli in `PortfolioAnalysis`
    (stati e azioni proposte), grafici in `public/js/analisi-*.js`;
  - storico prima del portale in `history_shops`, `history_months`, `history_totals`: `PortfolioHistory` lo unisce ai dati del portale
    (i mesi coperti dallo storico non si sommano agli inviti caricati). Abbinamento negozio → dealer per nome o a mano (`/manager/analisi/negozi`);
  - **i dati storici del cliente non vanno mai nel repository** (è pubblico): si caricano con un file SQL a parte;
  - Panoramica Optima: «Produttività della rete» per capoarea, agenti o dealer (`NetworkProductivity`); Panoramica Sharers: target del mese
    (`settings.sharers_targets`), siti dei clienti e ordini dai siti (`SharersSitesReport`), da file o a mano in *Dati Sharers*.
  SQL per cPanel (prima dei file): `database/sql/2026_12_23_storico_e_siti_sharers.sql`. Dettagli in `docs/05`.

- **fisso degli agenti a fasce** (30/12): da dicembre 2026 il fisso dipende dal target di luce e gas (`params.fixed_tiers` del piano agenti,
  `AgentPlan::fixed`); `AgentFixedTiers` divide il piano una volta al primo uso. Dettagli in `docs/05`. Nessuna modifica al database.

- **comparatore bollette nel portale** (30/12): la pagina del cliente ("Super Casa Smart") è `comparator/index` + `public/js/comparatore.js` + `public/css/comparatore.css`
  (tutto sotto `.bc`). Le formule sono del cliente e stanno in due posti, da cambiare insieme: anteprima nel browser (`comparatore.js`) e calcolo valido
  sul server (`BillComparator`). PUN, PSV e tariffe in `ComparatorRates` (`settings.comparator_rates`; senza salvataggi valgono i numeri del file del
  cliente), modificabili in *Vendite → Prezzi del comparatore* (numerino nel menu quando manca il mese scorso). Confronti salvati in `bill_comparisons`
  (`BillComparison`, `visibleTo`; il telefono del cliente solo ad autore, dealer e back office): stampa, WhatsApp con link wa.me, passaggio al contratto
  (`contracts.create?confronto=ID`, solo il dealer). SQL per cPanel (prima dei file): `database/sql/2026_12_30_confronti_bollette.sql`.

Non ancora fatto: collegamento automatico con sharers.it (iscritti e acquisti si caricano da file),
supplemento SIM Optima oltre le 40 nel piano compensi.
Dove mancano i dati le aree mostrano "—".

Dove mettere le mani:
- `config/effepi.php`: regioni, manager per regione, orari videocall, durate promo, prezzi, email, link;
- `app/Services/VideocallSlots.php` e `CalendarGateway.php`: orari liberi; `GoogleCalendar` (attiva se nel `.env` ci sono
  le chiavi Google) o `LocalCalendar` (senza link Meet);
- `app/Models/Promo.php` (`scopeActive`): un'offerta è visibile solo tra inizio e fine, quindi sparisce
  da sola senza cron; il conto alla rovescia in `public/js/app.js` parte dall'ora del server;
- `database/sql/`: SQL per phpMyAdmin, uno per ogni modifica al database.

## Vincoli fissi

- Sul server non c'è terminale né SSH: mai proporre comandi da eseguire in produzione
  (`php artisan`, `composer`, `npm`). Manutenzione = pulsanti nell'area manager o cron di cPanel.
- In produzione **niente `php artisan migrate`**: ogni modifica al database va consegnata anche
  come SQL per phpMyAdmin (MySQL/MariaDB), con la riga per la tabella `migrations`.
- Niente build sul server: gli asset compilati vanno committati oppure si evita la build.
- Niente worker di coda: email e lavori lenti in modo sincrono o con lo scheduler via cron.
- **Git**: non committare e non pushare finché Laura non lo dice esplicitamente.
  Nei messaggi di commit e nelle PR nessun riferimento a Claude (niente Co-Authored-By,
  niente righe di attribuzione).
- Testi dell'interfaccia in italiano. Codice (classi, tabelle, colonne) in inglese.

## Convenzioni

- Cinque ruoli: `superadmin`, `admin`, `capoarea`, `agent`, `dealer`. Ognuno vede **solo chi sta sotto di lui**:
  ogni query va filtrata lato server con lo scope `visibleTo($user)` (mai solo in vista).
  Back office = `admin` + `superadmin` (`User::isBackOffice()`); le route `/manager/...` sono solo per loro.
- Importi in centesimi (interi) o `decimal(10,2)`, mai float. Fuso orario `Europe/Rome`.
- Le regole di prezzo stanno in una sola classe/config (vedi `docs/04`), non sparse nelle viste:
  il calcolo lato browser è solo un'anteprima, il totale valido è quello ricalcolato dal server.
- File caricati (documenti dealer, materiali) fuori dalla cartella pubblica, serviti da route
  con controllo dei permessi.
- Ogni azione dei manager (approvazioni, promo, import) registra **chi l'ha fatta e quando**.

## Documenti

| File | Contenuto |
|---|---|
| `docs/01-requisiti.md` | Schermate e funzioni, una per una |
| `docs/02-ruoli-e-flussi.md` | Ruoli, permessi, flusso registrazione → credenziali, email |
| `docs/03-modello-dati.md` | Tabelle e relazioni proposte |
| `docs/04-ordini-e-prezzi.md` | Moduli d'ordine e regole di calcolo |
| `docs/05-import-dati.md` | Import Excel/CSV di target, avanzamenti, guadagni, Sharers |
| `docs/06-integrazioni.md` | Stripe, Google Calendar/Meet, assistente, email |
| `docs/07-design.md` | Colori, font, componenti della bozza |
| `docs/08-deploy-cpanel.md` | Pubblicazione e aggiornamento su cPanel |
| `docs/09-roadmap.md` | Fasi di lavoro fino al 1° gennaio |
| `docs/10-domande-aperte.md` | Cosa manca dal cliente e cosa va deciso |

Fonti: `Effepi_Master_bozza_sito.pdf` (23 schermate), `Effepi_Master_progetto_sito.pptx`,
mockup HTML "Area dealer" (nel Project "SharersServizi" su Claude). La bozza è dimostrativa:
dati, foto e prezzi sono in parte segnaposto.

- **testate compatte** (30/12): nelle aree riservate titolo, schede e pulsanti stanno su una riga (`.cr-head`), le spiegazioni lunghe
  nella finestra «Come funziona» (`<x-page-help>`), avvisi e schede in `.cr-netbar`. Le pagine nuove usano gli stessi blocchi. Nessuna modifica al database.
