// Analisi punto vendita: pagina del cliente portata nel portale il 23/12/2026.
// I dati arrivano dal server (App\Services\PortfolioAnalysis::shops) nel tag #pdv-dati, solo per i negozi che l'utente può vedere.
(function(){
"use strict";
const dataEl=document.getElementById('pdv-dati');
if(!dataEl) return;
const D=JSON.parse(dataEl.textContent);
const M = D.mesi, N = M.length;
const MN = ['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'];
const MS = ['Gen','Feb','Mar','Apr','Mag','Giu','Lug','Ago','Set','Ott','Nov','Dic'];
const lab = m => MS[+m.slice(5)-1]+' '+m.slice(2,4);
const labL = m => MN[+m.slice(5)-1]+' '+m.slice(0,4);
const cap = s => s.charAt(0).toUpperCase()+s.slice(1);
const fmtN = v => Math.round(v).toLocaleString('it-IT');
const eur = (v,dec) => '€ '+(dec? v.toLocaleString('it-IT',{minimumFractionDigits:2,maximumFractionDigits:2}) : Math.round(v).toLocaleString('it-IT'));
const LINES = [{k:'S',n:'SIM mobile',u:'SIM'},{k:'L',n:'Luce',u:'contratti'},{k:'G',n:'Gas',u:'contratti'},{k:'A',n:'Fibra / ADSL',u:'contratti'}];
const ALL = '__all__';
const LI = D.lastInv, SRC = D.src;
const isRep = i => SRC[i]==='rep';
const sumC = (a,f,t) => {let s=0;for(let i=f;i<=Math.min(t,LI);i++)s+=a[i]||0;return s};
const fmtD = d => d? d.slice(8,10)+'/'+d.slice(5,7)+'/'+d.slice(0,4) : '';
const firstRep = SRC.indexOf('rep');
const PART = D.partial||{}, COMP = D.computed||[];
const labX = m => lab(m)+(PART[m]?'*':'');
const store = (()=>{try{return window.localStorage}catch(e){return null}})();
const sget = k => {try{return store?store.getItem(k):null}catch(e){return null}};
const sset = (k,v) => {try{store&&store.setItem(k,v)}catch(e){}};

// stato
const S = {excl:new Set(), agent:'Tutti', shop: sget('pv_shop') || null, reg:'Tutte', q:'', preset:'all', from:0, to:N-1, cmp:'prev', cf:0, ct:0, line:'S', locked:!!D.owner, pin:null, unlocking:false, lockErr:''};
const W_EN=5, W_FI=3, W_SIM=1;
const byName = Object.fromEntries(D.shops.map(s=>[s.n,s]));
if(!byName[S.shop]) S.shop = D.shops[0].n;

const agentOf = s => (s.ag||'').trim();
const inBase = s => (S.reg==='Tutte'||s.r===S.reg) && (S.agent==='Tutti' || (S.agent==='__none__' ? !agentOf(s) : agentOf(s)===S.agent));
const inPool = s => inBase(s) && !S.excl.has(s.n);
const scopeTxt = () => [S.reg!=='Tutte'?S.reg:'', S.agent==='Tutti'?'':(S.agent==='__none__'?'senza agente':'agente '+S.agent)].filter(Boolean).join(' · ');
function series(shop){
  if(shop!==ALL) return byName[shop];
  const z = ()=>Array(N).fill(0);
  const o = {n:'Tutti i negozi',c:z().map((v,i)=>i>LI?null:0),S:z(),L:z(),G:z(),A:z()};
  D.shops.forEach(s=>{ if(!inPool(s)) return; for(let i=0;i<N;i++){if(i<=LI)o.c[i]+=s.c[i]||0;o.S[i]+=s.S[i];o.L[i]+=s.L[i];o.G[i]+=s.G[i];o.A[i]+=s.A[i];}});
  return o;
}

// periodi
const YEARS = [...new Set(M.map(m=>m.slice(0,4)))].slice(-3);
const PRESETS = [
  ['all','Tutto'],...YEARS.map(y=>['y'+y,y]),['l3','Ultimi 3 mesi'],['l6','Ultimi 6 mesi'],['l12','Ultimi 12 mesi'],['cus','Scegli mesi']
];
function applyPreset(p){
  S.preset=p;
  if(p==='all'){S.from=0;S.to=N-1}
  if(p[0]==='y'){const ix=M.map((m,i)=>m.startsWith(p.slice(1))?i:-1).filter(i=>i>=0);S.from=ix[0];S.to=ix[ix.length-1]}
  if(p==='l3'){S.from=Math.max(0,N-3);S.to=N-1}
  if(p==='l6'){S.from=Math.max(0,N-6);S.to=N-1}
  if(p==='l12'){S.from=Math.max(0,N-12);S.to=N-1}
}
const CMPS = [['prev','Periodo precedente'],['yoy','Stesso periodo anno prima'],['cus','Scegli periodo'],['none','Nessun confronto']];
function cmpRange(){
  const len = S.to-S.from+1;
  if(S.cmp==='cus') return [S.cf,S.ct];
  if(S.cmp==='prev'){const t=S.from-1, f=t-len+1; return f>=0?[f,t]:null}
  if(S.cmp==='yoy'){const f=S.from-12, t=S.to-12; return f>=0?[f,t]:null}
  return null;
}
const sum = (a,f,t) => {let s=0;for(let i=f;i<=t;i++)s+=a[i];return s};
const rangeTxt = (f,t) => f===t? labL(M[f]) : (M[f].slice(0,4)===M[t].slice(0,4) ? MN[+M[f].slice(5)-1]+' – '+labL(M[t]) : labL(M[f])+' – '+labL(M[t]));
function deltaHtml(a,b,txt){
  if(b==null) return `<span class="d">${txt||'&nbsp;'}</span>`;
  if(b<=0) return `<span class="d">${a>0?'nessun compenso nel periodo di confronto':'&nbsp;'}</span>`;
  const p=(a-b)/b*100, c=p>=0?'up':'down';
  return `<span class="d"><span class="${c}">${p>=0?'+':'−'}${Math.abs(p).toFixed(0)}%</span> ${txt}</span>`;
}

// ---------- render filtri
const $ = id => document.getElementById(id);
function renderFilters(){
  // regione
  const regs = ['Tutte',...[...new Set(D.shops.map(s=>s.r))].sort()];
  $('areas').innerHTML = regs.map(r=>`<button class="chip" type="button" data-a="${esc(r)}" aria-pressed="${r===S.reg}">${r==='Tutte'?'Tutte le aree':esc(r)}</button>`).join('');
  const agents=[...new Set(D.shops.map(agentOf).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'it'));
  if(S.agent!=='Tutti'&&S.agent!=='__none__'&&!agents.includes(S.agent)) S.agent='Tutti';
  $('agent').innerHTML = `<option value="Tutti">Tutti gli agenti</option>`+agents.map(a=>`<option ${a===S.agent?'selected':''}>${esc(a)}</option>`).join('')+`<option value="__none__" ${S.agent==='__none__'?'selected':''}>Senza agente</option>`+(agents.length?'':`<option disabled>Nessun agente assegnato</option>`);
  // negozi
  const q=S.q.trim().toLowerCase();
  const list = D.shops.filter(s=>inPool(s) && (!q || (s.n+' '+(s.com||'')).toLowerCase().includes(q)));
  const opts = [`<option value="${ALL}" ${S.shop===ALL?'selected':''}>Tutti i negozi${scopeTxt()?' · '+scopeTxt():''} (somma)</option>`]
    .concat(list.map(s=>`<option value="${esc(s.n)}" ${s.n===S.shop?'selected':''}>${esc(nice(s.n))}${s.com?' · '+esc(s.com):''}</option>`));
  if(S.shop!==ALL && !list.some(s=>s.n===S.shop)) opts.splice(1,0,`<option value="${esc(S.shop)}" selected>${esc(nice(S.shop))}</option>`);
  $('shop').innerHTML = opts.join('');
  $('pres').innerHTML = PRESETS.map(([k,l])=>`<button class="chip" type="button" data-p="${k}" aria-pressed="${S.preset===k}">${l}</button>`).join('');
  $('cmp').innerHTML = CMPS.map(([k,l])=>`<button class="chip" type="button" data-c="${k}" aria-pressed="${S.cmp===k}">${l}</button>`).join('');
  $('from').innerHTML = M.map((m,i)=>`<option value="${i}" ${i===S.from?'selected':''}>${cap(labL(m))}</option>`).join('');
  $('to').innerHTML = M.map((m,i)=>`<option value="${i}" ${i===S.to?'selected':''}>${cap(labL(m))}</option>`).join('');
  $('cfrom').innerHTML = M.map((m,i)=>`<option value="${i}" ${i===S.cf?'selected':''}>${cap(labL(m))}</option>`).join('');
  $('cto').innerHTML = M.map((m,i)=>`<option value="${i}" ${i===S.ct?'selected':''}>${cap(labL(m))}</option>`).join('');
  $('ccustom').hidden = S.cmp!=='cus';
  $('custom').hidden = S.preset!=='cus';
  $('simRow').hidden = S.locked || !S.excl.size;
  if(S.excl.size){ $('simTxt').textContent = `${S.excl.size} negoz${S.excl.size===1?'io tolto':'i tolti'} dal portafoglio: tutti i numeri sono ricalcolati senza.`; $('simList').innerHTML=[...S.excl].map(n=>`<button class="simchip" type="button" data-rin="${esc(n)}" title="Rimetti">${esc(nice(n))} ×</button>`).join(''); }
  $('shopRow').hidden = S.locked; $('scopeRow').hidden = S.locked;
}
const esc = s => String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const nice = s => s===s.toUpperCase()? s.toLowerCase().replace(/(^|[\s.&'(-])([a-zà-ù])/g,(m,a,b)=>a+b.toUpperCase()).replace(/\b(Srls|Srl|Snc|Sas|Spa)\b/g,x=>x) : s;

// ---------- blocco negozio
function renderLock(){
  const a=$('lockArea');
  if(D.owner){ a.innerHTML=''; return; } // il dealer vede sempre e solo il suo negozio
  if(!S.locked && !S.unlocking && S.pin===null && S._setting){
    a.innerHTML = `<form class="pinbox" id="setPin"><span>Codice per sbloccare</span><input id="pin1" type="password" inputmode="numeric" autocomplete="off" placeholder="es. 1234" aria-label="Codice per sbloccare"><button class="btn pri" type="submit">Blocca su questo negozio</button><button class="btn" type="button" id="cancelPin">Annulla</button>${S.lockErr?`<span class="err">${S.lockErr}</span>`:''}</form>`;
    $('pin1').focus();
    return;
  }
  if(S.locked && S.unlocking){
    a.innerHTML = `<form class="pinbox" id="unPin"><input id="pin2" type="password" inputmode="numeric" autocomplete="off" placeholder="Codice" aria-label="Codice di sblocco"><button class="btn pri" type="submit">Sblocca</button><button class="btn" type="button" id="cancelUn">Annulla</button>${S.lockErr?`<span class="err">${S.lockErr}</span>`:''}</form>`;
    $('pin2').focus();
    return;
  }
  if(S.locked){
    a.innerHTML = `<span class="locked-note">Vista bloccata su questo negozio</span><button class="btn" type="button" id="unlock">Sblocca</button>`;
  } else {
    a.innerHTML = S.shop===ALL ? `<span class="foot">Scegli un negozio per bloccare la vista</span>` : `<button class="btn lock" type="button" id="lock">Mostra al titolare</button>`;
  }
}
document.addEventListener('click',e=>{
  const t=e.target.closest('.pv button'); if(!t) return;
  if(t.dataset.p){applyPreset(t.dataset.p); render();}
  else if(t.dataset.c){
    if(t.dataset.c==='cus' && S.cmp!=='cus'){ const r=cmpRange()||(()=>{const len=S.to-S.from+1;return [Math.max(0,S.from-len),Math.max(0,S.from-1)]})(); S.cf=r[0]; S.ct=r[1]; }
    S.cmp=t.dataset.c; render();}
  else if(t.dataset.pm){S.pm=t.dataset.pm; render();}
  else if(t.dataset.cps){ const v=t.dataset.cps; if(!S.cpOff) S.cpOff=new Set(); S.cpOff.has(v)?S.cpOff.delete(v):S.cpOff.add(v); render(); }
  else if(t.dataset.cpm){ S.cpm=t.dataset.cpm; render(); }
  else if(t.dataset.a){S.reg=t.dataset.a; if(S.shop!==ALL && byName[S.shop] && !inPool(byName[S.shop])) S.shop=ALL; render();}
  else if(t.dataset.l){S.line=t.dataset.l; render();}
  else if(t.id==='lock'){S._setting=true;S.lockErr='';renderLock();}
  else if(t.id==='cancelPin'){S._setting=false;S.lockErr='';renderLock();}
  else if(t.id==='unlock'){S.unlocking=true;S.lockErr='';renderLock();}
  else if(t.id==='cancelUn'){S.unlocking=false;S.lockErr='';renderLock();}
});
document.addEventListener('submit',e=>{
  if(!['setPin','unPin'].includes(e.target.id)) return;
  e.preventDefault();
  if(e.target.id==='setPin'){
    const v=$('pin1').value.trim();
    if(v.length<4){S.lockErr='Usa almeno 4 cifre o lettere';renderLock();return}
    S.pin=v;S.locked=true;S._setting=false;S.lockErr='';render();
  }
  if(e.target.id==='unPin'){
    if($('pin2').value.trim()===S.pin){S.locked=false;S.unlocking=false;S.pin=null;S.lockErr='';render();}
    else{S.lockErr='Codice errato';renderLock();}
  }
});
$('agent').addEventListener('change',e=>{S.agent=e.target.value; if(S.shop!==ALL && byName[S.shop] && !inPool(byName[S.shop])) S.shop=ALL; render();});
$('q').addEventListener('input',e=>{S.q=e.target.value;renderFilters();});
$('shop').addEventListener('change',e=>{S.shop=e.target.value; if(S.shop!==ALL) sset('pv_shop',S.shop); render();});
$('from').addEventListener('change',e=>{S.from=+e.target.value; if(S.from>S.to)S.to=S.from; render();});
$('to').addEventListener('change',e=>{S.to=+e.target.value; if(S.to<S.from)S.from=S.to; render();});
$('cfrom').addEventListener('change',e=>{S.cf=+e.target.value; if(S.cf>S.ct)S.ct=S.cf; render();});
$('cto').addEventListener('change',e=>{S.ct=+e.target.value; if(S.ct<S.cf)S.cf=S.ct; render();});
$('pesoTab').addEventListener('change',e=>{
  const c=e.target.closest('input[data-ex]'); if(!c) return;
  if(c.checked) S.excl.delete(c.dataset.ex); else { S.excl.add(c.dataset.ex); if(S.shop===c.dataset.ex) S.shop=ALL; }
  render();
});
$('simReset').addEventListener('click',()=>{S.excl.clear(); render();});
$('simList').addEventListener('click',e=>{const b=e.target.closest('[data-rin]'); if(!b) return; S.excl.delete(b.dataset.rin); render();});
$('pesoTab').addEventListener('click',e=>{
  if(e.target.closest('input')) return;
  const tr=e.target.closest('tr[data-n]'); if(!tr||S.locked||tr.classList.contains('off')) return;
  S.shop=tr.dataset.n; sset('pv_shop',S.shop); render(); window.scrollTo({top:0,behavior:'smooth'});
});
// ---------- classifica a punti
const pts = (s,f,t) => {const en=sum(s.L,f,t)+sum(s.G,f,t), fi=sum(s.A,f,t), sim=sum(s.S,f,t); return {en,fi,sim,p:en*W_EN+fi*W_FI+sim*W_SIM}};
function ranking(f,t){
  const pool = D.shops.filter(inPool);
  const rows = pool.map(s=>({s,...pts(s,f,t)})).filter(r=>r.p>0).sort((a,b)=>b.p-a.p);
  rows.forEach((r,i)=>r.pos=(i>0&&rows[i-1].p===r.p)?rows[i-1].pos:i+1);
  return rows;
}
// ---------- grafici
function niceStep(range){
  if(range<=0) return 1;
  const raw=range/4, p=Math.pow(10,Math.floor(Math.log10(raw)));
  for(const m of [1,2,2.5,5,10]) if(raw<=m*p) return m*p;
  return 10*p;
}
function barChart(el, cur, prev, labels, opt){
  // cur: valori (null = dato non ancora disponibile); prev: confronto (stessa lunghezza) o null
  const W=el.clientWidth||900, H=opt.h||240, pl=opt.pl||46, pr=8, pt=22, pb=28;
  const iw=W-pl-pr, ih=H-pt-pb, n=cur.length;
  const vals=cur.filter(v=>v!=null).concat(prev?prev.filter(v=>v!=null):[]);
  let mx=Math.max(0,...vals), mn=Math.min(0,...vals); if(mx===mn) mx=mn+1;
  const st=niceStep(mx-mn), top=Math.ceil(mx/st)*st, bot=Math.floor(mn/st)*st;
  const y=v=>pt+ih*(top-v)/(top-bot);
  const bw=iw/n, every=Math.ceil(n/(W<520?6:12)), rot=(prev? bw*.4 : bw*.62)<26;
  let s=`<svg viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" role="img" aria-label="${esc(opt.aria)}">`;
  for(let t=bot;t<=top+1e-9;t+=st){s+=`<line class="gl" x1="${pl}" x2="${W-pr}" y1="${y(t)}" y2="${y(t)}"/><text class="ax" x="${pl-6}" y="${y(t)+4}" text-anchor="end">${opt.fmt(t)}</text>`}
  const two = !!prev;
  for(let i=0;i<n;i++){
    const x0=pl+i*bw;
    if(prev && prev[i]!=null && prev[i]!==0){
      const v=prev[i], w=bw*(two?.4:.66), xx=two? x0+bw/2-w-1 : x0+(bw-w)/2;
      s+=`<rect x="${xx}" y="${y(Math.max(v,0))}" width="${w}" height="${Math.max(Math.abs(y(v)-y(0)),1)}" rx="2" fill="var(--ghost)"/>`;
      const gx=xx+w/2, gl=opt.vfmt(v);
      s+= rot? `<text class="vl vlc" transform="translate(${gx+3.5},${v<0?y(v)+4:y(v)-4}) rotate(-90)" text-anchor="${v<0?'end':'start'}">${gl}</text>` : `<text class="vl vlc" x="${gx}" y="${v<0?y(v)+12:y(v)-4}" text-anchor="middle">${gl}</text>`;
    }
    const v=cur[i];
    const w=bw*(two?.4:.62), xx=two? x0+bw/2+1 : x0+(bw-w)/2, cx=xx+w/2;
    if(v==null){
      s+= rot? `<text class="pend" transform="translate(${cx+3},${y(0)-6}) rotate(-90)">in attesa</text>` : `<text class="pend" x="${cx}" y="${y(0)-6}" text-anchor="middle">in attesa</text>`;
    } else if(v){
      const rep = opt.rep && opt.rep(i);
      s+=`<rect x="${xx}" y="${y(Math.max(v,0))}" width="${w}" height="${Math.max(Math.abs(y(v)-y(0)),1)}" rx="2" fill="${v<0?'var(--bad)':opt.color}" ${rep?'fill-opacity=".55" stroke="'+opt.color+'" stroke-width="1.2" stroke-dasharray="3 2"':''}/>`;
      const lbl=opt.vfmt(v), ty = v<0? y(v)+12 : y(v)-4;
      s+= rot? `<text class="vl" transform="translate(${cx+3.5},${v<0?y(v)+4:y(v)-4}) rotate(-90)" text-anchor="${v<0?'end':'start'}">${lbl}</text>` : `<text class="vl" x="${cx}" y="${ty}" text-anchor="middle">${lbl}</text>`;
    }
    if(i%every===0) s+=`<text class="ax" x="${x0+bw/2}" y="${H-8}" text-anchor="middle">${labels[i]}</text>`;
    s+=`<rect class="hit" data-i="${i}" x="${x0}" y="${pt}" width="${bw}" height="${ih}" fill="transparent"/>`;
  }
  s+=`<line class="base" x1="${pl}" x2="${W-pr}" y1="${y(0)}" y2="${y(0)}"/>`;
  if(opt.avg!=null && opt.avg>0){
    const ya=y(opt.avg), t=`media ${opt.afmt(opt.avg)}`, tw=t.length*5.9+10;
    s+=`<line class="avg" x1="${pl}" x2="${W-pr}" y1="${ya}" y2="${ya}"/><rect class="avgbg" x="${W-pr-tw}" y="${ya-15}" width="${tw}" height="13" rx="3"/><text class="avgl" x="${W-pr-5}" y="${ya-5}" text-anchor="end">${t}</text>`;
  }
  s+='</svg>';
  el.innerHTML=s+'<div class="tip" hidden></div>';
  const tip=el.querySelector('.tip');
  el.querySelectorAll('.hit').forEach(r=>{
    const show=ev=>{const i=+r.dataset.i; tip.innerHTML=opt.tip(i); tip.hidden=false;
      const bb=el.getBoundingClientRect(), x=(ev.clientX||bb.left+bb.width/2)-bb.left;
      tip.style.left=Math.min(Math.max(x-80,0),Math.max(bb.width-190,0))+'px'; tip.style.top='4px';};
    r.addEventListener('mousemove',show); r.addEventListener('click',show);
    r.addEventListener('mouseleave',()=>tip.hidden=true);
  });
}

// ---------- render principale
function render(){
  renderFilters(); renderLock();
  const sh=series(S.shop);
  const f=S.from, t=S.to, len=t-f+1, cr=cmpRange();
  const isAll=S.shop===ALL, meta=isAll?null:byName[S.shop];
  $('title').textContent = isAll ? (!scopeTxt()?'Tutti i negozi':'Tutti i negozi · '+scopeTxt()) : nice(sh.n);
  $('subtitle').textContent = (meta&&meta.com? meta.com+(meta.p?' ('+meta.p+')':'')+' · ':'') + cap(rangeTxt(f,t)) + ` · ${len} mes${len===1?'e':'i'}`;
  document.title = (isAll ? 'Analisi punto vendita' : nice(sh.n)+' · Analisi')+' · Effepi Telefonia';
  const sameLen = cr && (cr[1]-cr[0])===(t-f);
  $('cmpTxt').textContent = S.cmp==='none' ? '' : (cr? (S.cmp==='cus'?'':'Confronto: '+rangeTxt(cr[0],cr[1])) + (sameLen?'':(S.cmp==='cus'?'':' · ')+`Periodi di durata diversa (${t-f+1} e ${cr[1]-cr[0]+1} mesi): le variazioni % sono calcolate sulla media mensile e i grafici mostrano solo il periodo scelto`) : 'Nessun dato disponibile per il periodo di confronto');
  const rk = S.locked ? [] : ranking(f,t);
  let badge='';
  if(!isAll){ const me=rk.find(r=>r.s.n===S.shop); badge = me&&rk.length>1? `<span class="rankbadge">${me.pos}° su ${rk.length} negozi${scopeTxt()?' ('+scopeTxt()+')':''}<span style="font-weight:500">· ${fmtN(me.p)} punti</span></span>` : ''; }
  $('rankBadge').innerHTML = badge; $('rankBadge').hidden = !badge;

  // codice dealer
  if(meta){
    $('codTxt').innerHTML = meta.cod? `Codice dealer attivo dal <b>${fmtD(meta.cod)}</b>` : (meta.ex? 'Non più presente nei cruscotti: data di attivazione non disponibile' : 'Data di attivazione del codice non disponibile');
  } else $('codTxt').innerHTML='';
  $('codTxt').hidden = !meta;

  // compensi: solo fino all'ultimo invito a fatturare
  const c=sh.c, cf=f, ct=Math.min(t,LI), cmonths=Math.max(ct-cf+1,0);
  const tot=cmonths?sumC(c,cf,ct):0;
  let ccr=null;
  if(cr && cmonths){ const e = sameLen? Math.min(cr[0]+(ct-cf), LI) : Math.min(cr[1],LI); if(e>=cr[0]) ccr=[cr[0],e]; }
  const cmonthsC = ccr? ccr[1]-ccr[0]+1 : 0;
  const ctot = ccr? sumC(c,ccr[0],ccr[1]) : null;
  const avg = cmonths? tot/cmonths : 0, cavg = ccr? ctot/cmonthsC : null;
  const csame = ccr && cmonthsC===cmonths;
  const pm = t-f+1, pmC = cr? cr[1]-cr[0]+1 : 0;
  const avgOf = (k,a,b) => sum(sh[k],a,b)/(b-a+1);
  const sim=sum(sh.S,f,t), csim=cr?sum(sh.S,cr[0],cr[1]):null;
  const en=sum(sh.L,f,t)+sum(sh.G,f,t)+sum(sh.A,f,t), cen=cr?sum(sh.L,cr[0],cr[1])+sum(sh.G,cr[0],cr[1])+sum(sh.A,cr[0],cr[1]):null;
  const dh=(a,b,txt,same)=> (b!=null && !same)? `<span class="d">${txt.replace('sul confronto','confronto')}</span>` : deltaHtml(a,b,txt);
  const cNote = !cmonths ? 'compensi non ancora fatturati' : (t>LI ? `fino a ${labL(M[LI])}, ultimo invito a fatturare` : '');
  $('kpis').innerHTML = [
    `<div class="kpi"><span class="eyebrow">Compensi nel periodo</span><span class="v">${cmonths?eur(tot):'—'}</span>${ccr?dh(tot,ctot,`sul confronto (${eur(ctot)})`,csame):`<span class="d">${cNote||'&nbsp;'}</span>`}${ccr&&cNote?`<span class="d">${cNote}</span>`:''}</div>`,
    `<div class="kpi"><span class="eyebrow">Media mensile compensi</span><span class="v">${cmonths?eur(avg):'—'}</span>${ccr?deltaHtml(avg,cavg,`sul confronto (${eur(cavg||0)})`):`<span class="d">su ${cmonths} mes${cmonths===1?'e':'i'} fatturati</span>`}</div>`,
    `<div class="kpi"><span class="eyebrow">SIM attivate</span><span class="v">${fmtN(sim)}</span>${dh(sim,csim,cr?`sul confronto (${fmtN(csim)})`:'',sameLen)}<span class="d">media ${(sim/pm).toLocaleString('it-IT',{maximumFractionDigits:1})} al mese</span></div>`,
    `<div class="kpi"><span class="eyebrow">Contratti luce, gas, fibra</span><span class="v">${fmtN(en)}</span>${dh(en,cen,cr?`sul confronto (${fmtN(cen)})`:'',sameLen)}<span class="d">media ${(en/pm).toLocaleString('it-IT',{maximumFractionDigits:1})} al mese</span></div>`
  ].join('');

  renderYoYTable(sh,f,t);
  renderPeso(f,t,cr);
  renderSim(f,t);
  renderCmpP(f,t,cr);

  // grafico compensi
  const labels=M.slice(f,t+1).map(labX);
  const cur=c.slice(f,t+1).map((v,i)=>f+i>LI?null:(v||0));
  const prev = cr&&sameLen? c.slice(cr[0],cr[1]+1).map((v,i)=>cr[0]+i>LI?null:(v||0)) : null;
  $('lg1').innerHTML = `<span><i class="sw" style="background:var(--accent)"></i>${cap(rangeTxt(f,t))}</span>` + (prev?`<span><i class="sw" style="background:var(--ghost)"></i>${cap(rangeTxt(cr[0],cr[1]))}</span>`:'') + `<span><svg width="22" height="8" aria-hidden="true"><line x1="0" x2="22" y1="4" y2="4" class="avg"/></svg>Media del periodo</span>`;
  const kfmt=v=>Math.abs(v)>=1000?(v/1000).toLocaleString('it-IT',{maximumFractionDigits:1})+'k':String(Math.round(v));
  barChart($('c1'),cur,prev,labels,{aria:'Compensi mensili',color:'var(--accent)',fmt:kfmt,vfmt:kfmt,avg:cmonths?avg:null,afmt:v=>eur(v),
    tip:i=>`<b>${cap(labL(M[f+i]))}</b><div class="r"><span>Compensi</span><span>${cur[i]==null?'in attesa dell’invito':eur(cur[i],true)}</span></div>`+(prev?`<div class="r"><span>${lab(M[cr[0]+i])}</span><span>${prev[i]==null?'—':eur(prev[i],true)}</span></div>`:'')});

  // servizi attivati: schede + 4 istogrammi
  const af=v=>v.toLocaleString('it-IT',{maximumFractionDigits:1});
  $('lines').innerHTML = LINES.map(L=>{
    const v=sum(sh[L.k],f,t), cv=cr?sum(sh[L.k],cr[0],cr[1]):null, a=v/pm;
    let d='&nbsp;';
    if(cr){ if(cv>0){const p=(a-(cv/pmC))/(cv/pmC)*100; d=`<span class="${p>=0?'up':'down'}">${p>=0?'+':'−'}${Math.abs(p).toFixed(0)}%</span> ${sameLen?'sul confronto':'media mensile sul confronto'} (${fmtN(cv)})`} else if(v>0) d='nessun pezzo nel confronto'; }
    return `<div class="ln"><span class="t"><i class="sw" style="background:var(--${L.k})"></i>${L.n}</span><span class="n">${fmtN(v)}</span><span class="s">${L.u} nel periodo · media <b>${af(a)}</b> al mese</span><span class="s">${d}</span></div>`;
  }).join('');
  const hasRep = SRC.slice(f,t+1).includes('rep');
  $('lg2').innerHTML = (cr&&sameLen?`<span><i class="sw" style="background:var(--ghost)"></i>Confronto</span>`:'') + `<span><svg width="22" height="8" aria-hidden="true"><line x1="0" x2="22" y1="4" y2="4" class="avg"/></svg>Media del periodo</span>` + (hasRep?`<span><i class="sw" style="background:var(--fg-3);opacity:.45;outline:1px dashed var(--fg-3)"></i>Da report dealer</span>`:'');
  LINES.forEach(L=>{
    const lc=sh[L.k].slice(f,t+1), lp=cr&&sameLen?sh[L.k].slice(cr[0],cr[1]+1):null;
    barChart($('c'+L.k),lc,lp,labels,{h:210,pl:34,aria:L.n+' al mese',color:`var(--${L.k})`,fmt:v=>String(v),vfmt:v=>fmtN(v),avg:sum(sh[L.k],f,t)/pm,afmt:af,rep:i=>isRep(f+i),
      tip:i=>`<b>${cap(labL(M[f+i]))}${PART[M[f+i]]?' (fino al '+fmtD(PART[M[f+i]])+')':''}</b><div class="r"><span>${L.n}</span><span>${fmtN(lc[i])}</span></div>`+(lp?`<div class="r"><span>${lab(M[cr[0]+i])}</span><span>${fmtN(lp[i])}</span></div>`:'')+`<div class="r"><span>Fonte</span><span>${isRep(f+i)?'report dealer':'invito a fatturare'}</span></div>`});
  });
  $('srcNote').textContent = `Pezzi ${firstRep===0?"":`da ${labL(M[0])} a ${labL(M[LI])}: `}inviti a fatturare Optima (mese di liquidazione, disdette in negativo). `+(firstRep>=0?`Da ${labL(M[firstRep])} a ${labL(M[N-1])}: ReportDealer, contratti attivi (mese di stipula). `:'')+`${Object.keys(PART).filter(m=>M.indexOf(m)>=f&&M.indexOf(m)<=t).map(m=>`* ${cap(labL(m))} è il mese in corso: dati fino al ${fmtD(PART[m])}. `).join('')}La media è calcolata su tutti i ${pm} mesi del periodo scelto.`;

  // tabella
  let rows='';
  const cc=(i)=> i>LI? `<td class="z">in attesa</td>` : (c[i]? `<td>${eur(c[i],true)}</td>` : `<td class="z">—</td>`);
  const flush=(yr,a,b)=>`<tr class="tot"><td>Totale ${yr} nel periodo</td><td>${a<=LI?eur(sumC(c,a,b),true):'—'}</td>${LINES.map(l=>`<td>${fmtN(sum(sh[l.k],a,b))}</td>`).join('')}</tr>`;
  let ys=f;
  for(let i=f;i<=t;i++){
    const cell=(v)=> v? `<td>${fmtN(v)}</td>` : `<td class="z">—</td>`;
    rows+=`<tr><td>${cap(labL(M[i]))}${isRep(i)?'<span class="src">'+(PART[M[i]]?'report, fino al '+fmtD(PART[M[i]]):'report')+'</span>':''}</td>${cc(i)}${LINES.map(l=>cell(sh[l.k][i])).join('')}</tr>`;
    const endYr = i===t || M[i+1].slice(0,4)!==M[i].slice(0,4);
    if(endYr && M[f].slice(0,4)!==M[t].slice(0,4)){ rows+=flush(M[i].slice(0,4),ys,i); ys=i+1; }
  }
  rows+=`<tr class="tot"><td>Totale periodo</td><td>${cmonths?eur(tot,true):'—'}</td>${LINES.map(l=>`<td>${fmtN(sum(sh[l.k],f,t))}</td>`).join('')}</tr>`;
  rows+=`<tr class="avgrow"><td>Media mensile</td><td>${cmonths?eur(avg,true):'—'}</td>${LINES.map(l=>`<td>${af(sum(sh[l.k],f,t)/pm)}</td>`).join('')}</tr>`;
  $('tab').innerHTML=`<thead><tr><th>Mese</th><th>Compensi</th><th>SIM</th><th>Luce</th><th>Gas</th><th>Fibra</th></tr></thead><tbody>${rows}</tbody>`;
  $('note').textContent = `Compensi: imponibile degli inviti a fatturare emessi da Optima al punto vendita, disponibili fino a ${labL(M[LI])} (gli inviti arrivano con circa due mesi di ritardo); un mese senza invito vale zero. Media compensi sui mesi fatturati del periodo; media pezzi su tutti i mesi del periodo. Mesi segnati "report": contratti attivi del ReportDealer.`+(COMP.length?` Calcolati dal portale dove manca l’invito di Optima: ${COMP.map(labL).join(', ')}.`:'');
}
function renderYoYTable(sh,f,t){
  const af1=v=>v.toLocaleString('it-IT',{maximumFractionDigits:1});
  const ME=[{k:'c',n:'Compensi',fm:v=>eur(v)},{k:'S',n:'SIM'},{k:'L',n:'Luce'},{k:'G',n:'Gas'},{k:'A',n:'Fibra'}];
  const val=(k,i)=> i<0? null : (k==='c'? (i>LI?null:(sh.c[i]||0)) : (sh[k][i]||0));
  const var_=(a,b)=> (a==null||b==null)? '<td class="v z">—</td>' : (b>0? `<td class="v ${a>=b?'up':'down'}">${a>=b?'+':'−'}${Math.abs((a-b)/b*100).toFixed(0)}%</td>` : (a>0?'<td class="v up">nuovo</td>':'<td class="v z">—</td>'));
  const cell=(v,fm)=> v==null? '<td class="z">—</td>' : `<td>${fm?fm(v):fmtN(v)}</td>`;
  let head1='<tr><th></th>'+ME.map(m=>`<th class="g" colspan="3">${m.n}</th>`).join('')+'</tr>';
  let head2='<tr><th>Mese</th>'+ME.map(()=>'<th class="g">Periodo</th><th>Anno prima</th><th>Var.</th>').join('')+'</tr>';
  let rows='';
  const tot={}; ME.forEach(m=>tot[m.k]={a:0,b:0,n:0});
  for(let i=f;i<=t;i++){
    rows+=`<tr><td>${cap(labL(M[i]))}${PART[M[i]]?' *':''}</td>`;
    ME.forEach(m=>{
      const a=val(m.k,i), b=val(m.k,i-12);
      rows+= (m.k==='c'&&i>LI)? `<td class="g z">in attesa</td>${cell(b,m.fm)}<td class="v z">—</td>` : `${cell(a,m.fm).replace('<td','<td class="g"')}${cell(b,m.fm)}${var_(a,b)}`;
      if(a!=null && b!=null && !PART[M[i]]){ tot[m.k].a+=a; tot[m.k].b+=b; tot[m.k].n++; }
    });
    rows+='</tr>';
  }
  const tr=(lab,fn,isAvg)=>`<tr class="tot"><td>${lab}</td>`+ME.map(m=>{const q=tot[m.k]; if(!q.n) return '<td class="g z">—</td><td class="z">—</td><td class="v z">—</td>'; const a=fn(q.a,q.n), b=fn(q.b,q.n), fm=m.fm||(isAvg?af1:null); return `${cell(a,fm).replace('<td','<td class="g"')}${cell(b,fm)}${var_(a,b)}`;}).join('')+'</tr>';
  rows+=tr('Totale mesi confrontabili',(x)=>x);
  rows+=tr('Media mensile',(x,n)=>x/n,true);
  $('yoyTab').innerHTML=`<thead>${head1}${head2}</thead><tbody>${rows}</tbody>`;
  $('yoyTxt').textContent = cap(rangeTxt(f,t))+' contro gli stessi mesi dell’anno prima';
  const hasPart = Object.keys(PART).some(m=>{const k=M.indexOf(m);return k>=f&&k<=t});
  $('yoyNote').textContent = 'Ogni mese è confrontato con lo stesso mese dell’anno prima. Totale e media usano solo i mesi presenti in entrambi gli anni'+(hasPart?'; il mese in corso (*) è escluso perché i dati sono parziali':'')+`. Compensi disponibili fino a ${labL(M[LI])}.`;
}
const PM=[['pts','Punti (5·3·1)'],['c','Compensi'],['EN','Energy'],['A','Fibra'],['S','SIM']];
function pv(s,k,i){ if(k==='pts') return ((s.L[i]||0)+(s.G[i]||0))*5+(s.A[i]||0)*3+(s.S[i]||0); if(k==='c') return i>LI?0:(s.c[i]||0); if(k==='EN') return (s.L[i]||0)+(s.G[i]||0); return s[k][i]||0; }
function renderPeso(f,t,cr){
  const sec=$('pesoSec');
  const show = S.agent!=='Tutti' && !S.locked;
  sec.hidden=!show; if(!show) return;
  if(!S.pm) S.pm='pts';
  const k=S.pm;
  $('pesoMis').innerHTML=PM.map(([v,l])=>`<button class="chip" type="button" data-pm="${v}" aria-pressed="${k===v}">${l}</button>`).join('');
  const tt = k==='c'? Math.min(t,LI) : t;
  const pool=D.shops.filter(inBase);
  const ag = S.agent==='__none__'?'negozi senza agente':'agente '+S.agent;
  $('pesoTitle').textContent = 'Peso dei negozi nel portafoglio · '+(S.agent==='__none__'?'senza agente':S.agent);
  if(tt<f){ $('pesoTxt').textContent='Compensi non ancora disponibili per il periodo scelto.'; $('pesoChart').innerHTML=''; $('pesoTab').innerHTML=''; $('pesoLg').innerHTML=''; $('pesoNote').textContent=''; return; }
  const ms=[]; for(let i=f;i<=tt;i++) ms.push(i);
  const pos=v=>Math.max(v,0);
  const rowsAll=pool.map(s=>{const m=ms.map(i=>pos(pv(s,k,i))); return {s,m,tot:m.reduce((a,b)=>a+b,0),off:S.excl.has(s.n)}});
  const rows=rowsAll.filter(r=>!r.off).sort((a,b)=>b.tot-a.tot), offRows=rowsAll.filter(r=>r.off).sort((a,b)=>b.tot-a.tot);
  const T=ms.map((_,j)=>rows.reduce((a,r)=>a+r.m[j],0)), TT=T.reduce((a,b)=>a+b,0);
  // confronto
  let cms=null, cT=0, cBy={};
  if(cr){ const ce = k==='c'? Math.min(cr[1],LI):cr[1]; if(ce>=cr[0]){ cms=[]; for(let i=cr[0];i<=ce;i++) cms.push(i); pool.forEach(s=>{const v=cms.reduce((a,i)=>a+pos(pv(s,k,i)),0); cBy[s.n]=v; if(!S.excl.has(s.n)) cT+=v;}); } }
  const fmtV = k==='c'? (v=>eur(v)) : (v=>fmtN(v));
  const pct=(a,b)=> b>0? a/b*100 : 0;
  const pf=v=>v.toLocaleString('it-IT',{minimumFractionDigits:1,maximumFractionDigits:1})+'%';
  const active=rows.filter(r=>r.tot>0);
  // primi 6 + altri per il grafico
  const top=active.slice(0,6), rest=active.slice(6);
  const series=top.map((r,j)=>({n:nice(r.s.n),col:`var(--k${j+1})`,m:r.m}));
  if(rest.length) series.push({n:`Altri ${rest.length} negozi`,col:'var(--k7)',m:ms.map((_,j)=>rest.reduce((a,r)=>a+r.m[j],0))});
  $('pesoLg').innerHTML=series.map(x=>`<span><i class="sw" style="background:${x.col}"></i>${esc(x.n)}</span>`).join('');
  stack100($('pesoChart'),series,ms.map(i=>labX(M[i])),T,ms,fmtV);
  // tabella
  let cum=0;
  const maxP = active.length? pct(active[0].tot,TT):1;
  const body=rows.map((r,idx)=>{
    const p=pct(r.tot,TT); cum+=p;
    const share=r.m.map((v,j)=>T[j]>0? v/T[j]*100 : null);
    const cp = cms? pct(cBy[r.s.n]||0,cT) : null;
    const dp = cp==null? '' : (r.tot===0 && !cBy[r.s.n] ? '<td class="z">—</td>' : `<td class="${p-cp>=0?'up':'down'}">${p-cp>=0?'+':'−'}${Math.abs(p-cp).toLocaleString('it-IT',{maximumFractionDigits:1})} pt</td>`);
    const ci = idx<6 && r.tot>0 ? `<i class="dot" style="background:var(--k${idx+1})"></i>` : '';
    return `<tr data-n="${esc(r.s.n)}"><td><input type="checkbox" data-ex="${esc(r.s.n)}" checked aria-label="Togli ${esc(nice(r.s.n))} dalla simulazione"></td><td class="pos">${r.tot>0?idx+1+'°':'—'}</td><td>${ci}${esc(nice(r.s.n))}<div class="loc">${esc(r.s.com||r.s.r)}</div></td><td>${fmtV(r.tot)}</td><td><b>${pf(p)}</b></td><td class="pb"><span style="width:${maxP?p/maxP*100:0}%"></span></td><td>${r.tot>0?pf(cum):'—'}</td>${cms?`<td>${pf(cp)}</td>${dp}`:''}<td class="sp">${spark(share)}</td></tr>`;
  }).join('');
  const offBody=offRows.map(r=>`<tr class="off" data-n="${esc(r.s.n)}"><td><input type="checkbox" data-ex="${esc(r.s.n)}" aria-label="Rimetti ${esc(nice(r.s.n))}"></td><td class="pos">—</td><td>${esc(nice(r.s.n))}<div class="loc">tolto dalla simulazione</div></td><td>${fmtV(r.tot)}</td><td>—</td><td></td><td>—</td>${cms?'<td>—</td><td>—</td>':''}<td></td></tr>`).join('');
  $('pesoTab').innerHTML=`<thead><tr><th title="Togli la spunta per escludere il negozio">Incluso</th><th>Pos.</th><th>Negozio</th><th>${PM.find(x=>x[0]===k)[1]}</th><th>Peso</th><th></th><th>Cumulato</th>${cms?'<th>Peso confronto</th><th>Var.</th>':''}<th>Peso mese per mese</th></tr></thead><tbody>${body}${offBody}</tbody>`;
  const n80 = (()=>{let c=0,n=0;for(const r of active){c+=pct(r.tot,TT);n++;if(c>=80)break}return n})();
  $('pesoTxt').textContent = `${cap(rangeTxt(f,tt))} · ${ag}: ${fmtV(TT)} in totale da ${active.length} negozi attivi su ${rows.length}${offRows.length?` (${offRows.length} tolti dalla simulazione)`:''}. `+(active.length? `Il primo negozio pesa il ${pf(pct(active[0].tot,TT))}; ${n80} negoz${n80===1?'io fanno':'i fanno'} l’80% del portafoglio.`:'');
  $('pesoNote').textContent = 'Peso = valore del negozio diviso il totale dei negozi dell’agente nello stesso periodo. Punti: energy (luce + gas) 5, fibra 3, SIM 1. Le disdette non riducono il peso sotto zero. '+(k==='c'?`Compensi fino a ${labL(M[LI])}. `:'')+(cms?`Var. in punti percentuali rispetto a ${rangeTxt(cms[0],cms[cms.length-1])}. `:'')+'Togli la spunta “Incluso” per simulare il portafoglio senza quel negozio: tutta la pagina si ricalcola. Tocca un negozio per aprirne l’analisi.';
}
function spark(v){
  const W=120,H=26,n=v.length; const vals=v.filter(x=>x!=null); if(!vals.length) return '';
  const mx=Math.max(...vals,1e-9); const x=i=>n===1?W/2:2+i*(W-4)/(n-1), y=q=>H-3-(q/mx)*(H-6);
  let d='',a='',first=null,last=null;
  v.forEach((q,i)=>{ if(q==null) return; const X=x(i),Y=y(q); d+=(d?'L':'M')+X.toFixed(1)+' '+Y.toFixed(1); if(first==null)first=X; last=[X,Y]; });
  a=d+`L${last[0].toFixed(1)} ${H-3}L${first.toFixed(1)} ${H-3}Z`;
  return `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" aria-hidden="true"><path class="spka" d="${a}"/><path class="spk" d="${d}"/><circle cx="${last[0]}" cy="${last[1]}" r="2.3" fill="var(--accent)"/></svg>`;
}
function stack100(el,series,labels,T,ms,fmtV){
  const W=el.clientWidth||900,H=230,pl=38,pr=8,pt=8,pb=26,iw=W-pl-pr,ih=H-pt-pb,n=labels.length,bw=iw/n;
  const y=p=>pt+ih*(1-p/100), every=Math.ceil(n/(W<520?6:12));
  let s=`<svg viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" role="img" aria-label="Peso dei negozi per mese">`;
  [0,25,50,75,100].forEach(p=>{s+=`<line class="gl" x1="${pl}" x2="${W-pr}" y1="${y(p)}" y2="${y(p)}"/><text class="ax" x="${pl-6}" y="${y(p)+4}" text-anchor="end">${p}%</text>`});
  for(let j=0;j<n;j++){
    const x0=pl+j*bw+bw*.14, w=bw*.72; let acc=0;
    if(T[j]>0) series.forEach(se=>{ const p=se.m[j]/T[j]*100; if(p<=0) return; s+=`<rect x="${x0}" y="${y(acc+p)}" width="${w}" height="${Math.max(y(acc)-y(acc+p)-.6,0)}" fill="${se.col}"/>`; if(w>=26 && y(acc)-y(acc+p)>=13) s+=`<text class="vl" x="${x0+w/2}" y="${(y(acc)+y(acc+p))/2+3.5}" text-anchor="middle" fill="#fff" style="fill:#fff">${Math.round(p)}</text>`; acc+=p; });
    else s+=`<text class="pend" x="${x0+w/2}" y="${y(0)-6}" text-anchor="middle">—</text>`;
    if(j%every===0) s+=`<text class="ax" x="${pl+j*bw+bw/2}" y="${H-8}" text-anchor="middle">${labels[j]}</text>`;
    s+=`<rect class="hit" data-j="${j}" x="${pl+j*bw}" y="${pt}" width="${bw}" height="${ih}" fill="transparent"/>`;
  }
  s+='</svg>';
  el.innerHTML=s+'<div class="tip" hidden></div>';
  const tip=el.querySelector('.tip');
  el.querySelectorAll('.hit').forEach(r=>{
    const sh=ev=>{const j=+r.dataset.j; tip.innerHTML=`<b>${cap(labL(M[ms[j]]))}</b>`+series.map(se=>`<div class="r"><span>${esc(se.n)}</span><span>${T[j]?Math.round(se.m[j]/T[j]*100)+'%':'—'}</span></div>`).join('')+`<div class="r"><span>Totale</span><span>${fmtV(T[j])}</span></div>`; tip.hidden=false; const bb=el.getBoundingClientRect(),x=(ev.clientX||bb.left)-bb.left; tip.style.left=Math.min(Math.max(x-90,0),Math.max(bb.width-220,0))+'px'; tip.style.top='4px';};
    r.addEventListener('mousemove',sh); r.addEventListener('click',sh); r.addEventListener('mouseleave',()=>tip.hidden=true);
  });
}
const SIMF=[{k:'SN',n:'SIM nuove',c:'S',u:'S'},{k:'MNP',n:'SIM MNP',c:'S',u:'S'},{k:'L',n:'Luce',c:'L',u:'L'},{k:'G',n:'Gas',c:'G',u:'G'},{k:'A',n:'Fibra',c:'A',u:'A'}];
const SIMV={}; let simFor=null, simCtx=null;
function simState(n){ if(!SIMV[n]){ const s=byName[n], u=s.u; SIMV[n]={q:{SN:'',MNP:'',L:'',G:'',A:''},u:{SN:12,MNP:22,MNPhi:32,L:u.L,G:u.G,A:u.A},R:'',B:'19.90'}; } return SIMV[n]; }
function renderSim(f,t){
  const sec=$('simSec'); const isShop=S.shop!==ALL && byName[S.shop];
  sec.hidden=!isShop; if(!isShop) return;
  const sh=byName[S.shop], st=simState(sh.n), u=sh.u||{};
  simCtx={f,t};
  if(simFor!==sh.n){
    simFor=sh.n;
    $('simIn').innerHTML = SIMF.map(x=>`<div class="sf"><label for="sq_${x.k}"><i class="sw" style="background:var(--${x.c})"></i>${x.n}</label><input id="sq_${x.k}" type="number" min="0" step="1" inputmode="numeric" placeholder="0" data-sq="${x.k}" value="${st.q[x.k]}">${x.k==='MNP' ? `<span class="u">≥25 MNP e ≥5 energy € <input id="su_MNPhi" type="number" min="0" step="0.5" data-su="MNPhi" value="${st.u.MNPhi}" aria-label="Compenso MNP sopra soglia"></span><span class="u">altrimenti € <input id="su_MNP" type="number" min="0" step="0.5" data-su="MNP" value="${st.u.MNP}" aria-label="Compenso MNP sotto soglia"></span><span class="h" id="simMnpSt"></span>` : `<span class="u">€ <input id="su_${x.k}" type="number" min="0" step="0.5" data-su="${x.k}" value="${st.u[x.k]}" aria-label="Compenso per ${x.n}"> cad.</span>`}</div>`).join('')
      + `<div class="sf"><label for="su_B"><i class="sw" style="background:var(--accent)"></i>Compenso al banco</label><span class="auto" id="simBq">0 SIM</span><span class="u">€ <input id="su_B" type="number" min="0" step="0.1" data-sb="1" value="${st.B}" aria-label="Compenso al banco per SIM"> a SIM</span><span class="h">SIM nuove + MNP</span></div>`
      + `<div class="sf"><label for="sq_R"><i class="sw" style="background:var(--fg-3)"></i>Ricorrente</label><input id="sq_R" type="number" min="0" step="1" inputmode="decimal" placeholder="0" data-sr="1" value="${st.R}"><span class="h">€ al mese${u.R?` · ultimi 3 mesi ${eur(u.R)} <button type="button" id="simUseR">usa</button>`:''}</span></div>`;
  }
  $('simIntro').textContent = `Scrivi i pezzi che ${nice(sh.n)} potrebbe fare in un mese. SIM nuove a 12 €; MNP a 32 € se in un mese ci sono almeno 25 MNP e almeno 5 energy (luce + gas), altrimenti 22 €; luce, gas e fibra ai compensi tipici del negozio negli ultimi 12 inviti a fatturare. Tutti i valori si possono modificare. Il risultato si confronta con la media mensile del periodo scelto (${rangeTxt(f,t)}).`;
  simCalc();
}
function simCalc(){
  if(!simCtx || !simFor) return; const {f,t}=simCtx; const sh=byName[simFor], st=simState(simFor);
  const q=k=>Math.max(+st.q[k]||0,0), uu=k=>Math.max(+st.u[k]||0,0), R=Math.max(+st.R||0,0);
  const sim={SIM:q('SN')+q('MNP'),L:q('L'),G:q('G'),A:q('A')};
  const B=Math.max(+String(st.B).replace(',','.')||0,0), banco=sim.SIM*B;
  if($('simBq')) $('simBq').textContent=fmtN(sim.SIM)+' SIM';
  const mnpOk = q('MNP')>=25 && (sim.L+sim.G)>=5;
  const unitOf = k => k==='MNP' ? (mnpOk? uu('MNPhi') : uu('MNP')) : uu(k);
  if($('simMnpSt')) $('simMnpSt').innerHTML = mnpOk? `<b class="up">soglia raggiunta: ${eur(uu('MNPhi'),true)} a MNP</b>` : `soglia non raggiunta (${fmtN(q('MNP'))} MNP, ${fmtN(sim.L+sim.G)} energy): ${eur(uu('MNP'),true)} a MNP`;
  const opt=SIMF.reduce((a,x)=>a+q(x.k)*unitOf(x.k),0)+R, comp=opt+banco;
  const pts=(sim.L+sim.G)*5+sim.A*3+sim.SIM;
  const tt=Math.min(t,LI), cm=tt>=f? tt-f+1:0, pm=t-f+1;
  const avgC = cm? sumC(sh.c,f,tt)/cm : null;
  const avg=k=>sum(sh[k],f,t)/pm;
  const avgPts = (avg('L')+avg('G'))*5+avg('A')*3+avg('S');
  let bestC=0,bestI=-1; for(let i=f;i<=tt;i++) if((sh.c[i]||0)>bestC){bestC=sh.c[i];bestI=i;}
  const af1=v=>v.toLocaleString('it-IT',{maximumFractionDigits:1});
  const vr=(a,b)=> b>0? `<span class="${a>=b?'up':'down'}">${a>=b?'+':'−'}${Math.abs((a-b)/b*100).toFixed(0)}%</span>` : (a>0?'<span class="up">nuovo</span>':'—');
  $('simTot').textContent=eur(comp);
  $('simTotD').innerHTML = `di cui Optima <b>${eur(opt)}</b>`+(avgC!=null? ` (${vr(opt,avgC)} sulla media mensile ${eur(avgC)}`+(bestI>=0?`, miglior mese ${eur(bestC)}`:'')+')' : '')+` · banco <b>${eur(banco)}</b>`;
  $('simPts').textContent=fmtN(pts);
  // posizione tra i negozi del filtro (media mensile punti del periodo)
  const others=D.shops.filter(x=>inPool(x)&&x.n!==sh.n).map(x=>{let p=0;for(let i=f;i<=t;i++)p+=((x.L[i]||0)+(x.G[i]||0))*5+(x.A[i]||0)*3+(x.S[i]||0);return p/pm});
  const posNow=1+others.filter(v=>v>avgPts).length, posSim=1+others.filter(v=>v>pts).length, tot=others.length+1;
  $('simPtsD').innerHTML = `${vr(pts,avgPts)} sulla media mensile (${af1(avgPts)})`+(others.length&&!S.locked?` · posizione ${posSim}° su ${tot}`:'')+(others.length&&!S.locked&&posSim!==posNow?` (oggi ${posNow}°)`:'')+(scopeTxt()?` · ${scopeTxt()}`:'');
  const rows=[
    ['Compensi Optima',opt,avgC,v=>eur(v)],
    ['SIM (nuove + MNP)',sim.SIM,avg('S'),af1],
    ['di cui MNP',q('MNP'),null,af1],
    ['Luce',sim.L,avg('L'),af1],['Gas',sim.G,avg('G'),af1],['Fibra',sim.A,avg('A'),af1],
    ['Ricorrente',R,null,v=>eur(v)],
    [`Compenso al banco (${eur(B,true)} × ${fmtN(sim.SIM)} SIM)`,banco,null,v=>eur(v,true)],
    ['Totale con banco',comp,null,v=>eur(v)],
    ['Punti',pts,avgPts,af1]
  ];
  $('simTab').innerHTML = `<thead><tr><th>Voce</th><th>Simulazione</th><th>Media mensile del periodo</th><th>Differenza</th><th>Variazione</th></tr></thead><tbody>`+rows.map(([n,a,b,fm])=>`<tr${n==='Compensi Optima'||n==='Punti'||n==='Totale con banco'?' class="tot"':''}><td>${n}</td><td>${fm(a)}</td><td>${b==null?'<span class="z">—</span>':fm(b)}</td><td>${b==null?'—':(a-b>=0?'+':'−')+fm(Math.abs(a-b))}</td><td>${b==null?'—':vr(a,b)}</td></tr>`).join('')+'</tbody>';
  const parts=SIMF.filter(x=>q(x.k)).map(x=>`${fmtN(q(x.k))} ${x.n.toLowerCase()} × ${eur(unitOf(x.k),true)}`);
  $('simNote').textContent = (parts.length||R? 'Calcolo: '+parts.join(' + ')+(R?` + ricorrente ${eur(R,true)}`:'')+(banco?` + banco ${fmtN(sim.SIM)} SIM × ${eur(B,true)}`:'')+` = ${eur(comp,true)}. `:'')+'Il confronto con la media riguarda solo i compensi Optima: il compenso al banco si aggiunge a parte. '+'La simulazione non viene salvata e non modifica i dati del negozio. Medie del periodo: compensi sui mesi fatturati, pezzi su tutti i mesi.';
}
document.addEventListener('input',e=>{
  const el=e.target; if(!simFor) return; const st=simState(simFor);
  if(el.dataset.sq){ st.q[el.dataset.sq]=el.value; simCalc(); }
  else if(el.dataset.su){ st.u[el.dataset.su]=el.value; simCalc(); }
  else if(el.dataset.sr){ st.R=el.value; simCalc(); }
  else if(el.dataset.sb){ st.B=el.value; simCalc(); }
});
document.addEventListener('click',e=>{
  if(e.target.id==='simUseR'){ const st=simState(simFor); st.R=String(byName[simFor].u.R); $('sq_R').value=st.R; simCalc(); }
  if(e.target.id==='simClear'){ delete SIMV[simFor]; simFor=null; render(); }
});
function renderCmpP(f,t,cr){
  const sec=$('cmpPSec'); sec.hidden=S.locked; if(S.locked) return;
  if(!S.cpOff) S.cpOff=new Set(); if(!S.cpm) S.cpm='pts';
  const inReg=s=>(S.reg==='Tutte'||s.r===S.reg) && !S.excl.has(s.n);
  const names=[...new Set(D.shops.filter(inReg).map(s=>agentOf(s)||'Senza agente'))].sort((a,b)=>a==='Senza agente'?1:b==='Senza agente'?-1:a.localeCompare(b,'it'));
  if(!names.length){ $('cpTab').innerHTML=''; return; }
  $('cpSel').innerHTML=names.map((n,j)=>`<button class="chip" type="button" data-cps="${esc(n)}" aria-pressed="${!S.cpOff.has(n)}"><i class="sw" style="background:var(--k${(j%6)+1});margin-right:5px"></i>${esc(n)}</button>`).join('');
  $('cpMis').innerHTML=PM.map(([v,l])=>`<button class="chip" type="button" data-cpm="${v}" aria-pressed="${S.cpm===v}">${l}</button>`).join('');
  const sel=names.map((n,j)=>({n,col:`var(--k${(j%6)+1})`})).filter(x=>!S.cpOff.has(x.n));
  const pm=t-f+1, ct=Math.min(t,LI), cm=ct>=f?ct-f+1:0;
  const agg=(n,a,b,cb)=>{ const shops=D.shops.filter(s=>inReg(s)&&(agentOf(s)||'Senza agente')===n);
    const r={n,shops:shops.length,act:0,c:0,S:0,L:0,G:0,A:0,pts:0};
    shops.forEach(s=>{ let any=0; for(let i=a;i<=b;i++){ const v=((s.L[i]||0)+(s.G[i]||0))*5+(s.A[i]||0)*3+(s.S[i]||0); r.pts+=v; r.S+=s.S[i]||0; r.L+=s.L[i]||0; r.G+=s.G[i]||0; r.A+=s.A[i]||0; if(v>0) any=1; } for(let i=a;i<=Math.min(cb,LI);i++) r.c+=s.c[i]||0; r.act+=any; });
    return r; };
  const cur=sel.map(x=>({...agg(x.n,f,t,t),col:x.col}));
  let prv=null; if(cr) prv=Object.fromEntries(sel.map(x=>[x.n,agg(x.n,cr[0],cr[1], (cr[1]-cr[0])===(t-f)? cr[0]+(ct-f) : cr[1])]));
  const tot=cur.reduce((a,r)=>a+r.pts,0);
  const af1=v=>v.toLocaleString('it-IT',{maximumFractionDigits:1});
  const vr=(a,b)=> b>0? `<span class="sub ${a>=b?'up':'down'}">${a>=b?'+':'−'}${Math.abs((a-b)/b*100).toFixed(0)}%</span>` : '';
  const metrics=[
    ['Negozi (attivi / totali)', r=>`${fmtN(r.act)} / ${fmtN(r.shops)}`, null, r=>r.act],
    ['Compensi', r=>cm?eur(r.c):'—', r=>r.c, r=>r.c],
    ['Compensi medi al mese', r=>cm?eur(r.c/cm):'—', r=>r.c, r=>r.c],
    ['Compensi medi per negozio attivo', r=>cm&&r.act?eur(r.c/r.act):'—', null, r=>r.act?r.c/r.act:0],
    ['SIM', r=>fmtN(r.S), r=>r.S, r=>r.S],
    ['Luce', r=>fmtN(r.L), r=>r.L, r=>r.L],
    ['Gas', r=>fmtN(r.G), r=>r.G, r=>r.G],
    ['Energy (luce + gas)', r=>fmtN(r.L+r.G), r=>r.L+r.G, r=>r.L+r.G],
    ['Fibra', r=>fmtN(r.A), r=>r.A, r=>r.A],
    ['Punti (5 · 3 · 1)', r=>fmtN(r.pts), r=>r.pts, r=>r.pts],
    ['Punti medi al mese', r=>af1(r.pts/pm), r=>r.pts, r=>r.pts],
    ['Punti medi per negozio attivo', r=>r.act?af1(r.pts/r.act):'—', null, r=>r.act?r.pts/r.act:0],
    ['Quota sui punti dei portafogli scelti', r=>tot?af1(r.pts/tot*100)+'%':'—', null, r=>r.pts]
  ];
  const head=`<thead><tr><th>Voce</th>${cur.map(r=>`<th><i class="sw" style="background:${r.col};margin-right:5px"></i>${esc(r.n)}</th>`).join('')}</tr></thead>`;
  const body=metrics.map(([lab,fmt,vf,rk])=>{ const vals=cur.map(rk), mx=Math.max(...vals);
    return `<tr><td>${lab}</td>${cur.map((r,j)=>`<td class="${cur.length>1&&vals[j]===mx&&mx>0?'best':''}">${fmt(r)}${prv&&vf?vr(vf(r),vf(prv[r.n])):''}</td>`).join('')}</tr>`; }).join('');
  $('cpTab').innerHTML=head+'<tbody>'+body+'</tbody>';
  $('cpTxt').textContent=`${cap(rangeTxt(f,t))}${S.reg!=='Tutte'?' · '+S.reg:''} · ${cur.length} portafogli a confronto`+(prv?` · variazioni rispetto a ${rangeTxt(cr[0],cr[1])}`:'')+(S.excl.size?` · simulazione: ${S.excl.size} negozi tolti`:'')+'. In evidenza il valore più alto di ogni riga.';
  // grafico andamento mensile
  const k=S.cpm, tt=k==='c'?ct:t, ms=[]; for(let i=f;i<=tt;i++) ms.push(i);
  $('cpChartT').textContent='Andamento mese per mese · '+PM.find(x=>x[0]===k)[1];
  $('cpLg').innerHTML=cur.map(r=>`<span><i class="sw" style="background:${r.col}"></i>${esc(r.n)}</span>`).join('');
  const series=cur.map(r=>({n:r.n,col:r.col,v:ms.map(i=>D.shops.filter(s=>inReg(s)&&(agentOf(s)||'Senza agente')===r.n).reduce((a,s)=>a+Math.max(pv(s,k,i),0),0))}));
  lineChart($('cpChart'),series,ms,k==='c'?(v=>eur(v)):(v=>fmtN(v)));
  $('cpNote').textContent='I portafogli sono gli agenti assegnati nella Rete del portale; i filtri Area e Periodo valgono anche qui, il filtro Agente no. '+`Compensi fino a ${labL(M[LI])}. Punti: energy 5, fibra 3, SIM 1.`;
}
function lineChart(el,series,ms,fmtV){
  const W=el.clientWidth||900,H=250,pl=48,pr=60,pt=14,pb=26,iw=W-pl-pr,ih=H-pt-pb,n=ms.length;
  if(!n||!series.length){ el.innerHTML=''; return; }
  const mx=Math.max(1,...series.flatMap(s=>s.v)); const st=niceStep(mx), top=Math.ceil(mx/st)*st;
  const x=j=>n===1?pl+iw/2:pl+j*iw/(n-1), y=v=>pt+ih*(1-v/top), every=Math.ceil(n/(W<520?6:12));
  let s=`<svg viewBox="0 0 ${W} ${H}" width="${W}" height="${H}" role="img" aria-label="Andamento dei portafogli">`;
  for(let v=0;v<=top+1e-9;v+=st) s+=`<line class="gl" x1="${pl}" x2="${W-pr}" y1="${y(v)}" y2="${y(v)}"/><text class="ax" x="${pl-6}" y="${y(v)+4}" text-anchor="end">${Math.abs(v)>=1000?(v/1000).toLocaleString('it-IT')+'k':v}</text>`;
  ms.forEach((i,j)=>{ if(j%every===0) s+=`<text class="ax" x="${x(j)}" y="${H-8}" text-anchor="middle">${labX(M[i])}</text>`; });
  series.forEach(se=>{ s+=`<path class="ln2" stroke="${se.col}" d="${se.v.map((v,j)=>(j?'L':'M')+x(j).toFixed(1)+' '+y(v).toFixed(1)).join('')}"/>`; se.v.forEach((v,j)=>{ s+=`<circle cx="${x(j)}" cy="${y(v)}" r="2.6" fill="${se.col}"/>`; }); const L=se.v.length-1; s+=`<text class="vl" x="${x(L)+6}" y="${y(se.v[L])+4}" style="fill:${se.col};font-weight:600">${fmtV(se.v[L])}</text>`; });
  ms.forEach((i,j)=>{ s+=`<rect class="hit" data-j="${j}" x="${x(j)-iw/Math.max(n-1,1)/2}" y="${pt}" width="${iw/Math.max(n-1,1)}" height="${ih}" fill="transparent"/>`; });
  s+='</svg>'; el.innerHTML=s+'<div class="tip" hidden></div>';
  const tip=el.querySelector('.tip');
  el.querySelectorAll('.hit').forEach(r=>{ const sh=ev=>{const j=+r.dataset.j; tip.innerHTML=`<b>${cap(labL(M[ms[j]]))}</b>`+series.map(se=>`<div class="r"><span>${esc(se.n)}</span><span>${fmtV(se.v[j])}</span></div>`).join(''); tip.hidden=false; const bb=el.getBoundingClientRect(),xx=(ev.clientX||bb.left)-bb.left; tip.style.left=Math.min(Math.max(xx-90,0),Math.max(bb.width-220,0))+'px'; tip.style.top='4px';}; r.addEventListener('mousemove',sh); r.addEventListener('click',sh); r.addEventListener('mouseleave',()=>tip.hidden=true); });
}
applyPreset('all');
render();
// ---- Esportazione Excel del periodo scelto ----
// Generatore .xlsx minimo (nessuna libreria esterna)
const XL=(()=>{
  const col=c=>{let s='';c++;while(c){const m=(c-1)%26;s=String.fromCharCode(65+m)+s;c=(c-1-m)/26|0}return s};
  const encode_cell=({r,c})=>col(c)+(r+1);
  const encode_range=({s,e})=>encode_cell(s)+':'+encode_cell(e);
  const utils={encode_cell,encode_range,book_new:()=>({names:[],sheets:[]}),
    book_append_sheet:(wb,ws,n)=>{wb.names.push(n);wb.sheets.push(ws)},
    aoa_to_sheet:rows=>{const ws={'!rows':rows.length,'!ncols':0};rows.forEach((row,r)=>{ws['!ncols']=Math.max(ws['!ncols'],row.length);row.forEach((v,c)=>{if(v===null||v===undefined||v==='')return;ws[encode_cell({r,c})]={v}})});return ws}};
  const xe=s=>String(s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])).replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g,'');
  const FM={'#,##0.00 "€"':1,'#,##0':2,'0.0%':3,'#,##0.0':4};
  function sheetXml(ws){
    let x='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    if(ws['!cols']) x+='<cols>'+ws['!cols'].map((c,i)=>`<col min="${i+1}" max="${i+1}" width="${c.wch+2}" customWidth="1"/>`).join('')+'</cols>';
    x+='<sheetData>';
    for(let r=0;r<ws['!rows'];r++){ let cells='';
      for(let c=0;c<ws['!ncols'];c++){ const ref=encode_cell({r,c}), o=ws[ref]; if(!o) continue;
        if(typeof o.v==='number' && isFinite(o.v)){ const st=FM[o.z]||0; cells+=`<c r="${ref}"${st?` s="${st}"`:''}><v>${o.v}</v></c>`; }
        else cells+=`<c r="${ref}" t="inlineStr"${(r===0||o.b)?' s="5"':''}><is><t xml:space="preserve">${xe(o.v)}</t></is></c>`; }
      x+=`<row r="${r+1}">${cells}</row>`; }
    x+='</sheetData>'; if(ws['!autofilter']) x+=`<autoFilter ref="${ws['!autofilter'].ref}"/>`;
    return x+'</worksheet>';
  }
  const enc=new TextEncoder();
  const CRC=(()=>{const t=new Uint32Array(256);for(let n=0;n<256;n++){let c=n;for(let k=0;k<8;k++)c=c&1?0xEDB88320^(c>>>1):c>>>1;t[n]=c>>>0}return t})();
  const crc32=b=>{let c=~0;for(let i=0;i<b.length;i++)c=CRC[(c^b[i])&255]^(c>>>8);return (~c)>>>0};
  function zip(files){
    const parts=[],cent=[];let off=0;
    files.forEach(([name,str])=>{const nb=enc.encode(name),d=enc.encode(str),cr=crc32(d);
      const h=new DataView(new ArrayBuffer(30));h.setUint32(0,0x04034b50,true);h.setUint16(4,20,true);h.setUint16(8,0,true);h.setUint32(14,cr,true);h.setUint32(18,d.length,true);h.setUint32(22,d.length,true);h.setUint16(26,nb.length,true);
      parts.push(new Uint8Array(h.buffer),nb,d);
      const ch=new DataView(new ArrayBuffer(46));ch.setUint32(0,0x02014b50,true);ch.setUint16(4,20,true);ch.setUint16(6,20,true);ch.setUint32(16,cr,true);ch.setUint32(20,d.length,true);ch.setUint32(24,d.length,true);ch.setUint16(28,nb.length,true);ch.setUint32(42,off,true);
      cent.push(new Uint8Array(ch.buffer),nb); off+=30+nb.length+d.length;});
    const cs=cent.reduce((a,b)=>a+b.length,0);const e=new DataView(new ArrayBuffer(22));e.setUint32(0,0x06054b50,true);e.setUint16(8,files.length,true);e.setUint16(10,files.length,true);e.setUint32(12,cs,true);e.setUint32(16,off,true);
    const all=[...parts,...cent,new Uint8Array(e.buffer)];const out=new Uint8Array(all.reduce((a,b)=>a+b.length,0));let p=0;all.forEach(a=>{out.set(a,p);p+=a.length});return out;
  }
  function write(wb){
    const ns='http://schemas.openxmlformats.org/', R=ns+'officeDocument/2006/relationships';
    const files=[
      ['[Content_Types].xml',`<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="${ns}package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>${wb.sheets.map((s,i)=>`<Override PartName="/xl/worksheets/sheet${i+1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`).join('')}</Types>`],
      ['_rels/.rels',`<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="${ns}package/2006/relationships"><Relationship Id="rId1" Type="${R}/officeDocument" Target="xl/workbook.xml"/></Relationships>`],
      ['xl/workbook.xml',`<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="${ns}spreadsheetml/2006/main" xmlns:r="${R}"><sheets>${wb.names.map((n,i)=>`<sheet name="${xe(n)}" sheetId="${i+1}" r:id="rId${i+1}"/>`).join('')}</sheets>${wb.sheets.some(s=>s['!autofilter'])?'<definedNames>'+wb.sheets.map((s,i)=>s['!autofilter']?`<definedName name="_xlnm._FilterDatabase" localSheetId="${i}" hidden="1">'${xe(wb.names[i])}'!${s['!autofilter'].ref.replace(/([A-Z]+)(\d+)/g,'$$$1$$$2')}</definedName>`:'').join('')+'</definedNames>':''}</workbook>`],
      ['xl/_rels/workbook.xml.rels',`<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="${ns}package/2006/relationships">${wb.sheets.map((s,i)=>`<Relationship Id="rId${i+1}" Type="${R}/worksheet" Target="worksheets/sheet${i+1}.xml"/>`).join('')}<Relationship Id="rId${wb.sheets.length+1}" Type="${R}/styles" Target="styles.xml"/></Relationships>`],
      ['xl/styles.xml',`<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="${ns}spreadsheetml/2006/main"><numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0.00 &quot;€&quot;"/><numFmt numFmtId="165" formatCode="0.0%"/><numFmt numFmtId="166" formatCode="#,##0.0"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="6"><xf/><xf numFmtId="164" applyNumberFormat="1"/><xf numFmtId="3" applyNumberFormat="1"/><xf numFmtId="165" applyNumberFormat="1"/><xf numFmtId="166" applyNumberFormat="1"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>`],
      ...wb.sheets.map((s,i)=>[`xl/worksheets/sheet${i+1}.xml`,sheetXml(s)])];
    return zip(files);
  }
  return {utils,write};
})();
const boldRow=(X,ws,r,n)=>{for(let c=0;c<n;c++){const o=ws[X.utils.encode_cell({r,c})]; if(o) o.b=true;}};
function tots(s,a,b){
  const g=k=>sum(s[k],a,b), ct=Math.min(b,LI);
  const o={c: ct>=a? sumC(s.c,a,ct):null, S:g('S'), L:g('L'), G:g('G'), A:g('A')};
  o.EN=o.L+o.G; o.P=o.EN*W_EN+o.A*W_FI+o.S*W_SIM; return o;
}
function buildWorkbook(X){
  const f=S.from, t=S.to, cr=cmpRange(), sh=series(S.shop), isAll=S.shop===ALL;
  const EUR='#,##0.00 "€"', INT='#,##0', PCT='0.0%';
  const wb=X.utils.book_new();
  const sheet=(rows,widths,fmts)=>{ const ws=X.utils.aoa_to_sheet(rows); ws['!cols']=widths.map(w=>({wch:w}));
    if(fmts) Object.entries(fmts).forEach(([ref,z])=>{ if(ws[ref]&&typeof ws[ref].v==='number') ws[ref].z=z; });
    return ws; };
  const colFmt=(ws,rows,from,map)=>{ for(let r=from;r<rows.length;r++) Object.entries(map).forEach(([ci,z])=>{ const ref=X.utils.encode_cell({r,c:+ci}); if(ws[ref]&&typeof ws[ref].v==='number') ws[ref].z=z; }); };
  const scope = isAll ? ('Tutti i negozi'+(scopeTxt()?' · '+scopeTxt():'')) : nice(sh.n);
  const note1 = `Compensi: dagli inviti a fatturare Optima, disponibili fino a ${labL(M[LI])}.`;
  const repMs = M.filter((m,i)=>isRep(i)).map(m=>labL(m)+(PART[m]?' (fino al '+fmtD(PART[m])+')':''));
  const note2 = repMs.length? `Servizi attivati: inviti a fatturare fino a ${labL(M[LI])}; ${repMs.join(', ')} dal ReportDealer (contratti attivi).` : '';
  // Riepilogo
  const a=tots(sh,f,t), b=cr?tots(sh,cr[0],cr[1]):null;
  const VO=[['Compensi (€)','c',EUR],['SIM attivate','S',INT],['Luce','L',INT],['Gas','G',INT],['Energy (luce + gas)','EN',INT],['Fibra','A',INT],['Punti (energy 5 · fibra 3 · SIM 1)','P',INT]];
  const R=[['Analisi punto vendita'],[],['Negozio / portafoglio',scope],['Periodo',cap(rangeTxt(f,t))+` (${t-f+1} mesi)`],['Confronto',cr?cap(rangeTxt(cr[0],cr[1]))+` (${cr[1]-cr[0]+1} mesi)`:'Nessuno'],
    ...(S.excl.size&&isAll?[['Negozi esclusi (simulazione)',[...S.excl].map(nice).join(', ')]]:[]),
    ['Estratto il',new Date().toLocaleDateString('it-IT')],[],
    ['Voce','Periodo','Media mensile', ...(b?['Confronto','Media mensile confronto','Variazione % (media mensile)']:[])]];
  const h0=R.length;
  const mo=(o,k,a1,b1)=> k==='c'? (o.c==null?null:o.c/(Math.min(b1,LI)-a1+1)) : o[k]/(b1-a1+1);
  VO.forEach(([n,k])=>{ const va=a[k], ma=mo(a,k,f,t); const row=[n,va,ma];
    if(b){ const vb=b[k], mb=mo(b,k,cr[0],cr[1]); row.push(vb,mb,(ma!=null&&mb)? ma/mb-1 : null); }
    R.push(row); });
  R.push([],[note1]); if(note2) R.push([note2]); if(t>LI) R.push([`Nel periodo i compensi sono contati fino a ${labL(M[LI])}: la media mensile dei compensi è calcolata solo sui mesi fatturati.`]);
  const ws1=sheet(R,[34,22,16,16,22,26]); boldRow(X,ws1,h0-1,6);
  for(let i=0;i<VO.length;i++){ const z=VO[i][2], r=h0+i; [1,2,3,4].forEach(c=>{const ref=X.utils.encode_cell({r,c}); if(ws1[ref]&&typeof ws1[ref].v==='number') ws1[ref].z= c===2||c===4 ? (z===EUR?EUR:'#,##0.0') : z;}); const ref=X.utils.encode_cell({r,c:5}); if(ws1[ref]&&typeof ws1[ref].v==='number') ws1[ref].z=PCT; }
  X.utils.book_append_sheet(wb,ws1,'Riepilogo');
  // Mese per mese
  const mrow=(s,i)=>{const c= i>LI?null:(s.c[i]||0), en=(s.L[i]||0)+(s.G[i]||0); return [cap(labL(M[i]))+(PART[M[i]]?' (parziale)':''), isRep(i)?'Report dealer':'Invito a fatturare', c, s.S[i]||0, s.L[i]||0, s.G[i]||0, en, s.A[i]||0, en*W_EN+(s.A[i]||0)*W_FI+(s.S[i]||0)*W_SIM];};
  const HM=['Mese','Fonte servizi','Compensi (€)','SIM','Luce','Gas','Energy','Fibra','Punti'];
  const R2=[[scope+' · '+cap(rangeTxt(f,t))],HM]; for(let i=f;i<=t;i++) R2.push(mrow(sh,i));
  R2.push(['Totale','',a.c,a.S,a.L,a.G,a.EN,a.A,a.P]);
  if(cr){ R2.push([],['Periodo di confronto · '+cap(rangeTxt(cr[0],cr[1]))],HM); for(let i=cr[0];i<=cr[1];i++) R2.push(mrow(sh,i)); R2.push(['Totale','',b.c,b.S,b.L,b.G,b.EN,b.A,b.P]); }
  const ws2=sheet(R2,[20,18,14,9,9,9,9,9,10]); R2.forEach((r,k)=>{ if(r[0]==='Mese'||r[0]==='Totale'||(r.length===1&&k>0)) boldRow(X,ws2,k,9); }); colFmt(ws2,R2,2,{2:EUR,3:INT,4:INT,5:INT,6:INT,7:INT,8:INT});
  X.utils.book_append_sheet(wb,ws2,'Mese per mese');
  // Negozi (solo vista non bloccata)
  if(!S.locked){
    const pool = isAll ? D.shops.filter(inPool) : [byName[S.shop]];
    const HN=['Negozio','Regione','Comune','Prov.','Agente','Codice attivo dal','Compensi (€)','SIM','Luce','Gas','Energy','Fibra','Punti', ...(cr?['Compensi confronto (€)','SIM confronto','Energy confronto','Fibra confronto','Punti confronto','Variazione % punti']:[])];
    const rows=pool.map(s=>{const x=tots(s,f,t); const r=[nice(s.n),s.r||'',s.com||'',s.p||'',agentOf(s),s.cod?fmtD(s.cod):'',x.c,x.S,x.L,x.G,x.EN,x.A,x.P];
      if(cr){const y=tots(s,cr[0],cr[1]); const same=(cr[1]-cr[0])===(t-f); const pa=x.P/(t-f+1), pb=y.P/(cr[1]-cr[0]+1); r.push(y.c,y.S,y.EN,y.A,y.P, pb? (same? x.P/y.P-1 : pa/pb-1) : null);} return r;})
      .sort((p,q)=>q[12]-p[12]);
    const R3=[[ (isAll?scope:'Negozio')+' · '+cap(rangeTxt(f,t))+' · ordinati per punti'],HN,...rows];
    const ws3=sheet(R3,[34,10,18,6,20,14,14,8,8,8,8,8,9,16,10,10,10,10,12]); boldRow(X,ws3,1,HN.length);
    colFmt(ws3,R3,2,{6:EUR,7:INT,8:INT,9:INT,10:INT,11:INT,12:INT,13:EUR,14:INT,15:INT,16:INT,17:INT,18:PCT});
    ws3['!autofilter']={ref:X.utils.encode_range({s:{r:1,c:0},e:{r:R3.length-1,c:HN.length-1}})};
    X.utils.book_append_sheet(wb,ws3,'Negozi');
    if(isAll){
      const R4=[['Negozio','Agente','Mese','Fonte servizi','Compensi (€)','SIM','Luce','Gas','Energy','Fibra','Punti']];
      pool.forEach(s=>{ for(let i=f;i<=t;i++){ const m=mrow(s,i); R4.push([nice(s.n),agentOf(s),...m]); } });
      const ws4=sheet(R4,[34,20,20,18,14,8,8,8,8,8,9]); colFmt(ws4,R4,1,{4:EUR,5:INT,6:INT,7:INT,8:INT,9:INT,10:INT});
      ws4['!autofilter']={ref:X.utils.encode_range({s:{r:0,c:0},e:{r:R4.length-1,c:10}})};
      X.utils.book_append_sheet(wb,ws4,'Negozi mese per mese');
    }
  }
  return wb;
}
$('xlsBtn').addEventListener('click',async()=>{
  const btn=$('xlsBtn'), msg=$('xlsMsg'); 
  btn.disabled=true; msg.textContent='Preparo il file…';
  try{
    const X=XL;
    const wb=buildWorkbook(X);
    const buf=X.write(wb);
    const who = S.shop===ALL ? ('Portafoglio'+(S.agent!=='Tutti'&&S.agent!=='__none__'?' '+S.agent:'')+(S.reg!=='Tutte'?' '+S.reg:'')) : nice(byName[S.shop].n);
    const fn = (`Analisi ${who} ${M[S.from]}${S.to!==S.from?' '+M[S.to]:''}`).replace(/[\\/:*?"<>|]+/g,' ').replace(/\s+/g,' ').trim()+'.xlsx';
    const a=document.createElement('a'); a.href=URL.createObjectURL(new Blob([buf],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'})); a.download=fn; document.body.appendChild(a); a.click(); setTimeout(()=>{URL.revokeObjectURL(a.href);a.remove()},2000);
    msg.textContent='File pronto';
  }catch(e){
    msg.textContent='Download non riuscito, riprova';
  }finally{ btn.disabled=false; setTimeout(()=>{ if(msg.textContent==='File pronto') msg.textContent=''; },4000); }
});
let rt; window.addEventListener('resize',()=>{clearTimeout(rt);rt=setTimeout(render,150)});
})();
