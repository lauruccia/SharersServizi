# Import dei dati (Excel/CSV)

Deciso: i dati di rete non arrivano da collegamenti automatici ma da **file caricati dai manager**
nell'area manager. Il momento dell'ultimo import riuscito è il "Dati aggiornati al [data e ora]".

## File attesi (da ricevere dal cliente: finché non li vediamo le colonne sono ipotesi)

| Import | Alimenta | Frequenza presunta |
|---|---|---|
| Report dealer (produzione) | Avanzamento oggi/mese di SIM, luce, gas, fibra | Giornaliera |
| Target mensili | Target di dealer e agenti, guadagno al target | Mensile |
| Gare extra | Nome, scadenza, premio, avanzamento | Quando serve |
| Analisi punti vendita Sharers | Siti, iscritti, target iscrizioni, ordini | Da definire |
| Rapicom | Clienti assegnati e ordini (area agente) | Da definire |

## Guadagni: calcolati, non importati

Deciso il 12/11/2026: i guadagni si **calcolano dal piano compensi** a partire dalla produzione
importata. Vedi la sezione "Calcolo dei guadagni" in `03-modello-dati.md`.

## Come deve funzionare

1. Il manager sceglie il tipo di import e carica il file (.xlsx o .csv).
2. **Anteprima**: righe lette, righe valide, righe scartate con il motivo
   (dealer non riconosciuto, numero non valido, data fuori periodo).
3. Conferma → scrittura in un'unica transazione. Ricaricare lo stesso file non duplica:
   si aggiorna per chiave (dealer + data, oppure dealer + mese).
4. Storico degli import con chi, quando, file ed esito; possibilità di scaricare gli scarti.

## Punti tecnici

- Il collegamento riga → dealer serve una chiave stabile: codice dealer Optima o partita IVA
  (`dealers.external_code`). Il nome del negozio non basta.
- Mappatura delle colonne in configurazione, così se Optima cambia il formato non si riscrive il codice.
- Niente coda sul server: file piccoli in modo sincrono; se i file sono grandi, lettura a
  blocchi con libreria leggera (es. OpenSpout) per non superare tempo e memoria di PHP su cPanel.
- Dati Sharers al lancio: si parte dall'import del "file analisi punti vendita Sharers" citato
  nelle slide. Se sharers.it offre un'esportazione o un'API si potrà automatizzare (vedi domande aperte).

## Report dealer (produzione): realizzato il 26/11/2026

File di riferimento: `ReportDealer` di Optima (.xls/.xlsx/.csv), una riga per contratto/servizio, 48 colonne.
Import da **Area manager > Import**; ricaricare il file aggiorna per `Id Contratto`, senza duplicati, e conserva il flag "forza conteggio".

**Servizi** (colonna `Servizi Richiesti`; suffisso `_C` = consumer, senza = business):
MOBILE = SIM, ENERGIA = luce, GAS = gas, ADSL = fibra. VOIP è un'opzione dell'ADSL e **non si conteggia**.
H24, TUTELALEGALE, VIDEOCONSULTO_MEDICO/VETERINARIO si importano e si contano a parte, senza compenso.

**Data**: `Data Stipula` fa fede per mese, trimestre, anno e intervalli.

**Esito del contratto** (calcolato all'import, poi eventualmente forzato dall'admin riga per riga):
- *Attivo*: `Ultimo Stato Ctr` = "OK Attivazione".
- *Non conteggiato*: `Motivo Cest` = "QCC KO" o "KO Solvibilità"; contratto cestinato; CheckCard negativa.
- *In lavorazione*: ogni altro stato (Campagna QCC, Fine Verifica Utenza, Upload Contratto, Contratto Importato, Check Antifrode, Non censibile). Si mostra a parte e non si paga, salvo l'opzione "paga anche in lavorazione" nel piano.
- Flag **forza calcolo** per riga: conta sempre / non conta mai / automatico (scheda dealer in Produzione).

**SIM**: `nSimVendute` = SIM del contratto, `nSimPortabilita` = quante in portabilità. Tariffa 6,95 se `Sottotipo Ctr` è in elenco (oggi solo `SMOB_5G_DE_0926`), altrimenti 4,95.
**Fibra con portabilità**: `Tipo Attivazione` = MIGRASOLODATI (impostabile in alternativa su `nSimPortabilita` > 0).
**Energy**: SDD se `Modalita Pagamento` = SDD; email se `Modalita Sped. Fattura` = Email.

Si conservano anche: Codice Amico Insert_Pda, Stato CC, Nota CCN, Motivo Cest, Tipo Attivazione e Stato Utenza (solo luce/gas e ADSL), simPagate.
Dati del cliente: solo il nome (codice fiscale e telefono non vengono salvati).

**Dealer**: si legano per `Id Dealer` = `dealers.external_code`; se manca, per nome identico; altrimenti il dealer viene creato (senza agente: lo si assegna da Rete). Area e ambassador del file riempiono solo i campi vuoti.

**Conteggi** (pagina Produzione, per dealer, agente, capoarea, ambassador, area): SIM, di cui MNP, luce, gas, fibra, fibra MNP,
attivazioni totali (SIM + luce + gas + fibra) e di cui in portabilità (SIM + fibra), in lavorazione, compensi.
**Compensi**: `EarningsCalculator`, per dealer e per mese, dal piano in vigore (Area manager > Compensi). Lo scaglione SIM si conta sul **totale SIM del dealer** nel mese (impostabile per offerta).
**Fibra con portabilità** (correzione del 21/12/2026): da dicembre 2026 vale l'attivazione + 20 € (50 + 20 = 70, da 5 pezzi 130 + 20 = 150).
Nei mesi precedenti resta il calcolo di allora (50 + 70, 130 + 150).
**Extra gare** sulla portabilità: le avvia l'admin da Gare; classifica dei dealer su un periodo.

**Correzioni manuali dell'admin (26/11/2026)**: l'admin può forzare ogni operazione sui conteggi dalla scheda del dealer in Produzione:
correggere qualsiasi dato di un contratto (dealer, servizio, data, stato, SIM e portabilità, offerta, pagamento, fattura, fibra con MNP sì/no, conta sempre/non conta),
inserire contratti a mano (`MAN-…`), eliminare (i contratti importati vengono esclusi e bloccati, perché un nuovo import non li riporti) e
aggiungere rettifiche in euro (positive o negative) ai compensi di un dealer in un mese. Le righe corrette o inserite a mano sono *bloccate*: l'import non le sovrascrive.
Ogni correzione è registrata (chi e quando) nel registro attività.

## Guadagni del Master: piano compensi del Master (21/12/2026)

Fonte: "PIANO COMPENSI EFFEPI MASTER.xlsx" (piano previsto da Optima per Effepi, Master canale negozio), caricato da Laura il 21/12/2026.
Lo vedono **solo superadmin e admin** (*Area manager → Produzione → Guadagni del Master*, `/manager/guadagni-master`; richiesta di Laura:
"superadmin, Roberto e Stefania devono vedere anche i guadagni del master"). Capoarea, agenti e dealer non lo vedono.

**Tariffe (€ a pezzo)**, tre fasce secondo il raggiungimento del **target totale del Master** del mese (pagina Target):

| Voce | Senza target | Target 100% | Target 135% |
|---|---|---|---|
| Energy (luce e gas) | 100 | 120 | 135 |
| Fibra | 130 | 160 | 170 |
| SIM 4,95 nuova attivazione | 10 | 20 | 20 |
| SIM 4,95 MNP | 28 | 38 | 48 |
| SIM 6,95 nuova attivazione | 11 | 21 | 21 |
| SIM 6,95 MNP | 34 | 44 | 53 |

**Ipotesi del file** (righe in alto): energy e fibra "inserito 100% / importato 85%", SIM "nuova attivazione 30% / MNP 70%" e
"4,95 60% / 6,95 40%", "TGT CHURN MIN. 4%".

**Come si calcola** (`MasterPlan`, `MasterEarnings`):
- pezzi attivi di tutta la rete nel mese (ReportDealer, data di stipula, stesse regole dei conteggi: KO esclusi, flag "forza calcolo" rispettato);
  SIM divise per tariffa (codici offerta 6,95, oggi `SMOB_5G_DE_0926`) e in nuova attivazione / MNP (`nSimPortabilita`);
- tre linee misurate sul target del Master: energy su "Luce e gas", fibra su "Fibra", tutte le SIM su "SIM";
  la fascia della linea vale per **tutti i pezzi** della linea; senza target del mese si paga la fascia "Senza target";
- **previsto**: pezzi attivi + 85% delle pratiche in lavorazione ("inserito → importato"), proiettati sui giorni del mese in corso;
- **perso**: quanto in più varrebbe arrivare almeno al 100% del target in ogni linea;
- **valore del target**: il target raggiunto al 100% con le SIM ripartite secondo le ipotesi (30% NA, 40% a 6,95);
- **margine**: guadagno del Master meno compensi dei dealer (piani dealer), degli agenti (piano agenti) e dei capoarea (piano capoarea) del mese;
- confronto con il fatturato Optima caricato da *Fatture Optima* (inviti Optima → Effepi).

Il piano si modifica da *Piani compensi e listini → Piano del Master* (`/manager/guadagni-master/piano`): tariffe, soglie delle fasce,
ipotesi, codici 6,95. Ogni versione vale dal suo mese (salvata in `settings`, chiave `master_plan`); i mesi precedenti restano con la
versione di allora. Nessuna modifica al database. In Panoramica: guadagni del Master dal 1° gennaio, previsto e perso del mese.

Interpretazioni da confermare (vedi `10-domande-aperte.md`): "inserito/importato" letto come tasso di conversione delle pratiche;
energy = luce + gas; churn minimo 4% riportato ma non usato.

## Fisso degli agenti a fasce (30/12/2026)

Da dicembre 2026 il fisso dell'agente dipende dal target mensile di luce e gas (insieme): sotto il 50% 250 €, dal 50 al 79% 500 €,
dall'80% in su 1.000 € (come prima: il cliente non ha scritto l'importo). Senza target assegnato vale la prima fascia.
Provvigioni, bonus e premio trimestrale non cambiano. `AgentFixedTiers` divide una volta sola il piano agenti con fisso di 1.000 €
(fino a novembre 2026 resta com'era); le fasce si modificano nel piano (`params.fixed_tiers`, *Piani compensi → Agenti*). Nessun SQL.

## Compensi dei capoarea (22/12/2026)

Fonte: "PIANO COMPENSI EFFEPI MASTER.xlsx" del cliente (Drive, 22/12/2026), che raccoglie i piani di Master, dealer, agenti e capoarea.
Master, dealer e agenti coincidono con quelli già nel portale; il piano capoarea è nuovo.

Fisso 2 € al mese (come nel file, confermato il 23/12/2026), bonus 500 € con tutti i target del mese al 100%, premio 1.000 € con 3 mesi del trimestre al 100%.

| Fascia (% del target) | SIM | Luce e/o gas | Fibra |
|---|---|---|---|
| Sotto 80% | 0 | 0,50 | 0,50 |
| 80–99% | 0 | 1 | 1 |
| 100–134% | 1 | 2 | 2 |
| 135% e oltre | 2 | 2,50 | 2,50 |

**Come si calcola** (`AreaHeadEarnings`, stesso motore degli agenti: `NetworkEarnings`):
- pezzi attivi di tutti i dealer dei suoi agenti nel mese; fascia prodotto per prodotto, applicata a tutti i pezzi;
- target: quello assegnato al capoarea in *Target*; le voci vuote valgono la somma dei target dei suoi agenti. Se a un agente con dealer
  manca il target, la somma non vale e si paga la fascia più bassa (il portale dice quale agente manca);
- il piano (`PayPlan` di tipo `area_head`) parte da dicembre 2026, lo crea `AreaHeadPlanSeed` una volta sola e si modifica in *Piani compensi → Piani capoarea*;
- si vede in *Compensi capoarea*, nella home del capoarea, in *Avanzamento scaglioni* e nel margine del Master.

## Sharers e Fidelity Card (22/12/2026)

Il formato dei file non è ancora stato indicato: chi carica sceglie le colonne, e la scelta si ricorda per il file successivo.
Lo stesso file caricato due volte non raddoppia i dati; i negozi non riconosciuti si abbinano una volta a un dealer.

- *Acquisti Sharers*: negozio, data, importo; facoltativi trasporto (si toglie) e numero d'ordine. Se l'importo comprende l'IVA si scorpora il 22%.
  All'agente degli altri prodotti va l'1% dell'imponibile del mese. Cambiando agente, gli acquisti già registrati restano al precedente.
- *Fidelity Card vendute*: negozio, numero carta; facoltativi cliente, tipo, data di attivazione, stato.
- *Punti*: numero carta, data, punti emessi e riscattati (due colonne, o una sola con i negativi riscattati). Prima si caricano le carte.

## Storni nei compensi (22/12/2026)

Contano gli storni dell'**invito a fatturare Optima → Effepi** (righe negative in *Fatture Optima*); quelli degli inviti Optima ai dealer
servono solo per il confronto. Calcolo in `InviteReversals`:

- si toglie nel **mese dell'invito**, non in quello di stipula, che resta com'era;
- si toglie **il compenso che il contratto aveva dato**, non l'importo scritto nell'invito (è la quota di Effepi): al dealer il compenso del
  contratto con lo scaglione del mese di stipula, ad agente e capoarea la provvigione a pezzo della fascia di quel mese, al Master la tariffa
  del suo piano. Fisso, bonus, premi e scaglioni già maturati non si ricalcolano;
- SIM: se la riga dell'invito indica meno SIM del contratto si toglie in proporzione; lo stesso contratto non si toglie due volte;
- contratto già annullato nel ReportDealer: se era in un invito inviato al dealer resta contato nel mese di stipula e si toglie con lo storno;
  se non era mai stato fatturato non c'è niente da togliere;
- se gli storni superano i compensi del mese l'invito a fatturare resta a zero e la differenza passa al mese dopo, finché non è recuperata
  (`BillingInvite::finish`, dal 23/12/2026). Vale per dealer, agenti e capoarea; Produzione e riepiloghi mostrano il mese senza riporti.
  Una rettifica negativa da sola non si riporta;
- contratto non presente nel ReportDealer: nessun effetto, la pagina *Storni* lo segnala.

## Storico e analisi del portafoglio (23/12/2026)

- Lo storico (gennaio 2025 – ottobre 2026) viene dalle pagine HTML del cliente: per negozio e mese compenso a Effepi, compenso al negozio, pezzi di
  SIM, luce, gas e fibra. I mesi dopo l'ultimo dello storico arrivano dal portale: compensi a Effepi dalle Fatture Optima, compensi ai negozi
  dagli Inviti Optima ai dealer (se mancano, dal calcolo del portale), pezzi dal ReportDealer dopo l'ultimo invito.
- Un mese coperto dallo storico non si somma mai a un invito caricato per lo stesso mese.
- Stati: ultimi 3 mesi contro i 3 precedenti, oltre +30% «In crescita», oltre -30% «In calo», altrimenti «Stabile»; «Fermo» senza compensi
  negli ultimi 3 mesi; «Nuovo» fino a 10 mesi dal codice. Le soglie sono le costanti di `PortfolioAnalysis`.
- Sharers, file «Clienti che hanno aderito»: un sito già presente si aggiorna. File «Ordini prodotti dai siti»: i doppioni si saltano.
