# Moduli d'ordine e regole di prezzo

Tutti gli ordini vanno a **gestioneordini@sharers.it** con copia all'email del cliente.
Pagamento: bonifico o carta (Stripe). "La merce verrà evasa solo alla ricezione del pagamento."

Campi comuni: ragione sociale, indirizzo di consegna, email cliente, agente (precompilato),
data ordine, modalità di pagamento, note.

**Chi ordina (deciso il 12/11/2026)**: dealer e agenti.
- Il *dealer* ordina per sé: ragione sociale, indirizzo ed email precompilati dalla sua
  anagrafica; il campo "Agente" mostra il suo agente di riferimento, non modificabile.
  Può ordinare solo se la sua anagrafica fiscale è completa.
- L'*agente* ordina per conto di un suo dealer: lo sceglie da un elenco limitato al proprio
  portafoglio (solo quelli con anagrafica completa) e i dati si compilano di conseguenza;
  "Agente" è lui stesso.

## 1. Ordine Optima (p. 17)

**Plafond ricariche** — importo da 100 € a 1.500 € (elenco a tendina; tagli da definire):
- sconto **4%** fino a 300 €, **6%** oltre → costo = importo − sconto.
- Operazione non soggetta a IVA (art. 74 DPR 633/72).

**SIM Optima** — quantità in **multipli di 20**:
- **3,50 €** a SIM fino a 40 SIM, **2,50 €** a SIM oltre le 40.
- **Confermato (12/11/2026)**: oltre le 40 il prezzo di 2,50 € vale per **tutte** le SIM
  dell'ordine. Esempi: 20 SIM = 70 €, 40 SIM = 140 €, 60 SIM = 150 €, 80 SIM = 200 €.
  Nota: 60 SIM costano poco più di 40; è voluto.

**Trasporto**: 6,00 € se ci sono SIM (non soggetto a IVA, art. 74); nessuna spedizione per il
solo plafond.

## 2. Ordine SIM altri operatori (p. 18)

Dal 15/12/2026 il listino si gestisce dal back office (menu Vendite → **Listino altri operatori**, tabelle
`other_operators` e `other_operator_tiers`): quanti operatori e quanti scaglioni si vuole. Per ogni operatore: pacchetti
ordinabili e scaglioni "da N pezzi" con prezzo al dealer, costo Effepi e margine agente; vale lo scaglione più alto con
"da" ≤ pezzi dell'operatore nell'ordine, su tutte le SIM del pacchetto. Sulla riga d'ordine restano `other_operator_id`,
`cost` e `agent_margin` del momento: il margine entra nei compensi dell'agente del dealer (mese dell'ordine).
Un operatore con ordini non si elimina, si disattiva.

Listino di partenza (cliente, 11/12/2026, Panoramica.docx), pacchetti da 50, 75, 100, 150, 200 pezzi:

| Operatore | 50 pz | oltre 50 | Costo Effepi | Margine agente (50 / oltre) |
|---|---|---|---|---|
| Daily Telecom | 9,00 € | 8,50 € | 6,50 € | 1,00 / 1,00 € |
| Italia Power | 9,00 € | 8,50 € | 6,00 € | 1,00 / 1,00 € |
| E-mobile | 9,00 € | 8,50 € | 6,50 € | 1,00 / 1,00 € |
| Iliad | 12,50 € | 12,00 € | 8,00 € | 2,00 / 2,00 € |
| 1mobile | 5,00 € | 4,50 € | 3,50 € | 1,00 / 0,50 € |

Trasporto: **8,00 € per ordine** (articolo NS74). Non soggetto a IVA (art. 74).
Costo Effepi e margine agente non vanno mai nel browser del dealer (`OtherOperator::forBrowser()` manda solo i prezzi):
servono ai report del back office (Panoramica → Altri operatori mobile) e ai compensi agenti.
⚠️ Da confermare: la fascia "oltre 50" si conta sui pezzi del singolo operatore (così è implementato); 1mobile oltre 50 = 4,50 €
(nel documento "4.5.00").

## 3. Ordine Promo Dedicate (p. 19)

Prodotto e prezzo arrivano dalla promo: l'utente inserisce solo i pezzi. "+ Aggiungi un'altra
offerta" per più righe. Prezzi IVA compresa. Spese di trasporto: campo nella bozza, regola di
calcolo da definire (slide: "pesi dei prodotti e listino SpediamoPro"). Una promo scaduta non è
più ordinabile: il controllo va rifatto dal server all'invio.

## 4. Ordine generico (p. 20)

Cinque righe libere (quantità, descrizione, importo unitario IVA compresa), tipo di merce
(elenco da definire), spese di trasporto, totale IVA compresa.
⚠️ Chi inserisce prezzo e trasporto? Se li scrive il dealer serve una regola o un controllo.

## Come è stato costruito (12/11/2026)

- Plafond: tagli proposti 100–1.000 a passi di 100, poi 1.200 e 1.500 (`config/effepi.php`,
  da confermare). SIM Optima: fino a 400 per ordine.
- Promo Dedicate e ordine generico: il trasporto **non viene calcolato**; ordine ed email
  riportano "da quantificare" e il totale è indicato come "trasporto escluso".
- Ordine generico: prezzo e descrizione li scrive chi ordina; "Tipo di merce" è un campo libero.
- Pagamento: solo bonifico. La carta comparirà quando Stripe sarà collegato
  (`effepi.payment_methods`). Le coordinate bancarie si impostano nel `.env`
  (`EFFEPI_BANK_HOLDER`, `EFFEPI_BANK_IBAN`); finché mancano, l'ordine dice che le comunica il back office.
- Numero d'ordine: `ORD-anno-progressivo`, usato anche come causale.

## Regole tecniche

- Calcolo in una sola classe (es. `App\Services\OrderPricing`) con test per ogni scaglione e
  per i casi limite (40 / 60 SIM, 300 / 320 € di plafond, solo plafond senza trasporto).
- Prezzi e scaglioni in configurazione o tabella modificabile dai manager, non nel codice delle viste.
- Numero d'ordine progressivo; l'email parte una sola volta; con carta l'ordine risulta pagato
  solo dopo la conferma di Stripe (webhook), non al ritorno dell'utente sulla pagina.

## Export per la fatturazione (16/12/2026)

*Area manager → Ordini → Esporta per la fatturazione* (`/manager/ordini/fatturazione`, `OrderInvoiceExport`):
filtro per data ordine, solo mai esportati (default) o tutti, solo pagati, tipo. Excel con due fogli
(**Ordini**: una riga per ordine; **Righe**: una riga per articolo con i dati fiscali del dealer ripetuti,
il formato da import) o CSV (righe). Il trasporto diventa una riga "Spese di trasporto".
IVA (`effepi.invoicing`, da confermare col commercialista): Optima e SIM altri operatori fuori campo
art. 74, natura N2.2; Promo Dedicate e generici con prezzi IVA compresa, scorporo al 22%.
Gli ordini scaricati prendono `invoice_exported_at`/`invoice_exported_by` (si possono rimettere "da esportare").
Avvisi in elenco: manca P.IVA, mancano SDI e PEC, manca sede legale, trasporto da quantificare.
Il programma di fatturazione di Effepi non è ancora noto: quando lo è, si adatta il tracciato delle colonne.
SQL per cPanel: `database/sql/2026_12_16_ordini_esportati_fatturazione.sql`.

## Negozio con carrello unico (21/12/2026)

Richiesta di Laura: gli ordini devono funzionare come un vero negozio online, soprattutto da telefono.

- **Catalogo unico** `/ordini/nuovo` ("Cosa vuoi ordinare?"): Optima (tagli del plafond a pillole con il prezzo scontato,
  SIM con − e + a multipli di 20), SIM altri operatori (pacchetti a pillole), Promo Dedicate (foto, conto alla rovescia,
  − e +). Barra in fondo allo schermo con numero di prodotti e totale. I vecchi `/ordini/nuovo/{optima|sim|promo|altro}`
  portano alla sezione giusta. Agenti e back office scelgono il dealer in cima.
- **Carrello** in sessione (`OrderCart`): contiene solo le scelte, mai i prezzi. "Vai alla cassa" lo salva solo se i prezzi
  del server tornano; se no resta com'è e compare l'errore.
- **Cassa** `/ordini/cassa`: riepilogo con i prezzi del server, consegna strutturata (presso, via, CAP, città, provincia,
  telefono per il corriere; proposta quella dell'ultimo ordine del dealer), pagamento, note, "Conferma e invia".
- All'invio ogni tipo di prodotto diventa **un ordine a sé con lo stesso `cart_ref`** (il numero del primo): IVA, trasporto,
  export per la fatturazione e margini agenti restano quelli di sempre. Per chi ordina è un ordine solo
  (pagina `/ordini/gruppo/{ref}`, una email, un bonifico con causale `ref`); "Segna pagato" vale per tutte le parti.
- Trasporto: come prima, uno per tipo (6 € SIM Optima, 8 € altri operatori, promo da quantificare). Con
  `EFFEPI_CART_SINGLE_SHIPPING=true` un carrello con SIM Optima e altri operatori paga solo il trasporto più alto (da decidere con Effepi).
- **Sicurezza**: data dell'ordine messa dal server; copia dell'email sempre all'indirizzo del dealer (nessun campo libero);
  doppio invio bloccato (token del carrello + blocco di 30 secondi + pulsanti che si disattivano al primo tocco); pezzi delle
  promo al massimo 999 anche lato server; ordine con prezzi liberi ("Ordine libero") **solo per il back office**; se l'email non
  parte l'ordine resta salvato e dall'area manager si può reinviare.
- **Stati della spedizione** (`orders.status`): ricevuto, spedito (corriere e tracking), consegnato, annullato (con motivo).
  Li cambia il back office dalla pagina dell'ordine; dealer e agenti li vedono con il tracking. Gli annullati non vanno in
  export, margini agenti, "da pagare" e Panoramica.
- **Riordina**: rimette nel carrello le stesse righe ai prezzi di oggi (promo scadute e operatori spenti restano fuori).
- Elenco ordini a schede con viste Tutti / Da pagare / In viaggio; area manager con ricerca, filtri per pagamento, spedizione,
  date e pagine da 50.
- SQL per cPanel: `database/sql/2026_12_21_ordini_carrello.sql`.
- **Ordine pagato** (22/12/2026): email alla gestione ordini, una volta sola per carrello, e avviso "Da preparare e spedire" in Panoramica e
  in Ordini finché lo stato resta "ricevuto".
- **Agente dell'ordine** (22/12/2026): Optima all'agente Optima del dealer, tutto il resto all'agente degli altri prodotti, se diverso.
  Ogni agente vede solo le sue parti del carrello.

## Avviso al dealer, stampa, contabile, prezzi con carta (30/12/2026)

- **Avviso al dealer**: un ordine fatto da agente, capoarea o back office compare al dealer con un numerino rosso accanto a "Ordini"
  (menu e barra in basso), un riquadro nella home e l'etichetta "nuovo" nell'elenco. Sparisce quando il dealer apre l'ordine
  (`orders.dealer_seen_at`), non con «Accedi come». Un carrello conta uno.
- **Avviso al back office**: il numerino rosso su Vendite › Ordini conta gli ordini che *quell'utente* non ha ancora aperto (`order_views`,
  una riga per ordine e utente), non quelli da pagare. Sparisce aprendo l'ordine o la stampa, o quando un collega lo segna pagato o
  spedito. Gli ordini da pagare stanno nel riquadro "Da incassare" della pagina Ordini. SQL: `2026_12_30_ordini_visti_back_office.sql`.
- **Stampa** `/ordini/gruppo/{ref}/stampa`: dati fiscali del dealer, righe con imponibile e IVA (`OrderInvoiceExport`), consegna,
  pagamento. Per chiunque veda l'ordine; link anche nell'elenco dell'area manager. Non è un documento fiscale.
- **Contabile del bonifico**: PDF o foto dalla pagina dell'ordine finché è da pagare (`order_payment_proofs`, archivio privato, al massimo
  5 file). Il back office la trova in "Bonifici da controllare" e poi segna pagato a mano.
- **Prezzi con carta** (`effepi.pricing.card`): plafond 2% fino a 300 € e 4% oltre (bonifico 4% e 6%), SIM altri operatori +0,20 € a
  pezzo, SIM Optima invariate, margine agente invariato. Un ordine con bonifico pagato poi con carta cambia prezzo solo quando Stripe
  conferma il pagamento; da carta si può tornare al bonifico (`OrderRepricer`). Un ordine già esportato per la fatturazione tiene il prezzo.
  Importi confermati da Laura il 30/12/2026, prezzi diversi con carta compresi (art. 3 c. 4 D.Lgs. 11/2010 verificato da lei).
- **Prezzi modificabili** (menu Piani compensi e listini → **Prezzi degli ordini**, solo admin e superadmin): sconti e soglia del plafond
  con bonifico e con carta, prezzi, soglia e trasporto delle SIM Optima, aumento con carta e trasporto delle SIM altri operatori.
  `App\Services\OrderPrices` tiene ogni versione con la sua data nella tabella `settings` (chiave `order_prices`); `effepi.pricing` sono i valori
  di partenza e gli importi scritti in questo documento sono quelli. Un ordine già inviato che cambia modo di pagare si ricalcola coi prezzi
  del giorno in cui è partito. Se i prezzi cambiano a cassa aperta, l'ordine non parte e si ripropone il nuovo totale. Nessun SQL.
- **Carte fedeltà fisiche**: non fatte, in sospeso fino a nuovo ordine di Laura (30/12).
- SQL per cPanel, prima dei file: `database/sql/2026_12_30_ordini_carta_bonifico_avviso.sql`.
