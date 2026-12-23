@extends('layouts.area')
@section('title', 'Analisi portafoglio')
@section('nav')@include('partials.manager-nav')@endsection

{{-- Pagina "Portafoglio dealer" del cliente (Drive, cartella EFFEPI MASTER) con i dati del portale. Solo back office: contiene i compensi a Effepi. --}}
@section('content')
<link rel="stylesheet" href="{{ asset('css/analisi.css') }}?v={{ filemtime(public_path('css/analisi.css')) }}">
@if ($unlinked)
    <p class="ef-note">{{ $unlinked === 1 ? 'Un negozio dello storico non è abbinato' : $unlinked.' negozi dello storico non sono abbinati' }} a un dealer del portale: i mesi nuovi non si sommano ai vecchi. <a class="ef-link" href="{{ route('manager.analysis.shops') }}">Abbinali</a></p>
@endif
@if (! $data['mesi'])
    <h1>Analisi portafoglio</h1>
    <div class="ef-empty">Ancora nessun compenso di Optima a Effepi. <a class="ef-link" href="{{ route('manager.invoices') }}">Importa le fatture Optima</a>.</div>
@else
<div class="an">
<header>
  <div>
    <div class="eyebrow">Effepi Telefonia srls · Master Agent Optima Italia</div>
    <h1>Analisi portafoglio</h1>
    <p class="sub" id="periodo"></p>
  </div>
  <div class="chips" role="group" aria-label="Portafoglio" id="pf"></div>
</header>
<section class="panel cmpbar" id="cmpbar" aria-label="Confronto tra periodi">
  <div class="cmp-row"><span class="eyebrow">Confronta</span><div class="chips" role="group" aria-label="Tipo di confronto" id="cmode"></div><span class="pick" id="cpick"></span></div>
  <div class="cmp-sum" id="csum"></div>
</section>
<section class="kpis" id="kpis" aria-label="Indicatori principali"></section>
<section class="panel">
  <div class="panel-h"><h2>Compensi mensili riconosciuti da Optima</h2><div class="legend" id="lg1"></div></div>
  <div class="chart" id="c1"></div>
</section>
<section class="panel">
  <div class="panel-h"><h2 id="h5">Fatturato mese su mese rispetto all'anno precedente</h2><div class="legend" id="lg5"></div></div>
  <div class="chart" id="c5"></div>
  <div class="tbl-wrap"><table id="t5" class="mini" style="min-width:760px"></table></div>
  <p class="foot">Compensi riconosciuti da Optima a Effepi, anno in corso contro anno precedente, con il filtro del portafoglio in alto. Ritenuta d'acconto: quella indicata negli inviti dello storico, negli altri casi il 23% sul 50% dell'imponibile. Netto = compensi meno ritenuta. Peso: quota di ogni portafoglio sul totale dei portafogli, bonus Optima esclusi; per l'anno precedente conta gli stessi mesi. Le linee tratteggiate sono la media mensile dell'anno.</p>
</section>
<section class="panel">
  <div class="panel-h"><h2>Andamento per linea: Energy, ADSL/Fibra, SIM Mobile</h2>
    <div class="chips" role="group" aria-label="Misura" id="mis"></div></div>
  <div class="legend" id="lg3"></div>
  <div class="tr3" id="tr3"></div>
  <p class="foot">Energy = Luce + Gas. Ogni grafico ha la sua scala, perché le SIM valgono molte più unità delle altre linee. Il filtro in alto vale anche qui.</p>
</section>
<section class="panel" id="negsec">
  <div class="panel-h"><h2>Quanto paga Optima: ai negozi e a Effepi</h2><div class="legend" id="lg4"></div></div>
  <div class="kpis" id="kpis2" aria-label="Negozi ed Effepi"></div>
  <div class="chart" id="c4"></div>
  <div id="cmpBox"><h3 style="font-size:14px;margin:6px 0">Compenso medio per contratto{{ $data['historyEnd'] ? ', fino a '.\Illuminate\Support\Carbon::parse($data['historyEnd'].'-01')->translatedFormat('F Y') : '' }}</h3>
  <div class="tbl-wrap"><table id="cmpT"></table></div></div>
  <p class="foot">Negozi: inviti a fatturare di Optima ai singoli negozi. Effepi: invito di Optima a Effepi per gli stessi negozi. Il compenso medio usa solo i contratti presenti in entrambi gli inviti, con importo positivo.</p>
</section>
<section class="two">
  <div class="panel">
    <div class="panel-h"><h2>Prodotti: periodo A contro periodo B</h2>
      <div class="chips" role="group" aria-label="Segmento" id="per"></div></div>
    <div class="tbl-wrap"><table id="pt"></table></div>
    <p class="foot">A e B sono i periodi scelti in "Confronta". Pezzi: SIM per Mobile, contratti per Energia, Gas e ADSL/Fibra. Gli storni contano in negativo. Compensi pagati a Effepi.</p>
  </div>
  <div class="panel">
    <div class="panel-h"><h2>Pezzi al mese: prodotti non Mobile</h2><div class="legend" id="lg2"></div></div>
    <div class="chart" id="c2"></div>
    <ul class="notes" id="notes"></ul>
  </div>
</section>
<section class="panel" id="dealers">
  <div class="panel-h"><h2>Dealer: stato e azione proposta</h2><span class="foot">A e B sono i periodi scelti in "Confronta". Clicca un dealer per il dettaglio mese per mese e per prodotto.</span></div>
  <div class="toolbar">
    <input id="q" type="search" placeholder="Cerca dealer o comune" aria-label="Cerca dealer o comune">
    <select id="fs" aria-label="Filtra per stato"></select>
    <span class="count" id="cnt"></span>
    <span class="count" id="xlsMsg" role="status" style="margin-left:auto"></span><button class="chip" type="button" id="xlsBtn" title="Scarica in Excel i dealer mostrati, con i filtri e l'ordine attuali">Scarica Excel</button>
  </div>
  <div class="tbl-wrap"><table class="dt" id="dt"></table></div>
  <p class="foot">Stato calcolato sugli ultimi 3 mesi rispetto ai 3 precedenti: in crescita oltre +30%, in calo oltre −30%, fermo se a zero negli ultimi 3 mesi. "Nuovo": codice attivo da non più di 10 mesi. I negozi non più presenti nei cruscotti Optima sono segnati "non più in cruscotto". L\'azione è una proposta da verificare con chi segue il dealer.</p>
</section>
</div>
<script type="application/json" id="analisi-dati">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
<script src="{{ asset('js/analisi-portafoglio.js') }}?v={{ filemtime(public_path('js/analisi-portafoglio.js')) }}" defer></script>
@endif
@endsection
