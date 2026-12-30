@extends('layouts.area')
@section('title', 'Comparatore bollette')
@push('styles')<link rel="stylesheet" href="{{ asset('css/comparatore.css') }}?v={{ filemtime(public_path('css/comparatore.css')) }}">@endpush

@php
    // Pagina del cliente ("Comparatore Super Casa Smart") con la grafica del portale; prezzi da ComparatorRates.
    $v = $rates['values'];
    $n = fn ($x, $min = 0) => \App\Services\ComparatorRates::plain($x, $min);
    $updatedTo = \App\Services\ComparatorRates::updatedTo($rates);
@endphp

@section('content')
<div class="cr-head">
    <h1>Comparatore bollette</h1>
    @include('comparator.tabs')
</div>
<p class="ef-muted"><span id="hero-sub">Privati, Business e Condomini · Energia + Telecomunicazioni</span><br>Offerta valida dal {{ \Illuminate\Support\Carbon::parse($rates['valid_from'])->translatedFormat('j F Y') }} · PUN e PSV aggiornati a {{ $updatedTo }}</p>
@if ($from)<div class="ef-alert">Riparti dal confronto di <strong>{{ $from->title() }}</strong> del {{ $from->created_at->format('d/m/Y') }}, con i prezzi di oggi. Salvando se ne crea uno nuovo.</div>@endif

<div class="bc">

  <div id="view-home" class="view">
    <div class="legend" aria-hidden="true"><span><i style="background:var(--luce)"></i>Luce</span><span><i style="background:var(--gas)"></i>Gas</span><span><i style="background:var(--sim)"></i>SIM</span><span><i style="background:var(--net)"></i>Fibra</span></div>
    <p class="lead">Stai configurando un'offerta per un <strong>privato</strong>, un'<strong>azienda</strong> o un <strong>condominio</strong>?<br>Questo strumento consente di ottenere una valutazione esclusiva per proposte Energia + Telecomunicazioni</p>
    <div class="choose">
      <article class="pick" data-go="priv" role="button" tabindex="0" aria-label="Inizia con cliente privato" style="--p-bg:var(--priv-bg);--p-ink:var(--priv-ink);--p-btn:var(--priv-btn);--p-line:var(--priv-line)">
        <span class="p-ico" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg></span>
        <p class="eyebrow p-eb">Privato</p>
        <h2>Codice Fiscale</h2>
        <ul class="combos"><li>Luce + Gas + SIM + Fibra</li><li>Luce + SIM &nbsp;|&nbsp; Gas + SIM</li><li>Luce + Fibra &nbsp;|&nbsp; Gas + Fibra</li><li>Luce + Fibra + SIM &nbsp;|&nbsp; Gas + Fibra + SIM</li></ul>
        <button type="button" class="p-go" data-go="priv">Inizia <span aria-hidden="true">→</span></button>
      </article>
      <article class="pick" data-go="biz" role="button" tabindex="0" aria-label="Inizia con cliente business" style="--p-bg:var(--biz-bg);--p-ink:var(--biz-ink);--p-btn:var(--biz-btn);--p-line:var(--biz-line)">
        <span class="p-ico" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M12 11v5M9.5 13.5h5"/></svg></span>
        <p class="eyebrow p-eb">Business</p>
        <h2>Partita IVA</h2>
        <ul class="combos"><li>Luce + Gas + SIM + Fibra</li><li>Luce + SIM &nbsp;|&nbsp; Gas + SIM</li><li>Luce + Fibra &nbsp;|&nbsp; Gas + Fibra</li><li>Luce + Fibra + SIM &nbsp;|&nbsp; Gas + Fibra + SIM</li></ul>
        <button type="button" class="p-go" data-go="biz">Inizia <span aria-hidden="true">→</span></button>
      </article>
      <article class="pick" data-go="cond" role="button" tabindex="0" aria-label="Inizia con condominio" style="--p-bg:var(--cond-bg);--p-ink:var(--cond-ink);--p-btn:var(--cond-btn);--p-line:var(--cond-line)">
        <span class="p-ico" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1M9 15h1M14 15h1M10 21v-3h4v3"/></svg></span>
        <p class="eyebrow p-eb">Condominio</p>
        <h2>Parti comuni</h2>
        <ul class="combos"><li>Luce Condominio · PUN + spread</li><li>Gas Condominio · PSV + spread</li><li>Fino a 5 bollette per servizio</li></ul>
        <button type="button" class="p-go" data-go="cond">Inizia <span aria-hidden="true">→</span></button>
      </article>
    </div>
    <section class="validity">
      <h2>Validità del comparatore</h2>
      <p class="v-sub">Il comparatore è valido per le seguenti tipologie di operazione</p>
      <div class="v-grid">
        <div class="v-item"><span class="v-badge">S</span><div><h3>Switch</h3><p>Contatore presente e attivo con cambio di fornitore a parità di intestatario.</p></div></div>
        <div class="v-item"><span class="v-badge">V</span><div><h3>Voltura</h3><p>Contatore presente e attivo con cambio di fornitore e modifica intestatario.</p></div></div>
        <div class="v-item"><span class="v-badge">Su</span><div><h3>Subentro</h3><p>Contatore presente e non attivo con possibilità di cambio fornitore e intestatario.</p></div></div>
        <div class="v-item"><span class="v-badge">PA</span><div><h3>Prima Attivazione</h3><p>Contatore non presente con messa in posa da parte del distributore locale.</p></div></div>
      </div>
    </section>
    <p class="disclaimer">Le simulazioni e i calcoli presenti nel comparatore si basano esclusivamente sui dati inseriti dall'utente e hanno finalità informative e orientative. I risultati ottenuti non costituiscono preventivo, offerta commerciale o proposta contrattuale ufficiale. Lo strumento effettua un confronto limitato ai valori relativi alla materia energia/materia vendita e alla quota fissa dell'offerta. Non rappresenta né confronta l'intero importo della bolletta o dello scontrino energetico. Eventuali oneri di sistema, costi di trasporto e gestione del contatore, imposte, componenti regolatorie e ulteriori voci di spesa sono determinati e comunicati dal fornitore secondo la normativa vigente e possono variare in funzione del distributore locale, della tipologia di contatore, dell'uso della fornitura e delle caratteristiche contrattuali applicate. Si raccomanda di verificare sempre dati, indici di riferimento e risultati del calcolo prima di qualsiasi utilizzo o comunicazione al cliente.</p>
  </div>

  <div id="view-priv" class="view" hidden>
  <button type="button" class="back" data-go="home"><span aria-hidden="true">←</span> Cambia tipo di cliente</button>


  <div id="energy"></div>

  <section class="bc-card" id="sec-sim" style="--acc:var(--sim);--acc-ink:var(--sim-ink)">
    <h2 class="sec-title"><span class="num">3</span><span>SIM Mobile <small>(Integrata con l'attivazione di almeno un Contratto Luce/Gas)</small></span></h2>
    <div class="modes six" role="group" aria-label="Numero di SIM" id="sim-modes"></div>
    <div class="grid2" id="sim-fields"></div>
    <div class="promo" id="sim-promo">
      <span class="ico" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v9H5v-9M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg></span>
      <div>
        <p class="eyebrow">Promozione</p>
        <h3>Super SIM Extra</h3>
        <p>Con l'attivazione di <strong>Luce + Gas</strong> il cliente ha diritto a <strong>Super SIM Extra</strong>: potrà indicare il numero di un amico o familiare per dedicargli uno <strong>sconto del 100%</strong> della SIM Optima Mobile ricaricabile.</p>
        <span class="pill" id="extra-pill">Serve l'attivazione di luce e gas</span>
      </div>
    </div>
    <p class="info" style="background:var(--sim-soft);border-color:var(--sim)">Disponibile anche in <strong>eSIM</strong>: massima libertà di scelta tra SIM fisica ed eSIM, anche in caso di multisim, per ciascuna SIM acquistata, senza nessun costo aggiuntivo.</p>
    <p class="info" id="sim-rule">SIM omaggio: <strong>1</strong> con luce oppure gas, intestata al titolare della bolletta. <strong>2</strong> con luce e gas attivati insieme: la seconda va intestata a un'altra persona. Nel risparmio conta il canone attuale delle SIM omaggio; se il canone non è inserito vale {{ $n($v['sim_value']) }} €/mese.</p>
  </section>

  <section class="bc-card" id="sec-net" style="--acc:var(--net);--acc-ink:var(--net-ink)">
    <h2 class="sec-title"><span class="num">4</span><span>Bolletta Internet <small>(Integrata con l'attivazione di almeno un Contratto Luce/Gas)</small></span></h2>
    <div class="modes" role="group" aria-label="Tipo di bolletta internet">
      <button type="button" data-svc="net" data-mode="n">Non ho Bolletta</button>
      <button type="button" data-svc="net" data-mode="m">Mensile</button>
      <button type="button" data-svc="net" data-mode="b">Bimestrale</button>
    </div>
    <div class="bill" id="net-type">
      <p class="eyebrow">Tipo di offerta attuale</p>
      <div class="modes two" role="group" aria-label="Tipo di offerta internet attuale">
        <button type="button" data-ntype="consumo">Internet + voce a consumo</button>
        <button type="button" data-ntype="illimitate">Internet + chiamate illimitate</button>
      </div>
    </div>
    <div class="bill" id="net-bill">
      <p class="eyebrow" id="net-eb">Cosa paghi nel mese</p>
      <div class="grid2">
        <label class="field"><span class="lbl" id="net-l1">Canone internet (€)</span><small id="net-s1">Mensile</small><input id="net-c1" type="text" inputmode="decimal" placeholder="es. 29,90"></label>
        <label class="field" id="net-f2"><span class="lbl">Canone internet M2 (€)</span><small>Secondo mese</small><input id="net-c2" type="text" inputmode="decimal" placeholder="es. 29,90"></label>
        <label class="field" id="net-fv"><span class="lbl" id="net-lv">Chiamate mese (€)</span><small>Piano voce totale</small><input id="net-voc" type="text" inputmode="decimal" placeholder="es. 5,00"></label>
        <label class="field"><span class="lbl" id="net-lm">Modem/router mese (€)</span><small>Rata o noleggio totale</small><input id="net-mod" type="text" inputmode="decimal" placeholder="es. 3,00"></label>
      </div>
    </div>
    <p class="info" id="net-rule"></p>
  </section>

  <section class="bc-card" id="sec-serv" style="--acc:var(--serv);--acc-ink:var(--serv-ink)">
    <h2 class="sec-title"><span class="num">5</span><span>Servizi a Valore Aggiunto <small>(Servizi non inclusi nel calcolo del risparmio)</small></span></h2>
    <div class="serv">
      <div class="srow"><span class="si" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/></svg></span><span class="sn">Assistenza H24</span><span class="sp">Il costo del servizio è di {{ $n($v['vas_h24'], 2) }} €/mese @if ($v['vas_promo_months'])<strong>In promo a 0 € per i primi {{ $v['vas_promo_months'] }} mesi</strong>@endif</span></div>
      <div class="srow"><span class="si" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v18M7 21h10M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z"/></svg></span><span class="sn">Consulenza Legale</span><span class="sp">Il costo del servizio è di {{ $n($v['vas_legal'], 2) }} €/mese @if ($v['vas_promo_months'])<strong>In promo a 0 € per i primi {{ $v['vas_promo_months'] }} mesi</strong>@endif</span></div>
      <div class="srow"><span class="si" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M12 8v8M8 12h8"/></svg></span><span class="sn">Videoconsulto Medico</span><span class="sp">Il costo del servizio è di {{ $n($v['vas_doctor'], 2) }} €/mese</span></div>
      <div class="srow"><span class="si" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><circle cx="7" cy="9" r="2"/><circle cx="17" cy="9" r="2"/><circle cx="10" cy="5" r="2"/><circle cx="14" cy="5" r="2"/><path d="M12 11c-3 0-5.5 4.5-5.5 6.5S9 20 12 19s5.5 1.5 5.5-1.5S15 11 12 11z"/></svg></span><span class="sn">Videoconsulto Veterinario</span><span class="sp">Il costo del servizio è di {{ $n($v['vas_vet'], 2) }} €/mese</span></div>
    </div>
  </section>

  <section class="bc-card" id="sec-pay" style="--acc:var(--pay);--acc-ink:var(--pay-ink)">
    <details class="pay">
      <summary><h2 class="sec-title"><span class="num">6</span><span>Modalità di Pagamento <small>(Tocca per capire come funziona, l'importo non è incluso nel calcolo del risparmio)</small></span></h2><span class="chev" aria-hidden="true">▸</span></summary>
      <div class="pay-body">
        <div class="pay-box">
          <h3>1. Domiciliazione bancaria su IBAN <span class="ok-txt">(Nessun Deposito Cauzionale)</span></h3>
          <ul>
            <li>Addebito automatico su un IBAN intestato <strong>al Contraente</strong>.</li>
            <li>Oppure su un IBAN intestato <strong>a un'altra persona</strong>: in questo caso vanno allegati il <strong>modulo firmato dall'intestatario del conto</strong> e il suo <strong>documento d'identità</strong>.</li>
            <li class="no-txt"><strong>Non sono accettati</strong> IBAN associati a carte prepagate o ricaricabili, né conti di banche che non hanno sedi con sportelli fisici sul territorio.</li>
            <li><strong>Se la domiciliazione non viene attivata o viene meno</strong>, viene addebitato il deposito cauzionale.</li>
          </ul>
        </div>
        <div class="pay-box">
          <h3>2. Bollettino con Deposito Cauzionale</h3>
          <p>Il Contraente riceve una <strong>fattura anticipata</strong> con l'importo del deposito cauzionale, calcolato secondo i valori ARERA qui sotto.</p>
          <h4>Luce</h4>
          <div class="dtab-wrap"><table class="dtab"><thead><tr><th>Tipo di cliente</th><th>Deposito</th></tr></thead><tbody>
            <tr><td>Titolare di Bonus Sociale</td><td>{{ $n($v['dep_luce_bonus'], 2) }} € per kW</td></tr>
            <tr><td>Uso domestico</td><td>{{ $n($v['dep_luce_home'], 2) }} € per kW</td></tr>
            <tr><td>Uso non domestico fino a 16,5 kW</td><td>{{ $n($v['dep_luce_other'], 2) }} € per kW</td></tr></tbody></table></div>
          <div class="dep-calc">
            <p class="dep-t">Calcola il deposito luce</p>
            <div class="grid2">
              <label class="field"><span class="lbl">Tipo di cliente</span><select id="dep-l-type"><option value="">Scegli…</option><option value="{{ $v['dep_luce_bonus'] }}">Titolare di Bonus Sociale</option><option value="{{ $v['dep_luce_home'] }}">Uso domestico</option><option value="{{ $v['dep_luce_other'] }}" data-max="16.5">Uso non domestico fino a 16,5 kW</option></select></label>
              <label class="field"><span class="lbl">Potenza impegnata (kW)</span><input id="dep-l-kw" type="text" inputmode="decimal" placeholder="es. 3"></label>
            </div>
            <p class="dep-r" id="dep-l-res">Scegli il tipo di cliente e inserisci la potenza.</p>
          </div>
          <h4>Gas</h4>
          <div class="dtab-wrap"><table class="dtab"><thead><tr><th>Consumo annuo</th><th>Deposito</th></tr></thead><tbody>
            <tr><td>Fino a 500 Smc</td><td>{{ $n($v['dep_gas_500']) }} €</td></tr>
            <tr><td>Da 500 a 1.500 Smc</td><td>{{ $n($v['dep_gas_1500']) }} €</td></tr>
            <tr><td>Da 1.500 a 2.500 Smc</td><td>{{ $n($v['dep_gas_2500']) }} €</td></tr>
            <tr><td>Da 2.500 a 5.000 Smc</td><td>{{ $n($v['dep_gas_5000']) }} €</td></tr>
            <tr><td>Oltre 5.000 Smc</td><td>1 mensilità*</td></tr></tbody></table></div>
          <div class="dep-calc">
            <p class="dep-t">Calcola il deposito gas</p>
            <label class="field"><span class="lbl">Consumo annuo (Smc)</span><input id="dep-g-smc" type="text" inputmode="decimal" placeholder="es. 800"></label>
            <p class="dep-r" id="dep-g-res">Inserisci il consumo annuo.</p>
          </div>
          <p class="foot">* Valore di una mensilità di consumo medio annuo, al netto delle imposte.</p>
        </div>
      </div>
    </details>
  </section>

  <section class="bc-card agev" id="sec-agev" hidden style="--acc:var(--ag);--acc-ink:var(--ag-ink)">
    <h2 class="sec-title"><span class="num">6</span>Agevolazioni Fiscali — IVA e Accisa sul Gas</h2>
    <div class="ag-box">
      <p class="eyebrow ag-eb">A · IVA agevolata 10% sul contratto energetico</p>
      <label class="lbl" for="ag-ateco">Codice ATECO dalla Visura Camerale <span class="ag-hint">(es. 25.11, C25, 10)</span></label>
      <div class="ag-row"><input id="ag-ateco" type="text" placeholder="ES. 25.11 OPPURE C25" autocomplete="off"><button type="button" class="ag-btn" id="ag-ateco-btn">Verifica</button></div>
      <small class="ag-small">Sezioni A (01–03), B (05–09), C (10–33) hanno diritto all'IVA al 10%</small>
      <p class="ag-res" id="ag-ateco-res" hidden></p>
    </div>
    <div class="ag-box">
      <p class="eyebrow ag-eb">B · Aliquota agevolata accisa sul gas naturale (usi industriali)</p>
      <label class="lbl" for="ag-att">Tipologia di attività svolta</label>
      <div class="ag-row"><input id="ag-att" type="text" placeholder="es. Ristorante, Panificio, Hotel..." autocomplete="off"><button type="button" class="ag-btn" id="ag-att-btn">Verifica</button></div>
      <p class="ag-res" id="ag-att-res" hidden></p>
    </div>
    <div class="ag-note">
      <p><strong>⚠ Importante — Richiesta formale al fornitore</strong></p>
      <p>Le agevolazioni IVA agevolata e accisa sul gas non si applicano automaticamente. Il cliente deve <strong>richiedere formalmente l'applicazione al fornitore</strong> allegando una <strong>autocertificazione</strong> (dichiarazione sostitutiva di atto notorio) che attesti la tipologia di attività svolta e il diritto all'agevolazione. Tale documentazione va consegnata <strong>in fase di attivazione del contratto</strong>. Si consiglia di verificare sempre con il proprio consulente fiscale prima di procedere.</p>
    </div>
  </section>


  <section class="bc-card results" id="results" aria-live="polite">
    <h2 class="sec-title"><span>Il risparmio del cliente</span></h2>
    <div id="res-body"></div>
    <div class="act-box" id="act-box" hidden>
      <div class="act-main"><p class="act-k">Da sapere · Costo di attivazione</p><p class="act-big">{{ $n($v['cond_activation'], 2) }} €</p></div>
      <div class="act-side"><p><strong>Una tantum, pagabile fino a un massimo di {{ $v['cond_installments'] }} rate.</strong></p><p class="act-note">Indicato solo per conoscenza: non è incluso nel calcolo del risparmio.</p></div>
    </div>
    <form class="bc-save" id="bc-save" method="post" action="{{ route('comparator.store') }}" data-once hidden>
      @csrf
      <input type="hidden" name="payload" id="bc-payload">
      <h3>Salva e manda al cliente</h3>
      <p class="ef-muted">Dopo il salvataggio puoi stampare il confronto, mandarlo su WhatsApp{{ auth()->user()->role === 'dealer' ? ' o passare al contratto' : '' }}. Nome e telefono sono facoltativi: scrivili solo se il cliente è d'accordo.</p>
      <div class="grid2">
        <label class="field"><span class="lbl">Nome del cliente</span><input type="text" name="customer_name" maxlength="190" autocomplete="off" value="{{ old('customer_name', $from?->customer_name) }}"></label>
        <label class="field"><span class="lbl">Telefono del cliente</span><input type="tel" name="customer_phone" maxlength="40" autocomplete="off" value="{{ old('customer_phone', $phone) }}"></label>
        @if ($dealers->isNotEmpty())
        <label class="field"><span class="lbl">Per quale dealer</span><select name="dealer_id" id="bc-dealer"><option value="">Nessuno, resta solo a me</option>@foreach ($dealers as $d)<option value="{{ $d->id }}" @selected((int) old('dealer_id', $from?->dealer_id) === $d->id)>{{ $d->business_name }}</option>@endforeach</select></label>
        @endif
      </div>
      @if ($dealers->isNotEmpty())<p class="ef-muted">Il dealer scelto trova il confronto tra i suoi e può inviare il contratto.</p>@endif
      <button type="submit" class="ef-btn">Salva il confronto</button>
    </form>
    <p class="foot">Importi IVA esclusa. Il confronto riguarda la spesa per la materia (quota per consumi e quota fissa): trasporto, oneri di sistema e imposte sono uguali con qualsiasi fornitore e restano esclusi. La stima annua ripete per 12 mesi i consumi e l'indice del periodo scelto. PUN e PSV aggiornati a {{ $updatedTo }}.</p>
  </section>
  </div>


<div class="fix-modal" id="fix-modal" hidden>
  <div class="fm-box" role="dialog" aria-modal="true" aria-labelledby="fix-title">
    <p class="fm-k">Luce Fissa · vincolo {{ $v['fissa_months'] }} mesi</p>
    <h2 id="fix-title">Ricorda al cliente il vincolo</h2>
    <p id="fix-why"></p>
    <p id="fix-msg"></p>
    <p class="fm-note">Il comparatore continua a consigliare la <strong>Luce Mista</strong>.</p>
    <button type="button" class="fm-ok" id="fix-ok" data-fix-close>Ho capito</button>
  </div>
</div>
</div>

<script type="application/json" id="bc-data">{!! json_encode($browser + ['start' => $start], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script src="{{ asset('js/comparatore.js') }}?v={{ filemtime(public_path('js/comparatore.js')) }}" defer></script>
@endsection
