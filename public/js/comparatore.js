/* Comparatore bollette: anteprima nel browser con le formule del file del cliente. Prezzi e indici arrivano dal portale
   (App\Services\ComparatorRates); il confronto salvato è ricalcolato dal server (App\Services\BillComparator): se cambia una formula, va cambiata in tutti e due. */
(function(){
const MESI=['Gennaio','Febbraio','Marzo','Aprile','Maggio','Giugno','Luglio','Agosto','Settembre','Ottobre','Novembre','Dicembre'];
const ABBR=['Gen','Feb','Mar','Apr','Mag','Giu','Lug','Ago','Set','Ott','Nov','Dic'];
const el=document.getElementById('bc-data');
if(!el)return;
const DATA=JSON.parse(el.textContent),V=DATA.values;
/* indici: chiave "2026-11" => prezzo, dal mese più vecchio al più recente */
const PUN=DATA.pun,PSV=DATA.psv;
const SIM_VAL=V.sim_value;let FIB_Y1=V.priv_fibra_y1,FIB_Y2=V.priv_fibra_y2;
/* mese: nome, anno, mese dopo */
const mName=k=>MESI[+k.slice(5)-1],mAbbr=k=>ABBR[+k.slice(5)-1],mYear=k=>k.slice(0,4);
const mNext=k=>{const y=+k.slice(0,4),m=+k.slice(5);return m===12?`${y+1}-01`:`${y}-${String(m+1).padStart(2,'0')}`};
const mPair=k=>{const n=mNext(k);return mYear(k)===mYear(n)?`${mName(k)} – ${mName(n)} ${mYear(n)}`:`${mName(k)} ${mYear(k)} – ${mName(n)} ${mYear(n)}`};
/* prezzo scritto come nelle offerte: 0,0803 · 0,20 · 9,00 */
const p2=v=>Number(v).toLocaleString('it-IT',{minimumFractionDigits:2,maximumFractionDigits:6});
const p0=v=>Number(v).toLocaleString('it-IT',{maximumFractionDigits:6});

const SVC={
  luce:{n:1,title:'Bolletta Luce',unit:'kWh',idx:'PUN',idxUnit:'€/kWh',data:PUN,ph:['200','38,50','9,00'],matter:'energia',
    help:'Nella bolletta cerca la voce “Spesa per la materia energia”: la quota per consumi è la parte che dipende dai kWh, la quota fissa è l\'importo mensile fisso della stessa voce. Inserisci gli importi IVA esclusa.',
    note:'Il <strong>PUN Index GME</strong> indicato nel menu del mese di riferimento viene determinato come media ponderata nazionale in monorario. L\'indice effettivamente applicato sarà calcolato sulla base dei prezzi zonali su base temporale, includendo anche prodotti con intervallo di mercato di 15 minuti.'},
  gas:{n:2,title:'Bolletta Gas',unit:'Smc',idx:'PSV',idxUnit:'€/Smc',data:PSV,ph:['50','32,00','16,50'],matter:'gas',
    help:'Nella bolletta cerca la voce “Spesa per la materia gas naturale”: la quota per consumi è la parte che dipende dagli Smc, la quota fissa è l\'importo mensile fisso della stessa voce. Inserisci gli importi IVA esclusa.',
    note:'Il <strong>PSV</strong> indicato nel menu del mese di riferimento è la media mensile del prezzo al Punto di Scambio Virtuale, espressa in €/Smc.'}
};
const state={mode:{luce:'m',gas:'m',net:'m'},sim:0,pick:{},seg:'priv'};
const $=id=>document.getElementById(id);
const saveBox=$('bc-save');
const eur=new Intl.NumberFormat('it-IT',{style:'currency',currency:'EUR'});
const f=v=>eur.format(v);
const sf=v=>(v<0?'−':'')+eur.format(Math.abs(v));
const idx=v=>v.toLocaleString('it-IT',{minimumFractionDigits:6,maximumFractionDigits:6});
const idx3=v=>v.toLocaleString('it-IT',{minimumFractionDigits:3,maximumFractionDigits:3});
/* nei consumi "1.200" è milleduecento, non 1,2 */
function num(id){const el=$(id);if(!el)return null;let s=el.value.trim();if(!s)return null;s=s.includes(',')||(/-cons|-smc/.test(id)&&/^\d{1,3}(\.\d{3})+$/.test(s))?s.replace(/\./g,'').replace(',','.'):s;const v=parseFloat(s);return isNaN(v)?null:v}

/* sezioni luce e gas */
function energyHTML(k,c){
  const last=Object.keys(c.data).slice(-12);
  const max=Math.max(...last.map(i=>c.data[i]));
  const bars=last.map(i=>[i,c.data[i]]).map(([i,v])=>`<div class="bcol" data-i="${i}"><span class="v">${idx3(v)}</span><span class="b" style="height:${(v/max*110).toFixed(0)}px"></span><span class="m">${mAbbr(i)}</span></div>`).join('');
  return `<section class="bc-card" style="--acc:var(--${k});--acc-ink:var(--${k}-ink);margin-bottom:18px" id="sec-${k}">
  <h2 class="sec-title"><span class="num">${c.n}</span>${c.title}</h2>
  <div class="modes" role="group" aria-label="Tipo di bolletta ${k}">
    <button type="button" data-svc="${k}" data-mode="m">Mensile</button>
    <button type="button" data-svc="${k}" data-mode="b">Bimestrale</button>
    <button type="button" data-svc="${k}" data-mode="n">Non ho Bolletta</button>
  </div>
  <div class="lcount" id="${k}-count-wrap" hidden><p class="eyebrow">Quante bollette ${k==='luce'?'luce':'gas'} vuoi confrontare? (massimo 5)</p><div class="modes five" role="group" aria-label="Numero di bollette ${k}">${[1,2,3,4,5].map(n=>`<button type="button" data-count="${n}" data-ck="${k}">${n}</button>`).join('')}</div></div>
  <details class="trend"><summary><span><strong>Andamento del ${c.idx}</strong><small>${mName(last[0])} ${mYear(last[0])} – ${mName(last[last.length-1])} ${mYear(last[last.length-1])} · ${c.idxUnit}</small></span><span class="chev" aria-hidden="true">▸</span></summary>
    <div class="bars" id="${k}-bars">${bars}</div></details>
  <div class="b1head" id="${k}-b1" hidden><p class="eyebrow">Bolletta 1</p><label class="field"><span class="lbl">Nome utenza</span><small>Facoltativo, es. ${k==='luce'?'Scala A, Ascensore, Illuminazione':'Riscaldamento centralizzato, Scala A'}</small><input id="${k}-name" type="text" placeholder="es. ${k==='luce'?'Scala A':'Riscaldamento'}" autocomplete="off"></label></div>
  <div class="grid2">
    <label class="field"><span class="lbl" id="${k}-mlbl">Mese di riferimento</span><select id="${k}-month"></select></label>
    <label class="field"><span class="lbl">Consumo (${c.unit})</span><input id="${k}-cons" type="text" inputmode="decimal" placeholder="es. ${c.ph[0]}"></label>
  </div>
  <div class="bill" id="${k}-bill">
    <p class="eyebrow">Dalla tua bolletta attuale</p>
    <details class="help"><summary>Dove trovo questo dato in bolletta?</summary><p>${c.help}</p></details>
    <div class="grid2">
      <label class="field"><span class="lbl">Quota per consumi (€)</span><small>Parte variabile ${c.matter}</small><input id="${k}-qc" type="text" inputmode="decimal" placeholder="es. ${c.ph[1]}"></label>
      <label class="field"><span class="lbl">Quota fissa (€/mese)</span><small>Quota fissa mensile</small><input id="${k}-qf" type="text" inputmode="decimal" placeholder="es. ${c.ph[2]}"></label>
    </div>
  </div>
  <div id="${k}-extra" class="xbills"></div>
  <p class="info">${c.note}</p>
</section>`;
}
$('energy').innerHTML=energyHTML('luce',SVC.luce)+energyHTML('gas',SVC.gas);
$('sim-modes').innerHTML=['Nessuna SIM','1 SIM','2 SIM','3 SIM','4 SIM','5 SIM'].map((t,i)=>`<button type="button" data-sim="${i}">${t}</button>`).join('');

function populate(k){
  const c=SVC[k],b=state.mode[k]==='b',sel=$(k+'-month'),d=c.data;
  const prev=sel.value;
  let h='';
  const keys=Object.keys(d).filter(i=>!b||d[mNext(i)]!==undefined).reverse();
  keys.forEach(i=>{h+=b?`<option value="${i}">${mPair(i)} — ${c.idx} medio ${idx((d[i]+d[mNext(i)])/2)} ${c.idxUnit}</option>`:`<option value="${i}">${mName(i)} ${mYear(i)} — ${c.idx} ${idx(d[i])} ${c.idxUnit}</option>`});
  sel.innerHTML=h;
  sel.value=keys.includes(prev)?prev:(keys[0]||'');
  $(k+'-mlbl').textContent=b?'Bimestre di riferimento':'Mese di riferimento';
  markBars(k);
}
function markBars(k){
  const i=$(k+'-month').value,b=state.mode[k]==='b';
  document.querySelectorAll('#'+k+'-bars .bcol').forEach(el=>{const j=el.dataset.i;el.classList.toggle('on',j===i||(b&&i&&j===mNext(i)))});
}
function setMode(k,mode){
  state.mode[k]=mode;
  document.querySelectorAll(`[data-svc="${k}"]`).forEach(bt=>bt.setAttribute('aria-pressed',String(bt.dataset.mode===mode)));
  if(k==='net'){const b=mode==='b';
    $('net-bill').hidden=$('net-type').hidden=mode==='n';
    $('net-f2').hidden=!b;
    $('net-eb').textContent=b?'Cosa paghi nel bimestre':'Cosa paghi nel mese';
    $('net-l1').textContent=b?'Canone internet M1 (€)':'Canone internet (€)';
    $('net-s1').textContent=b?'Primo mese':'Mensile';
    $('net-lm').textContent=b?'Modem/router bimestre (€)':'Modem/router mese (€)';
    $('net-lv').textContent=b?'Chiamate bimestre (€)':'Chiamate mese (€)';
    $('net-voc').placeholder=b?'es. 10,00':'es. 5,00'}
  else{$(k+'-bill').hidden=mode==='n';document.querySelectorAll('.xq-'+k).forEach(e=>e.hidden=mode==='n');populate(k)}
  calc();
}
const esc=s=>s.replace(/[&<>"]/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[ch]));
state.count={luce:1,gas:1};
function setCount(k,n){
  state.count[k]=n;const c=SVC[k],L=k==='luce';
  document.querySelectorAll(`[data-count][data-ck="${k}"]`).forEach(bt=>bt.setAttribute('aria-pressed',String(+bt.dataset.count===n)));
  const keep={};document.querySelectorAll('#'+k+'-extra input').forEach(i=>keep[i.id]=i.value);
  const v=id=>esc(keep[id]||'');
  let h='';for(let i=2;i<=n;i++)h+=`<div class="bill xbill"><p class="eyebrow">Bolletta ${L?'luce':'gas'} ${i}</p><div class="grid2">
    <label class="field"><span class="lbl">Nome utenza</span><small>Facoltativo</small><input id="${k}-name-${i}" type="text" placeholder="es. ${L?'Scala B':'Scala B'}" autocomplete="off" value="${v(k+'-name-'+i)}"></label>
    <label class="field"><span class="lbl">Consumo (${c.unit})</span><small>Stesso periodo della bolletta 1</small><input id="${k}-cons-${i}" type="text" inputmode="decimal" placeholder="es. ${L?'600':'300'}" value="${v(k+'-cons-'+i)}"></label>
    <label class="field xq-${k}"><span class="lbl">Quota per consumi (€)</span><small>Parte variabile ${c.matter}</small><input id="${k}-qc-${i}" type="text" inputmode="decimal" placeholder="es. ${L?'180,00':'250,00'}" value="${v(k+'-qc-'+i)}"></label>
    <label class="field xq-${k}"><span class="lbl">Quota fissa (€/mese)</span><small>Quota fissa mensile</small><input id="${k}-qf-${i}" type="text" inputmode="decimal" placeholder="es. 20,00" value="${v(k+'-qf-'+i)}"></label>
  </div></div>`;
  $(k+'-extra').innerHTML=h;
  document.querySelectorAll('.xq-'+k).forEach(e=>e.hidden=state.mode[k]==='n');
  calc();
}
function bills(k){
  if(state.seg!=='cond'){const x=energy(k);return x?[x]:[]}
  const out=[];
  for(let i=1;i<=(state.count[k]||1);i++){const s=i===1?'':'-'+i;const x=energy(k,s);if(!x)continue;
    const el=$(k+'-name'+s),nm=el?el.value.trim():'';
    x.label=`Bolletta ${i}${nm?' · '+esc(nm):''}`;out.push(x)}
  return out;
}
function setNtype(t){state.ntype=t;$('net-fv').hidden=t!=='illimitate';document.querySelectorAll('[data-ntype]').forEach(bt=>bt.setAttribute('aria-pressed',String(bt.dataset.ntype===t)));calc()}
function setSim(n){
  state.sim=n;
  document.querySelectorAll('[data-sim]').forEach(bt=>bt.setAttribute('aria-pressed',String(+bt.dataset.sim===n)));
  const keep={};document.querySelectorAll('#sim-fields input').forEach(i=>keep[i.id]=i.value);
  let h='';for(let i=1;i<=n;i++)h+=`<label class="field"><span class="lbl">Canone SIM ${i} (€/mese)</span><small id="sim-s${i}"></small><input id="sim-c${i}" type="text" inputmode="decimal" placeholder="es. 9,99" value="${keep['sim-c'+i]||''}"></label>`;
  $('sim-fields').innerHTML=h;$('sim-fields').hidden=n===0;
  calc();
}

function energy(k,s=''){
  const mode=state.mode[k],m=mode==='b'?2:1,i=$(k+'-month').value,d=SVC[k].data;
  const C=num(k+'-cons'+s);
  if(!(C>0)||!i)return null;
  const P=m===2?(d[i]+d[mNext(i)])/2:d[i];
  const pi=idx(P),q=C.toLocaleString('it-IT');
  const L=k==='luce',cond=state.seg==='cond',biz=state.seg==='biz';
  let offers;
  if(cond)offers=[L
    ?{id:'lcond',name:'Luce Condominio',lines:[[`PUN (${pi}) + spread ${p2(V.cond_luce_spread)} × ${q} kWh`,C*(P+V.cond_luce_spread)],[`CCV ${p2(V.cond_luce_ccv)} €/kWh`,C*V.cond_luce_ccv],[`Contributo integrativo ${p2(V.cond_luce_contrib)} €/kWh`,C*V.cond_luce_contrib],['Quota fissa (CCF)',V.cond_luce_qf*m]]}
    :{id:'gcond',name:'Gas Condominio',lines:[[`PSV (${pi}) + spread ${p2(V.cond_gas_spread)} × ${q} Smc`,C*(P+V.cond_gas_spread)],[`CCV ${p2(V.cond_gas_ccv)} €/Smc`,C*V.cond_gas_ccv],['Quota fissa (CCF)',V.cond_gas_qf*m]]}];
  else if(biz)offers=[L
    ?{id:'lbiz',name:'Luce Business',lines:[[`PUN (${pi}) + spread ${p2(V.biz_luce_spread)} × ${q} kWh`,C*(P+V.biz_luce_spread)],[`CCV ${p2(V.biz_luce_ccv)} €/kWh`,C*V.biz_luce_ccv],['Quota fissa (CCF)',V.biz_luce_qf*m]]}
    :{id:'gbiz',name:'Gas Business',lines:[[`PSV (${pi}) + spread ${p2(V.biz_gas_spread)} × ${q} Smc`,C*(P+V.biz_gas_spread)],['Quota fissa (CCF)',V.biz_gas_qf*m]]}];
  else if(L)offers=[
    {id:'index',name:'Luce Variabile',rule:`PUN + ${p2(V.priv_luce_var_spread)} €/kWh<br>quota fissa ${p2(V.priv_luce_var_qf)} €/mese`,desc:'Segue il PUN: conviene se il mercato scende.',
      lines:[[`PUN (${pi}) + ${p2(V.priv_luce_var_spread)} × ${q} kWh`,C*(P+V.priv_luce_var_spread)],['Quota fissa',V.priv_luce_var_qf*m]]},
    {id:'mista',name:'Luce Mista',rule:`50% PUN + ${p2(V.priv_luce_mista_spread)} · 50% a ${p2(V.priv_luce_mista_fix)} €/kWh<br>quota fissa ${p2(V.priv_luce_mista_qf)} €/mese`,desc:'Via di mezzo: metà dei consumi a prezzo fisso.',
      lines:[[`50% PUN (${pi}) + ${p2(V.priv_luce_mista_spread)}`,0.5*C*(P+V.priv_luce_mista_spread)],[`50% prezzo fisso ${p2(V.priv_luce_mista_fix)} €/kWh`,0.5*C*V.priv_luce_mista_fix],['Quota fissa',V.priv_luce_mista_qf*m]]},
    {id:'fissa',name:'Luce Fissa',rule:`prezzo fisso ${p2(V.priv_luce_fissa_fix)} €/kWh<br>quota fissa ${p2(V.priv_luce_fissa_qf)} €/mese · vincolo ${V.fissa_months} mesi`,desc:`Prezzo bloccato per ${V.fissa_months} mesi: non segue gli aumenti del PUN.`,
      lines:[[`Prezzo fisso ${p2(V.priv_luce_fissa_fix)} €/kWh × ${q} kWh`,C*V.priv_luce_fissa_fix],['Quota fissa',V.priv_luce_fissa_qf*m]]}];
  else offers=[{id:'gas',name:'Gas Variabile',lines:[[`PSV (${pi}) + ${p2(V.priv_gas_spread)} × ${q} Smc`,C*(P+V.priv_gas_spread)],['Quota fissa',V.priv_gas_qf*m]]}];
  offers.forEach(o=>o.cost=o.lines.reduce((s,l)=>s+l[1],0));
  const best=offers.reduce((a,o)=>o.cost<a.cost?o:a);
  const rec=offers.find(o=>o.id==='mista')||best;
  const ch=offers.find(o=>o.id===state.pick[k])||rec;
  let cur=null,qc=null,qfm=0;
  if(mode!=='n'){qc=num(k+'-qc'+s);qfm=(num(k+'-qf'+s)||0)*m;if(qc!==null)cur=qc+qfm}
  const period=mode==='b'?mPair(i):`${mName(i)} ${mYear(i)}`;
  return {m,P,C,offers,best,rec,ch,cur,qc,qfm,period,mode};
}

const FIX_EX=Math.min(10,Math.max(1,V.fissa_months-1));
const FIX_MSG=`La Luce Fissa ha un <strong>vincolo di ${V.fissa_months} mesi</strong>. Se il cliente recede prima della scadenza, paga <strong>${p0(V.fissa_penalty)} € al mese per ogni mese residuo</strong> fino ai ${V.fissa_months} mesi (esempio: recesso al ${FIX_EX}° mese = ${V.fissa_months-FIX_EX} mesi × ${p0(V.fissa_penalty)} € = ${p0((V.fissa_months-FIX_EX)*V.fissa_penalty)} €).`;
function fixRelevant(r){return !!r&&r.offers.some(o=>o.id==='fissa')&&(r.best.id==='fissa'||r.ch.id==='fissa')}
function fixWarnHTML(r){if(!fixRelevant(r))return '';
  const why=r.best.id==='fissa'?'In questo periodo la <strong>Luce Fissa è più bassa</strong> della Mista consigliata.':'Hai selezionato la <strong>Luce Fissa</strong>.';
  return `<div class="fix-warn" role="note"><p class="fw-t">⚠ Ricorda al cliente il vincolo</p><p>${why} ${FIX_MSG}</p></div>`}
function svcBlock(k,r){
  const c=SVC[k],per=r.m===2?'bimestre':'mese';
  const dl=(lines,tot)=>`<dl>${lines.map(l=>`<div class="ln"><dt>${l[0]}</dt><dd>${f(l[1])}</dd></div>`).join('')}<div class="ln tot"><dt>Totale ${per}</dt><dd>${f(tot)}</dd></div></dl>`;
  let chooser='';
  if(r.offers.length>1){
    const tiles=r.offers.map(o=>{const sel=o===r.ch;
      return `<button type="button" class="offer${sel?' sel':''}" data-pick="${o.id}" data-svc-pick="${k}" aria-pressed="${sel}">
        <span class="o-name">${o.name}</span><span class="o-rule">${o.rule}</span>
        <span class="o-cost">${f(o.cost)} <small>/${per}</small></span>
        ${o.id==='mista'&&o===r.rec?'<span class="chip rec">★ Consigliata</span>':''}${sel?'<span class="chip navy">Selezionata</span>':''}${o===r.best?`<span class="chip green">Più economica questo ${per}</span>`:''}
        <span class="o-desc">${o.desc}</span></button>`}).join('');
    chooser=`<div class="chooser"><p class="ch-t">Offerte luce: scegli quale proporre</p>
      <p class="ch-s">Calcolate su ${r.period} (${c.idx} ${r.m===2?'medio ':''}${idx(r.P)}) con i consumi inseriti. All'inizio è selezionata la <strong>Luce Mista, offerta consigliata</strong>: tocca un'altra offerta per usarla nel confronto con la bolletta attuale.</p>${fixWarnHTML(r)}
      <div class="offers">${tiles}</div></div>`;
  }
  const left=r.cur!==null
    ?`<p class="price">${f(r.cur)}</p>${dl([['Quota consumo',r.qc],['Parte fissa',r.qfm]],r.cur)}`
    :`<p class="empty">${r.mode==='n'?'Il cliente non ha una bolletta da confrontare.':'Inserisci la quota per consumi della bolletta attuale.'}</p>`;
  let badge='';
  if(r.cur!==null){const d=r.cur-r.ch.cost;
    badge=d>=0?`<span class="badge">✓ Convenienza Nuova</span><p class="save pos">Risparmio ${f(d)} nel ${per}</p>`
              :`<span class="badge off">Bolletta attuale più bassa</span><p class="save neg">Maggiore spesa ${f(-d)} nel ${per}</p>`}
  return `<div class="res-svc" style="--ink:var(--fg)">
    <h3>${k==='luce'?'Luce':'Gas'}${r.label?' · '+r.label:''} <small>(solo materia ${k==='luce'?'energia':'gas'} + quota fissa) · ${r.period} · ${r.C.toLocaleString('it-IT')} ${c.unit}</small></h3>
    ${chooser}
    <div class="duo">
      <div class="side"><p class="kicker">Fornitore attuale</p><h4>Bolletta attuale</h4>${left}</div>
      <div class="side new"><p class="kicker">Offerta nuova</p><h4>Super Casa Smart — ${r.ch.name}</h4><p class="price">${f(r.ch.cost)}</p>${badge}${dl(r.ch.lines,r.ch.cost)}</div>
    </div></div>`;
}

function calc(){
  const lbs=bills('luce'),gbs=bills('gas'),cond=state.seg==='cond';
  const r={luce:lbs[0]||null,gas:gbs[0]||null};
  const active=!!(r.luce||r.gas);
  const both=!!(r.luce&&r.gas);
  const pill=$('extra-pill');pill.className='pill'+(both?' ok':'');pill.textContent=both?'Attivabile per questo cliente':'Serve l\'attivazione di luce e gas';

  const rows=[];
  for(const [k,x] of [...lbs.map(b=>['luce',b]),...gbs.map(b=>['gas',b])]){if(!x)continue;
    rows.push({svc:(k==='luce'?'Luce':'Gas')+(x.label?' · '+x.label:'')+` <small>offerta ${x.ch.name}</small>`,att:x.cur!==null?x.cur/x.m:null,noi:x.ch.cost/x.m,save:x.cur!==null?(x.cur-x.ch.cost)/x.m:null,note:''})}
  const biz=state.seg==='biz',n=state.sim,freeMax=biz?1:(both?2:1),free=Math.min(n,freeMax);
  for(let i=1;i<=n;i++){const s=$('sim-s'+i);if(!s)continue;
    s.textContent=!active?'Omaggio con un contratto luce o gas':(i===1?'Omaggio · intestata al titolare della bolletta':(i===2&&both&&!biz?'Omaggio · intestata a un\'altra persona (Super SIM Extra)':'Non omaggio · esclusa dal risparmio'))}
  if(n>0){let att=0,fb=false;
    for(let i=1;i<=free;i++){const v=num('sim-c'+i);if(v===null){att+=SIM_VAL;fb=true}else att+=v}
    const det=[];if(n>free)det.push(`${n-free} SIM non omaggio, escluse`);if(fb)det.push(`canone non inserito: valore ${p0(SIM_VAL)} €`);
    rows.push({svc:`SIM omaggio × ${free}${det.length?` <small>${det.join(' · ')}</small>`:''}`,att,noi:0,save:active?att:null,note:active?'':'Serve un contratto luce o gas'})}
  const nm=state.mode.net,c1=num('net-c1'),c2=num('net-c2'),mod=(num('net-mod')||0)+(state.ntype==='illimitate'?(num('net-voc')||0):0);
  let att=null;
  if(nm==='m'&&c1!==null)att=c1+mod;
  if(nm==='b'&&(c1!==null||c2!==null))att=((c1!==null?c1:c2)+(c2!==null?c2:c1)+mod)/2;
  if(nm!=='n'&&att!==null){
    const tipo=state.ntype==='illimitate'?'chiamate illimitate':'voce a consumo';
    rows.push({svc:`Fibra <small>attuale: internet + ${tipo} · dal 13° mese risparmio ${sf(att-FIB_Y2)} al mese</small>`,att,noi:FIB_Y1,save:active?att-FIB_Y1:null,note:active?'':'Serve un contratto luce o gas'})}

  const body=$('res-body');
  saveBox.hidden=!rows.length;
  if(!rows.length){body.innerHTML='<p class="empty">Inserisci i consumi di luce o gas per vedere il confronto con le nostre offerte.</p>';return}

  const counted=rows.filter(x=>x.save!==null);
  const tot=counted.reduce((s,x)=>s+x.save,0);
  const attT=counted.reduce((s,x)=>s+x.att,0);
  const pct=attT>0?Math.round(tot/attT*100):0;
  const chips=counted.map(x=>`<span class="sv-chip ${x.save>=0?'':'neg'}">${x.svc.replace(/ <small>.*$/,'')} ${x.save>=0?'−':'+'}${f(Math.abs(x.save))}/mese</span>`).join('');
  const total=counted.length?(tot>=0
    ?`<div class="hero-save"><p class="hs-k">${cond?'Il condominio risparmia':'Il cliente risparmia'}</p><p class="hs-big">${f(tot*12)} <span>all'anno</span></p>
       <p class="hs-sub"><strong>${f(tot)} al mese</strong>${pct>0?` · <strong>−${pct}%</strong> sulla spesa attuale`:''}${rows.some(x=>x.svc.startsWith('Fibra'))?' · fibra al prezzo del primo anno':''}</p>
       <div class="sv-chips">${chips}</div></div>`
    :`<div class="hero-save neg"><p class="hs-k">Con le nostre offerte ${cond?'il condominio':'il cliente'} spenderebbe di più</p><p class="hs-big">${f(-tot*12)} <span>all'anno</span></p>
       <p class="hs-sub">${f(-tot)} al mese</p><div class="sv-chips">${chips}</div></div>`)
    :'<p class="empty">Inserisci gli importi della bolletta attuale per calcolare il risparmio.</p>';

  const tr=rows.map(x=>`<tr><td>${x.svc}</td><td>${x.att!==null?f(x.att):'—'}</td><td>${f(x.noi)}</td>
    <td>${x.save!==null?`<span class="save-pill${x.save>=0?'':' neg'}">${sf(x.save)}</span>`:'—'}${x.note?`<small>${x.note}</small>`:''}</td>
    <td>${x.save!==null?`<span class="save-pill${x.save>=0?'':' neg'}">${sf(x.save*12)}</span>`:'—'}</td></tr>`).join('');
  const table=`<div class="tbl-wrap"><table><thead><tr><th>Servizio</th><th>Spesa attuale al mese</th><th>Con noi al mese</th><th>Risparmio al mese</th><th>Risparmio l'anno</th></tr></thead>
    <tbody>${tr}</tbody>${counted.length?`<tfoot><tr><td>Totale</td><td></td><td></td><td class="${tot>=0?'pos':'neg'}">${sf(tot)}</td><td class="${tot>=0?'pos':'neg'}">${sf(tot*12)}</td></tr></tfoot>`:''}</table></div>`;

  body.innerHTML=total+`<div style="height:12px"></div>`+table+lbs.map(x=>svcBlock('luce',x)).join('')+gbs.map(x=>svcBlock('gas',x)).join('');
}

/* eventi */
const SUBS={home:'Privati, Business e Condomini · Energia + Telecomunicazioni',
  cond:'Condomini · Offerta Luce Condominio (PUN + spread) · Offerta Gas Condominio (PSV + spread)',
  priv:'Clienti Privati · Offerta Luce Variabile / Mista / Fissa · Offerta Variabile Gas · Offerta Sempre Connessi',
  biz:'Clienti Business · Partita IVA · Offerta Luce PUN Business · Offerta Variabile Gas Business · Offerta Sempre Connessi'};
const SIM_RULE={priv:$('sim-rule').innerHTML,
  biz:`SIM omaggio: <strong>1 sola SIM</strong> con luce, gas o entrambi. Nel risparmio conta il canone attuale della SIM omaggio; se il canone non è inserito vale ${p0(SIM_VAL)} €/mese.`};
const netRule=(y1,y2)=>`Con almeno un contratto luce o gas la fibra costa ${p2(y1)} €/mese per i primi 12 mesi e ${y2>0?p2(y2)+' €/mese dal 13° mese':'<strong>diventa gratuita dal 13° mese</strong>'}.`;
const NET_RULE={priv:netRule(V.priv_fibra_y1,V.priv_fibra_y2),biz:netRule(V.biz_fibra_y1,V.biz_fibra_y2)};
function go(v){fixShown=false;
  $('view-home').hidden=v!=='home';
  $('view-priv').hidden=v==='home';
  $('hero-sub').textContent=SUBS[v];
  if(v!=='home'){
    state.seg=v;state.pick={};
    const biz=v==='biz',cond=v==='cond';
    FIB_Y1=biz?V.biz_fibra_y1:V.priv_fibra_y1;FIB_Y2=biz?V.biz_fibra_y2:V.priv_fibra_y2;
    $('sim-promo').hidden=biz;
    $('sec-pay').hidden=biz||cond;$('sec-agev').hidden=!biz;
    ['sec-sim','sec-net','sec-serv'].forEach(id=>$(id).hidden=cond);
    ['luce-count-wrap','luce-b1','gas-count-wrap','gas-b1','act-box'].forEach(id=>$(id).hidden=!cond);
    $('sim-rule').innerHTML=SIM_RULE[v]||'';
    $('net-rule').innerHTML=NET_RULE[v]||'';
    /* nuovo cliente: campi vuoti e selezioni di partenza */
    document.querySelectorAll('#view-priv input:not([type=hidden])').forEach(i=>{if(!i.closest('#bc-save'))i.value=''});
    $('dep-l-type').value='';deposits();
    $('ag-ateco-res').hidden=$('ag-att-res').hidden=true;
    setCount('luce',1);setCount('gas',1);
    setMode('luce','m');setMode('gas','m');setSim(0);setMode('net','n');setNtype('consumo');
  }
  window.scrollTo({top:0});
}
document.addEventListener('click',e=>{
  const g=e.target.closest('[data-go]');if(g){go(g.dataset.go);return}
  const lc=e.target.closest('[data-count]');if(lc){setCount(lc.dataset.ck,+lc.dataset.count);return}
  const m=e.target.closest('[data-mode]');if(m){setMode(m.dataset.svc,m.dataset.mode);return}
  const s=e.target.closest('[data-sim]');if(s){setSim(+s.dataset.sim);return}
  const t=e.target.closest('[data-ntype]');if(t){setNtype(t.dataset.ntype);return}
  const p=e.target.closest('[data-pick]');if(p){state.pick[p.dataset.svcPick]=p.dataset.pick;calc();if(p.dataset.pick==='fissa')openFix('Hai selezionato la Luce Fissa.');return}
  if(e.target.closest('[data-fix-close]')||e.target.id==='fix-modal'){closeFix()}
});
/* agevolazioni fiscali business */
function showRes(id,cls,html){const el=$(id);el.className='ag-res '+cls;el.innerHTML=html;el.hidden=false}
function checkAteco(){
  const raw=$('ag-ateco').value.trim().toUpperCase().replace(/\s/g,'');
  if(!raw){showRes('ag-ateco-res','unk','Inserisci il codice ATECO della visura camerale.');return}
  const SEZ={A:'A · Agricoltura, silvicoltura e pesca',B:'B · Estrazione di minerali da cave e miniere',C:'C · Attività manifatturiere'};
  const m=raw.match(/^([A-Z])?\.?(\d{1,2})?/);
  const sez=m[1]||null,div=m[2]?parseInt(m[2],10):null,dd=div!==null?String(div).padStart(2,'0'):'';
  const dsez=div===null?null:div>=1&&div<=3?'A':div>=5&&div<=9?'B':div>=10&&div<=33?'C':null;
  if(div!==null&&sez&&sez!==dsez&&(dsez||SEZ[sez])){showRes('ag-ateco-res','unk',`La lettera ${sez} non corrisponde alla divisione ${dd}: controlla il codice sulla visura.`);return}
  const s=div!==null?dsez:sez;
  if(div===null&&!sez)showRes('ag-ateco-res','unk','Codice non riconosciuto: inserisci per esempio 25.11, C25 o 10.');
  else if(s&&SEZ[s])showRes('ag-ateco-res','yes',`✓ ${div!==null?'Divisione '+dd+' · ':''}Sezione ${SEZ[s]}: ha diritto all'IVA agevolata al 10%.`);
  else showRes('ag-ateco-res','no',`✗ ${div!==null?'La divisione '+dd:'La sezione '+sez} non rientra nelle sezioni A, B o C: si applica l'IVA ordinaria al 22%.`);
}
const ACC_SI=['ristorant','trattori','pizzer','osteri','bar','caff','pub','gelater','pasticcer','panific','forno','rosticcer','gastronom','hotel','albergh','b&b','bed and breakfast','agritur','ostell','campegg','residence','affittacamer','ricettiv','agricol','allevament','serra','artigian','officin','laborator','falegnam','carrozzer','tipograf','lavanderi','tintori','parrucch','barbier','estetist','industri','fabbric','stabiliment','manifattur','produzion','caseifici','macelleri','negozi','commerci','supermercat','market','alimentar','palestr','piscin','impianto sportiv','casa di riposo','rsa','casa di cura'];
const ACC_NO=['studio','uffic','avvocat','commercialist','notai','condomin','abitazion','domestic','privat'];
function checkAtt(){
  const v=$('ag-att').value.trim(),l=v.toLowerCase();
  if(!v){showRes('ag-att-res','unk','Inserisci la tipologia di attività svolta.');return}
  const has=w=>new RegExp('(^|[^a-zà-ù])'+w.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).test(l);
  if(ACC_SI.some(has))showRes('ag-att-res','yes',`✓ «${v}» rientra negli usi industriali: ha diritto all'aliquota agevolata dell'accisa sul gas.`);
  else if(ACC_NO.some(has))showRes('ag-att-res','no',`✗ «${v}» non rientra negli usi industriali: si applica l'accisa per usi civili.`);
  else showRes('ag-att-res','unk',`Attività «${v}» non riconosciuta automaticamente: verifica con il consulente fiscale.`);
}
function deposits(){
  const r=+$('dep-l-type').value,kw=num('dep-l-kw'),lr=$('dep-l-res');
  if(!r||!(kw>0))lr.textContent='Scegli il tipo di cliente e inserisci la potenza.';
  else if($('dep-l-type').selectedOptions[0].dataset.max&&kw>16.5)lr.textContent='Oltre 16,5 kW il deposito non segue questa tabella: verifica le condizioni contrattuali.';
  else lr.innerHTML=`Deposito luce: <strong>${f(r*kw)}</strong> (${kw.toLocaleString('it-IT')} kW × ${r.toLocaleString('it-IT',{minimumFractionDigits:2})} €)`;
  const s=num('dep-g-smc'),gr=$('dep-g-res');
  if(!(s>0))gr.textContent='Inserisci il consumo annuo.';
  else if(s>5000)gr.innerHTML='Deposito gas: <strong>1 mensilità*</strong> di consumo medio annuo, al netto delle imposte';
  else gr.innerHTML=`Deposito gas: <strong>${f(s<=500?V.dep_gas_500:s<=1500?V.dep_gas_1500:s<=2500?V.dep_gas_2500:V.dep_gas_5000)}</strong>`;
}
document.addEventListener('input',e=>{if(e.target.id&&e.target.id.startsWith('dep-')){deposits();return}if(e.target.matches('input'))calc()});
document.addEventListener('change',e=>{if(e.target.id==='dep-l-type'){deposits();return}if(e.target.matches('#luce-month,#gas-month')){markBars(e.target.id.split('-')[0]);calc()}checkFixPopup()});
/* popup vincolo Luce Fissa */
let fixShown=false,lastFocus=null;
function openFix(why){$('fix-why').innerHTML=why;$('fix-msg').innerHTML=FIX_MSG;lastFocus=document.activeElement;$('fix-modal').hidden=false;$('fix-ok').focus()}
function closeFix(){$('fix-modal').hidden=true;if(lastFocus&&lastFocus.focus)try{lastFocus.focus()}catch(_){}}
function checkFixPopup(){if(state.seg!=='priv'){fixShown=false;return}const r=energy('luce');
  const cheaper=!!r&&r.offers.some(o=>o.id==='fissa')&&r.best.id==='fissa';
  if(cheaper&&!fixShown){fixShown=true;openFix('Con questi consumi e questo PUN la <strong>Luce Fissa è più bassa</strong> della Mista consigliata.')}
  if(!cheaper)fixShown=false}
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!$('fix-modal').hidden)closeFix()});
document.addEventListener('keydown',e=>{const g=e.target.closest&&e.target.closest('article[data-go]');if(g&&(e.key==='Enter'||e.key===' ')){e.preventDefault();go(g.dataset.go)}});
$('ag-ateco-btn').addEventListener('click',checkAteco);
$('ag-att-btn').addEventListener('click',checkAtt);
$('ag-ateco').addEventListener('keydown',e=>{if(e.key==='Enter')checkAteco()});
$('ag-att').addEventListener('keydown',e=>{if(e.key==='Enter')checkAtt()});

/* salvataggio: il server ricalcola tutto da questi dati */
function collect(){
  const en=k=>({mode:state.mode[k],month:$(k+'-month').value,pick:state.pick[k]||null,
    bills:Array.from({length:state.seg==='cond'?state.count[k]:1},(_,i)=>{const s=i?'-'+(i+1):'';const nm=$(k+'-name'+s);
      return {name:state.seg==='cond'&&nm?nm.value.trim().slice(0,60):'',cons:num(k+'-cons'+s),qc:num(k+'-qc'+s),qf:num(k+'-qf'+s)}})});
  return {seg:state.seg,luce:en('luce'),gas:en('gas'),
    sim:{n:state.sim,fees:Array.from({length:state.sim},(_,i)=>num('sim-c'+(i+1)))},
    net:{mode:state.mode.net,type:state.ntype,c1:num('net-c1'),c2:num('net-c2'),voc:num('net-voc'),mod:num('net-mod')}};
}
saveBox.addEventListener('submit',()=>{$('bc-payload').value=JSON.stringify(collect())});

/* riparte da un confronto salvato (o dai dati scritti, se il salvataggio non è riuscito) */
function restore(d){
  const set=(id,v)=>{const e=$(id);if(e)e.value=v===null||v===undefined?'':typeof v==='number'?v.toLocaleString('it-IT',{maximumFractionDigits:6,useGrouping:false}):v};
  go(d.seg);
  ['luce','gas'].forEach(k=>{const x=d[k];
    if(d.seg==='cond')setCount(k,x.bills.length);
    if(x.pick)state.pick[k]=x.pick;
    setMode(k,x.mode);
    const sel=$(k+'-month');if([...sel.options].some(o=>o.value===x.month))sel.value=x.month;
    markBars(k);
    x.bills.forEach((b,i)=>{const s=i?'-'+(i+1):'';set(k+'-name'+s,b.name);set(k+'-cons'+s,b.cons);set(k+'-qc'+s,b.qc);set(k+'-qf'+s,b.qf)})});
  setSim(+d.sim.n);(d.sim.fees||[]).forEach((v,i)=>set('sim-c'+(i+1),v));
  setNtype(d.net.type);setMode('net',d.net.mode);
  set('net-c1',d.net.c1);set('net-c2',d.net.c2);set('net-voc',d.net.voc);set('net-mod',d.net.mod);
  calc();
}
if(DATA.start&&DATA.start.seg&&DATA.start.luce&&DATA.start.gas&&DATA.start.sim&&DATA.start.net)restore(DATA.start);
})();
