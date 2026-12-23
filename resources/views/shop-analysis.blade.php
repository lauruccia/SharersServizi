@extends('layouts.area')
@section('title', 'Analisi punto vendita')

{{-- Pagina "Analisi punto vendita" del cliente (Drive, cartella EFFEPI MASTER) con i dati del portale. Nessun importo di Effepi. --}}
@section('content')
<link rel="stylesheet" href="{{ asset('css/analisi.css') }}?v={{ filemtime(public_path('css/analisi.css')) }}">
@if (! $data['shops'])
    <h1>Analisi punto vendita</h1>
    <div class="ef-empty">Ancora nessun negozio con pezzi o compensi.</div>
@else
<div class="pv">
<header>
    <div>
      <div class="eyebrow">Optima Italia · Analisi punto vendita</div>
      <h1 id="title">Punto vendita</h1>
      <p class="sub" id="subtitle"></p>
      <div class="hdmeta"><span id="codTxt" class="cod"></span><span id="rankBadge"></span></div>
    </div>
    <div class="hd-r" id="lockArea"></div>
  </header>

  <section class="bar" aria-label="Filtri">
    <div class="row" id="scopeRow">
      <div class="grp"><span class="lbl">Area</span><div class="grp" id="areas" role="group" aria-label="Area"></div></div>
      <div class="grp"><label for="agent">Agente</label><select id="agent"></select></div>
    </div>
    <div class="row simrow" id="simRow" hidden>
      <span class="simtag">Simulazione</span><span id="simTxt"></span>
      <div class="grp" id="simList"></div>
      <button class="btn" type="button" id="simReset">Rimetti tutti i negozi</button>
    </div>
    <div class="row" id="shopRow">
      <div class="grp" style="flex:1 1 520px">
        <label for="shop">Negozio</label>
        <input id="q" type="search" placeholder="Cerca negozio o comune" aria-label="Cerca negozio o comune">
        <select id="shop" aria-label="Negozio"></select>
      </div>
    </div>
    <div class="row">
      <div class="grp"><span class="lbl">Periodo</span><div class="grp" id="pres" role="group" aria-label="Periodo"></div></div>
      <div class="grp" id="custom">
        <label for="from">Da</label><select id="from"></select>
        <label for="to">A</label><select id="to"></select>
      </div>
      <div class="grp xls"><span class="foot" id="xlsMsg" role="status"></span><button class="btn pri" type="button" id="xlsBtn">Scarica Excel</button></div>
    </div>
    <div class="row">
      <div class="grp"><span class="lbl">Confronta con</span><div class="grp" id="cmp" role="group" aria-label="Confronto"></div></div>
      <div class="grp" id="ccustom">
        <label for="cfrom">Da</label><select id="cfrom"></select>
        <label for="cto">A</label><select id="cto"></select>
      </div>
      <span class="foot" id="cmpTxt"></span>
    </div>
  </section>

  <section class="kpis" id="kpis" aria-label="Sintesi del periodo"></section>

  <section class="panel">
    <div class="panel-h"><h2>Compensi riconosciuti da Optima</h2><div class="legend" id="lg1"></div></div>
    <div class="chart" id="c1"></div>
  </section>

  <section class="panel">
    <div class="panel-h"><h2>Servizi attivati</h2><div class="legend" id="lg2"></div></div>
    <div class="lines" id="lines"></div>
    <div class="charts4">
      <div class="ch"><h3><i class="sw" style="background:var(--S)"></i>SIM mobile al mese</h3><div class="chart" id="cS"></div></div>
      <div class="ch"><h3><i class="sw" style="background:var(--L)"></i>Luce al mese</h3><div class="chart" id="cL"></div></div>
      <div class="ch"><h3><i class="sw" style="background:var(--G)"></i>Gas al mese</h3><div class="chart" id="cG"></div></div>
      <div class="ch"><h3><i class="sw" style="background:var(--A)"></i>Fibra / ADSL al mese</h3><div class="chart" id="cA"></div></div>
    </div>
    <p class="foot" id="srcNote"></p>
  </section>

  <section class="panel" id="simSec" hidden>
    <div class="panel-h"><h2>Simula un mese</h2><button class="btn" type="button" id="simClear">Svuota</button></div>
    <p class="foot" id="simIntro"></p>
    <div class="simgrid" id="simIn"></div>
    <div class="simout">
      <div class="simbig"><span class="eyebrow">Compenso totale simulato del mese</span><span class="v" id="simTot">€ 0</span><span class="d" id="simTotD"></span></div>
      <div class="simbig"><span class="eyebrow">Punti (5 · 3 · 1)</span><span class="v" id="simPts">0</span><span class="d" id="simPtsD"></span></div>
    </div>
    <div class="tbl"><table id="simTab"></table></div>
    <p class="foot" id="simNote"></p>
  </section>

  <section class="panel" id="pesoSec" hidden>
    <div class="panel-h"><h2 id="pesoTitle">Peso dei negozi nel portafoglio</h2>
      <div class="grp"><span class="lbl">Misura</span><div class="grp" id="pesoMis" role="group" aria-label="Misura del peso"></div></div></div>
    <p class="foot" id="pesoTxt"></p>
    <h3 style="font-size:15px">Andamento del peso mese per mese</h3>
    <div class="legend" id="pesoLg"></div>
    <div class="chart" id="pesoChart"></div>
    <div class="tbl"><table class="pz" id="pesoTab"></table></div>
    <p class="foot" id="pesoNote"></p>
  </section>

  <section class="panel" id="cmpPSec">
    <div class="panel-h"><h2>Confronto tra portafogli</h2>
      <div class="grp"><span class="lbl">Andamento in</span><div class="grp" id="cpMis" role="group" aria-label="Misura del grafico"></div></div></div>
    <div class="row"><span class="lbl">Portafogli</span><div class="grp" id="cpSel" role="group" aria-label="Portafogli da confrontare"></div></div>
    <p class="foot" id="cpTxt"></p>
    <div class="tbl"><table class="cp" id="cpTab"></table></div>
    <h3 style="font-size:15px" id="cpChartT"></h3>
    <div class="legend" id="cpLg"></div>
    <div class="chart" id="cpChart"></div>
    <p class="foot" id="cpNote"></p>
  </section>

  <section class="panel">
    <div class="panel-h"><h2>Dettaglio mese per mese</h2></div>
    <div class="tbl"><table id="tab"></table></div>
    <p class="foot" id="note"></p>
  </section>

  <section class="panel" id="yoySec">
    <div class="panel-h"><h2>Confronto con l’anno precedente</h2><span class="foot" id="yoyTxt"></span></div>
    <div class="tbl"><table class="yt" id="yoyTab"></table></div>
    <p class="foot" id="yoyNote"></p>
  </section>
  @if ($staff)<p class="foot">L'agente di ogni negozio è quello della <a class="ef-link" href="{{ route('manager.network', 'dealer') }}">Rete</a>. Per i negozi dello storico non ancora abbinati a un dealer si sceglie da <a class="ef-link" href="{{ route('manager.analysis.shops') }}">Negozi dello storico</a>.</p>@endif
</div>
<script type="application/json" id="pdv-dati">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
<script src="{{ asset('js/analisi-negozio.js') }}?v={{ filemtime(public_path('js/analisi-negozio.js')) }}" defer></script>
@endif
@endsection
