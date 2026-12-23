// Analisi portafoglio: pagina del cliente ("Portafoglio dealer") portata nel portale il 23/12/2026.
// I dati arrivano dal server (App\Services\PortfolioAnalysis::portfolio) nel tag #analisi-dati; qui solo grafici, tabelle ed Excel.
(function(){
"use strict";
const src=document.getElementById("analisi-dati");
if(!src)return;
const DATA=JSON.parse(src.textContent);
const esc=s=>String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const M=DATA.mesi, NM=M.length;
const MI={"01":"gen","02":"feb","03":"mar","04":"apr","05":"mag","06":"giu","07":"lug","08":"ago","09":"set","10":"ott","11":"nov","12":"dic"};
const lab=m=>MI[m.slice(5)]+" "+m.slice(2,4);
const labL=m=>({"01":"gennaio","02":"febbraio","03":"marzo","04":"aprile","05":"maggio","06":"giugno","07":"luglio","08":"agosto","09":"settembre","10":"ottobre","11":"novembre","12":"dicembre"})[m.slice(5)]+" "+m.slice(0,4);
const eur=v=>"€ "+Math.round(v).toLocaleString("it-IT");
const nf=v=>Math.round(v).toLocaleString("it-IT");
const pct=v=>(v>0?"+":"")+Math.round(v*100)+"%";
const BON=DATA.bonus, UNA=DATA.unassigned;
const PORTS=DATA.ports.map((p,i)=>[p,p===UNA?"--s-fuori":"--s-"+(i%5+1),p]).concat([[BON,"--s-bonus","Bonus Optima"]]);
const REGS=DATA.ports.filter(p=>p!==UNA);
const PRODS=[["Mobile","--p-mobile"],["Energia","--p-energia"],["Gas","--p-gas"],["ADSL/Fibra","--p-fibra"],["Servizi (H24/Tutela)","--p-serv"]];
const css=v=>`var(${v})`;
let PF="Tutti", PER="Tutti", FS="Tutti", Q="", SORT={k:"l3",dir:-1}, OPEN=null;
const idx=(m)=>M.indexOf(m);
const L3=M.slice(-3);let H26=[],H25=[];
const shY=(m,k)=>(+m.slice(0,4)+k)+m.slice(4);
const rng=(a,b)=>M.filter(m=>m>=a&&m<=b);
const perLab=ms=>!ms.length?"—":ms.length===1?lab(ms[0]):`${lab(ms[0])} – ${lab(ms[ms.length-1])}`;
const YC=M[NM-1].slice(0,4), YP=String(+YC-1);
const M26=M.filter(m=>m.startsWith(YC));
const QS=[1,2,3,4].map(q=>{const ms=M26.filter(m=>Math.ceil(+m.slice(5)/3)===q);return ms.length?{k:YC+"-Q"+q,l:`T${q} ${YC}${ms.length<3?" (fino a "+MI[ms[ms.length-1].slice(5)]+")":""}`,ms}:null}).filter(Boolean);
let CM="ytd",CMESE=M[NM-1],CQ=QS[QS.length-1].k,CUS={a0:M[Math.max(0,NM-3)],a1:M[NM-1],b0:M[Math.max(0,NM-6)],b1:M[Math.max(0,NM-4)]};
function setCmp(){
  if(CM==="mese"){H26=[CMESE];H25=[shY(CMESE,-1)].filter(m=>M.includes(m))}
  else if(CM==="trim"){H26=QS.find(q=>q.k===CQ).ms;H25=H26.map(m=>shY(m,-1)).filter(m=>M.includes(m))}
  else if(CM==="ytd"){H26=M26;H25=M26.map(m=>shY(m,-1)).filter(m=>M.includes(m))}
  else {H26=rng(CUS.a0,CUS.a1);H25=rng(CUS.b0,CUS.b1)}
}
const dvn=(a,b)=>b>0?a/b-1:(a>0?9:(a<0?-9:-8));
const dv=(a,b)=>b>0?`<span class="${a>=b?"up":"down"}">${pct(a/b-1)}</span>`:(a>0?'<span class="seg">nuovo</span>':'<span class="seg">—</span>');
function bandSvg(x0,w,mt,ih){let s="";M.forEach((m,i)=>{const a=H26.includes(m),b=H25.includes(m);if(a||b)s+=`<rect x="${x0(i)}" y="${mt}" width="${w}" height="${ih}" fill="${a?"var(--accent-soft)":"var(--line-2)"}" opacity="${a?.9:1}"/>`});return s}
function renderCmp(){
  const cm=document.getElementById("cmode");
  if(!cm.children.length)[["mese","Mese"],["trim","Trimestre"],["ytd","Da inizio anno"],["pers","Personalizzato"]].forEach(([k,l])=>{const b=document.createElement("button");b.className="chip";b.dataset.k=k;b.textContent=l;b.onclick=()=>{CM=k;renderCmp();setCmp();renderAll()};cm.appendChild(b)});
  [...cm.children].forEach(b=>b.setAttribute("aria-pressed",b.dataset.k===CM));
  const opt=(arr,v)=>arr.map(([k,l])=>`<option value="${k}" ${k===v?"selected":""}>${l}</option>`).join("");
  const mo=M.map(m=>[m,labL(m)]);let p="";
  if(CM==="mese")p=`<select id="sm" aria-label="Mese">${opt(M26.map(m=>[m,labL(m)]),CMESE)}</select> contro lo stesso mese del ${YP}`;
  else if(CM==="trim")p=`<select id="sq" aria-label="Trimestre">${opt(QS.map(q=>[q.k,q.l]),CQ)}</select> contro lo stesso trimestre del ${YP}`;
  else if(CM==="ytd")p=`gennaio – ${labL(M[NM-1]).split(" ")[0]} ${YC} contro gli stessi mesi del ${YP}`;
  else p=`<span class="ba"></span>A da <select id="a0" aria-label="A da">${opt(mo,CUS.a0)}</select> a <select id="a1" aria-label="A a">${opt(mo,CUS.a1)}</select> &nbsp; <span class="bb"></span>B da <select id="b0" aria-label="B da">${opt(mo,CUS.b0)}</select> a <select id="b1" aria-label="B a">${opt(mo,CUS.b1)}</select>`;
  const cp=document.getElementById("cpick");cp.innerHTML=p;
  const on=(id,f)=>{const e=document.getElementById(id);if(e)e.onchange=()=>{f(e.value);if(CM==="pers"){if(CUS.a0>CUS.a1)[CUS.a0,CUS.a1]=[CUS.a1,CUS.a0];if(CUS.b0>CUS.b1)[CUS.b0,CUS.b1]=[CUS.b1,CUS.b0];renderCmp()}setCmp();renderAll()}};
  on("sm",v=>CMESE=v);on("sq",v=>CQ=v);["a0","a1","b0","b1"].forEach(k=>on(k,v=>CUS[k]=v));
}
function renderSum(){document.getElementById("csum").innerHTML=`<span><span class="ba"></span>Periodo A: <b>${perLab(H26)}</b> (${H26.length} ${H26.length===1?"mese":"mesi"})</span><span><span class="bb"></span>Periodo B: <b>${perLab(H25)}</b> (${H25.length} ${H25.length===1?"mese":"mesi"})</span><span class="seg">Tutti i confronti della pagina usano questi due periodi. Nei grafici A è evidenziato in azzurro, B in grigio.</span>`}
document.getElementById("periodo").textContent=`Compensi pagati da Optima a Effepi e ai singoli negozi, per dealer, da ${labL(M[0])} ${/^[aeiou]/.test(labL(M[NM-1]))?"ad":"a"} ${labL(M[NM-1])}. Fonte: inviti a fatturare di Optima a Effepi e ai negozi.${DATA.historyEnd?` Fino a ${labL(DATA.historyEnd)} dati storici del cliente, poi inviti caricati nel portale.`:""}${DATA.computed.length?` Compensi ai negozi di ${DATA.computed.map(labL).join(", ")}: calcolati dal portale dove manca l'invito di Optima al dealer.`:""}`;
function ports(){return PF==="Tutti"?PORTS.map(p=>p[0]):[PF]}
function sumMon(ms){let s=0;ports().forEach(p=>ms.forEach(m=>s+=DATA.mon[p][idx(m)]));return s}
// chips
const pf=document.getElementById("pf");
[["Tutti",null,"Tutti"],...PORTS.slice(0,3).filter(p=>DATA.dealers.some(d=>d.p===p[0]))].forEach(([k,c,l])=>{const b=document.createElement("button");b.className="chip";b.id="pf-"+l.replace(/\W/g,"");b.innerHTML=(c?`<span class="dot" style="background:${css(c)}"></span>`:"")+esc(l);b.setAttribute("aria-pressed",k===PF);b.onclick=()=>{PF=k;[...pf.children].forEach(x=>x.setAttribute("aria-pressed",x===b));renderAll()};pf.appendChild(b)});
const per=document.getElementById("per");
[["Tutti","Tutti"],["Consumer","Consumer"],["Business","Business"]].forEach(([k,l])=>{const b=document.createElement("button");b.className="chip";b.id="per-"+k;b.textContent=l;b.setAttribute("aria-pressed",k===PER);b.onclick=()=>{PER=k;[...per.children].forEach(x=>x.setAttribute("aria-pressed",x===b));renderProd()};per.appendChild(b)});
function dealersIn(){return DATA.dealers.filter(d=>PF==="Tutti"||d.p===PF)}
function renderKpi(){
  const a=sumMon(H26), b=sumMon(H25);
  const ds=dealersIn().filter(d=>d.p!==BON);
  const act=ds.filter(d=>d.l3>0).length;
  const att=ds.filter(d=>["Fermo","In calo","Mai prodotto"].includes(d.st)&&d.p!==UNA&&!d.ex).length;
  const v=a/b-1;
  const k=[
    [`Effepi · A ${perLab(H26)}`,eur(a),`<b>media ${eur(a/Math.max(1,H26.length))} al mese</b><br>${dv(a,b)} rispetto al periodo B (${eur(b)})`],
    [`Effepi · B ${perLab(H25)}`,eur(b),H25.length?`media ${eur(b/H25.length)} al mese`:"periodo non disponibile"],
    ["Dealer produttivi",nf(act),`con compensi in ${lab(L3[0])}–${lab(L3[2])} su ${ds.length} dealer`],
    ["Dealer da riattivare",nf(att),"fermi, in calo o mai partiti, ancora nei cruscotti"]];
  document.getElementById("kpis").innerHTML=k.map(([l,v,d])=>`<div class="kpi"><div class="eyebrow">${l}</div><div class="v">${v}</div><div class="d">${d}</div></div>`).join("");
}
// ---- stacked bars
function tipAt(el,x,y,html){let t=el.querySelector(".tip");if(!t){t=document.createElement("div");t.className="tip";el.appendChild(t)}t.innerHTML=html;t.hidden=false;const w=el.clientWidth,tw=t.offsetWidth;t.style.left=Math.min(Math.max(0,x+14),w-tw)+"px";t.style.top=Math.max(0,y-10)+"px"}
function hideTip(el){const t=el.querySelector(".tip");if(t)t.hidden=true}
function niceStep(v){const p=Math.pow(10,Math.floor(Math.log10(v)));return [1,2,5,10].find(s=>s*p>=v)*p}
function niceMax(v){const st=niceStep(v/4);return Math.ceil(v/st)*st}
function renderBars(){
  const el=document.getElementById("c1"), ps=ports();
  const W=1000,H=300,ml=58,mr=10,mt=14,mb=30, iw=W-ml-mr, ih=H-mt-mb;
  const tot=M.map((m,i)=>ps.reduce((s,p)=>s+Math.max(0,DATA.mon[p][i]),0));
  const step=niceStep(Math.max(...tot)/4), ymax=Math.ceil(Math.max(...tot)/step)*step;
  const bw=iw/NM, bar=Math.min(38,bw*0.62);
  let s=`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Compensi mensili per portafoglio"><g class="grid">`;
  for(let v=0;v<=ymax+1;v+=step){const y=mt+ih-v/ymax*ih;s+=`<line x1="${ml}" x2="${W-mr}" y1="${y}" y2="${y}"/>`}
  s+=`</g>`+bandSvg(i=>ml+bw*i+1,bw-2,mt,ih)+`<g class="axis">`;
  for(let v=0;v<=ymax+1;v+=step){const y=mt+ih-v/ymax*ih;s+=`<text x="${ml-8}" y="${y+4}" text-anchor="end">${v>=1000?(v/1000).toLocaleString("it-IT")+"k":v}</text>`}
  M.forEach((m,i)=>{if(NM<=12||i%2===0||i===NM-1)s+=`<text x="${ml+bw*i+bw/2}" y="${H-10}" text-anchor="middle">${lab(m)}</text>`});
  s+=`</g>`;
  M.forEach((m,i)=>{let y0=mt+ih;const x=ml+bw*i+(bw-bar)/2;const segs=ps.map(p=>[p,Math.max(0,DATA.mon[p][i])]).filter(a=>a[1]>0);
    segs.forEach(([p,v],j)=>{const h=v/ymax*ih;const top=j===segs.length-1;const y=y0-h;const c=PORTS.find(q=>q[0]===p)[1];
      const hh=Math.max(0,h-(j>0?2:0));
      s+= top?`<path d="M${x},${y0-(j>0?2:0)} V${y+4} q0,-4 4,-4 h${bar-8} q4,0 4,4 V${y0-(j>0?2:0)} Z" fill="${css(c)}"/>`:`<rect x="${x}" y="${y}" width="${bar}" height="${hh}" fill="${css(c)}"/>`;
      y0=y;});
    s+=`<rect class="hit" data-i="${i}" x="${ml+bw*i}" y="${mt}" width="${bw}" height="${ih}" fill="transparent"/>`});
  const li=NM-1, ly=mt+ih-tot[li]/ymax*ih;
  s+=`<text x="${ml+bw*li+bw/2}" y="${ly-6}" text-anchor="middle" style="fill:var(--fg);font:600 11.5px var(--f-mono)">${nf(tot[li]/1000)}k</text>`;
  s+=`</svg>`; el.innerHTML=s;
  el.querySelectorAll(".hit").forEach(r=>{r.addEventListener("mousemove",e=>{const i=+r.dataset.i;const b=el.getBoundingClientRect();
    tipAt(el,e.clientX-b.left,e.clientY-b.top,`<b>${labL(M[i])}</b>`+ps.filter(p=>DATA.mon[p][i]!==0).map(p=>`<div class="r"><span>${esc(PORTS.find(q=>q[0]===p)[2])}</span><span>${eur(DATA.mon[p][i])}</span></div>`).join("")+(ps.length>1?`<div class="r" style="border-top:1px solid;margin-top:4px;padding-top:4px"><span>Totale</span><span>${eur(tot[i])}</span></div>`:""))});
    r.addEventListener("mouseleave",()=>hideTip(el))});
  document.getElementById("lg1").innerHTML=ps.map(p=>{const q=PORTS.find(x=>x[0]===p);return `<span><i class="sw" style="background:${css(q[1])}"></i>${esc(q[2])}</span>`}).join("");
}

// ---- confronto mese su mese anno su anno
function renderYoY(){
  const el=document.getElementById("c5");const ys=[...new Set(M.map(m=>m.slice(0,4)))].sort();const yc=ys[ys.length-1],yp=String(+yc-1);
  const MN=["01","02","03","04","05","06","07","08","09","10","11","12"];
  const val=(y,mm)=>{const m=y+"-"+mm;return M.includes(m)?sumMon([m]):null};
  const cur=MN.map(mm=>val(yc,mm)),prev=MN.map(mm=>val(yp,mm));
  document.getElementById("h5").textContent=`Fatturato mese su mese: ${yc} contro ${yp}`;
  document.getElementById("lg5").innerHTML=`<span><i class="sw" style="background:var(--accent);height:3px;width:16px"></i>${yc}</span><span><i class="sw" style="background:var(--fg-3);height:3px;width:16px"></i>${yp}</span><span><i class="sw" style="background:none;border-top:2px dotted var(--fg-2);height:0;width:16px"></i>Media annua</span>`;
  const W=1000,H=290,ml=58,mr=70,mt=16,mb=30,iw=W-ml-mr,ih=H-mt-mb;
  const all=[...cur,...prev].filter(v=>v!=null);const step=niceStep(Math.max(...all,1)/4),ymax=Math.ceil(Math.max(...all,1)/step)*step;
  const dx=iw/11,X=i=>ml+i*dx,Y=v=>mt+ih-Math.max(0,v)/ymax*ih;
  let s=`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Fatturato mensile ${yc} contro ${yp}"><g class="grid">`;
  for(let v=0;v<=ymax+1;v+=step)s+=`<line x1="${ml}" x2="${W-mr}" y1="${Y(v)}" y2="${Y(v)}"/>`;
  s+=`</g><g class="axis">`;for(let v=0;v<=ymax+1;v+=step)s+=`<text x="${ml-8}" y="${Y(v)+4}" text-anchor="end">${v>=1000?(v/1000).toLocaleString("it-IT")+"k":v}</text>`;
  MN.forEach((mm,i)=>s+=`<text x="${X(i)}" y="${H-8}" text-anchor="middle">${MI[mm]}</text>`);s+=`</g>`;
  // area tra le linee per i mesi con entrambi i valori
  MN.forEach((mm,i)=>{if(i<11&&cur[i]!=null&&cur[i+1]!=null&&prev[i]!=null&&prev[i+1]!=null){const up=cur[i]+cur[i+1]>=prev[i]+prev[i+1];s+=`<path d="M${X(i)},${Y(cur[i])} L${X(i+1)},${Y(cur[i+1])} L${X(i+1)},${Y(prev[i+1])} L${X(i)},${Y(prev[i])} Z" fill="${up?"var(--good)":"var(--bad)"}" opacity=".08"/>`}});
  const line=(v,c,w,dash)=>{let d="",pen=false;v.forEach((y,i)=>{if(y==null){pen=false;return}d+=(pen?"L":"M")+X(i).toFixed(1)+","+Y(y).toFixed(1)+" ";pen=true});return `<path d="${d}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linejoin="round" stroke-linecap="round" ${dash?'stroke-dasharray="5 4"':""}/>`};
  s+=line(prev,"var(--fg-3)",2,true)+line(cur,"var(--accent)",2.8,false);
  // media annua: anno prima su tutti i suoi mesi, anno in corso sui mesi con dati
  const avgOf=v=>{const x=v.filter(y=>y!=null);return x.length?x.reduce((p,q)=>p+q,0)/x.length:null};
  const aC=avgOf(cur),aP=avgOf(prev),nC=cur.filter(v=>v!=null).length,nP=prev.filter(v=>v!=null).length;
  const avgs=[];if(aP!=null)avgs.push([aP,"var(--fg-3)",`Media ${yp}: ${eur(aP)}`]);if(aC!=null)avgs.push([aC,"var(--accent)",`Media ${yc}: ${eur(aC)}`]);
  let ly=avgs.map(a=>Y(a[0]));if(ly.length===2&&Math.abs(ly[0]-ly[1])<15){if(ly[0]<ly[1])ly[1]=ly[0]+15;else ly[0]=ly[1]+15}
  avgs.forEach(([v,c,t],k)=>{s+=`<line x1="${ml}" x2="${W-mr}" y1="${Y(v)}" y2="${Y(v)}" stroke="${c}" stroke-width="1.4" stroke-dasharray="2 4" opacity=".9"/><text x="${ml+6}" y="${ly[k]-5}" style="fill:${c};font:600 11px var(--f-mono);paint-order:stroke;stroke:var(--surface);stroke-width:3px">${t}</text>`});
  prev.forEach((y,i)=>{if(y!=null)s+=`<circle cx="${X(i)}" cy="${Y(y)}" r="3" fill="var(--surface)" stroke="var(--fg-3)" stroke-width="1.5"/>`});
  cur.forEach((y,i)=>{if(y!=null)s+=`<circle cx="${X(i)}" cy="${Y(y)}" r="3.5" fill="var(--accent)" stroke="var(--surface)" stroke-width="1.5"/>`});
  const li=cur.map((v,i)=>v!=null?i:-1).filter(i=>i>=0).pop();const pl=prev.map((v,i)=>v!=null?i:-1).filter(i=>i>=0).pop();
  const lab=[];if(li!=null)lab.push([X(li)+8,Y(cur[li]),yc,"var(--accent)"]);if(pl!=null)lab.push([X(pl)+8,Y(prev[pl]),yp,"var(--fg-3)"]);
  if(lab.length===2&&Math.abs(lab[0][1]-lab[1][1])<14){if(lab[0][1]<lab[1][1])lab[1][1]=lab[0][1]+14;else lab[0][1]=lab[1][1]+14}
  lab.forEach(([x,y,t,c])=>s+=`<text x="${x}" y="${y+4}" style="fill:${c};font:600 11.5px var(--f-mono)">${t}</text>`);
  s+=`<line class="xh" y1="${mt}" y2="${mt+ih}" stroke="var(--fg-3)" stroke-dasharray="3 3" visibility="hidden"/><rect class="hz" x="${ml-dx/2}" y="${mt}" width="${iw+dx}" height="${ih}" fill="transparent"/></svg>`;
  el.innerHTML=s;const hz=el.querySelector(".hz"),xh=el.querySelector(".xh");
  hz.addEventListener("mousemove",e=>{const b=el.getBoundingClientRect(),sx=(e.clientX-b.left)*W/b.width;const i=Math.max(0,Math.min(11,Math.round((sx-ml)/dx)));xh.setAttribute("x1",X(i));xh.setAttribute("x2",X(i));xh.setAttribute("visibility","visible");
    const c=cur[i],p=prev[i];let t=`<b>${MI[MN[i]]}</b><div class="r"><span>${yc}</span><span>${c==null?"—":eur(c)}</span></div><div class="r"><span>${yp}</span><span>${p==null?"—":eur(p)}</span></div>`;
    if(c!=null&&p!=null)t+=`<div class="r" style="border-top:1px solid;margin-top:4px;padding-top:4px"><span>Differenza</span><span>${c-p>=0?"+":"−"}${eur(Math.abs(c-p)).replace("€ ","€ ")} (${p>0?pct(c/p-1):"—"})</span></div>`;
    tipAt(el,X(i)*b.width/W,e.clientY-b.top,t)});
  hz.addEventListener("mouseleave",()=>{xh.setAttribute("visibility","hidden");hideTip(el)});
  // tabella
  const n=cur.filter(v=>v!=null).length,cm=MN.filter((mm,i)=>cur[i]!=null);
  const sc=cur.reduce((a,v)=>a+(v||0),0),sp=MN.reduce((a,mm,i)=>a+(cur[i]!=null&&prev[i]!=null?prev[i]:0),0);
  let tb=`<thead><tr><th></th>${MN.map(mm=>`<th>${MI[mm]}</th>`).join("")}<th>Gen–${MI[cm[cm.length-1]]}</th><th>Media mese</th></tr></thead><tbody>`;
  const cell=v=>v==null?"<td class='n seg'>—</td>":`<td class="n">${nf(v)}</td>`;
  tb+=`<tr><td><b>${yc}</b></td>${cur.map(cell).join("")}<td class="n"><b>${nf(sc)}</b></td><td class="n"><b>${nf(n?sc/n:0)}</b></td></tr>`;
  tb+=`<tr><td>${yp}</td>${prev.map(cell).join("")}<td class="n">${nf(sp)}</td><td class="n">${nf(n?sp/n:0)}</td></tr>`;
  tb+=`<tr><td>Diff. €</td>${MN.map((mm,i)=>cur[i]!=null&&prev[i]!=null?`<td class="n ${cur[i]>=prev[i]?"up":"down"}">${cur[i]-prev[i]>=0?"+":""}${nf(cur[i]-prev[i])}</td>`:"<td class='n seg'>—</td>").join("")}<td class="n ${sc>=sp?"up":"down"}">${sc-sp>=0?"+":""}${nf(sc-sp)}</td><td class="n ${sc>=sp?"up":"down"}">${sc-sp>=0?"+":""}${nf(n?(sc-sp)/n:0)}</td></tr>`;
  tb+=`<tr><td>Diff. %</td>${MN.map((mm,i)=>cur[i]!=null&&prev[i]>0?`<td class="n">${dv(cur[i],prev[i])}</td>`:"<td class='n seg'>—</td>").join("")}<td class="n">${dv(sc,sp)}</td><td class="n">${dv(sc,sp)}</td></tr></tbody>`;
  const raOf=(y,mm)=>{const m=y+"-"+mm;if(!M.includes(m))return null;if(PF==="Tutti"&&DATA.ra&&DATA.ra[m]!=null)return DATA.ra[m];return Math.round(sumMon([m])*0.115*100)/100};
  const rc=MN.map((mm,i)=>cur[i]!=null?raOf(yc,mm):null),rp=MN.map((mm,i)=>prev[i]!=null?raOf(yp,mm):null);
  const src=rc.reduce((a,v)=>a+(v||0),0),srp=MN.reduce((a,mm,i)=>a+(cur[i]!=null&&rp[i]!=null?rp[i]:0),0);
  tb=tb.replace(/<\/tbody>$/,"");
  tb+=`<tr><td colspan="${MN.length+3}" style="padding-top:14px;text-align:left"><b>Ritenuta d'acconto</b> <span class="seg">(23% sul 50% dell'imponibile, da detrarre in fattura)</span></td></tr>`;
  tb+=`<tr><td><b>RA ${yc}</b></td>${rc.map(cell).join("")}<td class="n"><b>${nf(src)}</b></td><td class="n"><b>${nf(n?src/n:0)}</b></td></tr>`;
  tb+=`<tr><td>RA ${yp}</td>${rp.map(cell).join("")}<td class="n">${nf(srp)}</td><td class="n">${nf(n?srp/n:0)}</td></tr>`;
  tb+=`<tr><td>Netto ${yc}</td>${MN.map((mm,i)=>cell(cur[i]!=null?cur[i]-(rc[i]||0):null)).join("")}<td class="n">${nf(sc-src)}</td><td class="n">${nf(n?(sc-src)/n:0)}</td></tr>`;
  // peso Lazio / Sicilia sul fatturato delle due regioni (bonus e non attribuiti esclusi)
  const regV=(p,y,mm)=>{const m=y+"-"+mm;return M.includes(m)?DATA.mon[p][idx(m)]:null};
  const pcell=v=>v==null?"<td class='n seg'>—</td>":`<td class="n">${Math.round(v*100)}%</td>`;
  if(REGS.length>1){
    tb+=`<tr><td colspan="${MN.length+3}" style="padding-top:14px;text-align:left"><b>${REGS.map(esc).join(" e ")}</b> <span class="seg">(valore e peso % sul fatturato dei portafogli insieme, bonus esclusi, sempre per tutta la rete)</span></td></tr>`;
    [yc,yp].forEach(y=>{
      const on=MN.map((mm,i)=>y===yc?cur[i]!=null:(cur[i]!=null&&prev[i]!=null)),nn=on.filter(Boolean).length;
      const vals=REGS.map(p=>MN.map(mm=>regV(p,y,mm))),sums=vals.map(v=>v.reduce((a,x,i)=>a+(on[i]&&x!=null?x:0),0)),tt=sums.reduce((a,x)=>a+x,0);
      const all=MN.map((mm,i)=>vals.some(v=>v[i]!=null)?vals.reduce((a,v)=>a+(v[i]||0),0):null);
      const b=y===yc?["<b>","</b>"]:["",""];
      REGS.forEach((p,k)=>{
        tb+=`<tr><td>${b[0]}${esc(p)} ${y}${b[1]}</td>${vals[k].map(cell).join("")}<td class="n">${b[0]}${nf(sums[k])}${b[1]}</td><td class="n">${nf(nn?sums[k]/nn:0)}</td></tr>`;
        tb+=`<tr><td class="seg">peso ${esc(p)}</td>${vals[k].map((v,i)=>pcell(v!=null&&all[i]>0?v/all[i]:null)).join("")}${pcell(tt>0?sums[k]/tt:null)}${pcell(tt>0?sums[k]/tt:null)}</tr>`;
      });
    });
  }
  tb+=`</tbody>`;
  document.getElementById("t5").innerHTML=tb;
}
// ---- product table
function sgs(){return PER==="Tutti"?["Consumer","Business"]:[PER]}
function prodVal(pr,sg,ms){let pz=0,e=0;ports().forEach(p=>{const o=DATA.ps[p]&&DATA.ps[p][pr]&&DATA.ps[p][pr][sg];if(o)ms.forEach(m=>{if(o[m]){pz+=o[m][0];e+=o[m][1]}})});return [pz,e]}
function renderProd(){
  const pv=(pr,ms)=>sgs().reduce((a,sg)=>{const v=prodVal(pr,sg,ms);return [a[0]+v[0],a[1]+v[1]]},[0,0]);
  let TA=[0,0],TB=[0,0];
  let t=`<thead><tr><th>Prodotto</th><th>Pezzi A</th><th>Pezzi B</th><th>Δ pezzi</th><th>€ A</th><th>€ B</th><th>Δ €</th></tr></thead><tbody>`;
  PRODS.forEach(([pr,c])=>{const a=pv(pr,H26),b=pv(pr,H25);TA=[TA[0]+a[0],TA[1]+a[1]];TB=[TB[0]+b[0],TB[1]+b[1]];
    t+=`<tr><td><span class="pname"><i class="sw" style="background:${css(c)}"></i>${pr==="Mobile"?"Mobile (SIM)":pr}</span></td><td class="n">${nf(a[0])}</td><td class="n">${nf(b[0])}</td><td class="n">${dv(a[0],b[0])}</td><td class="n">${eur(a[1])}</td><td class="n">${eur(b[1])}</td><td class="n">${dv(a[1],b[1])}</td></tr>`});
  t+=`<tr class="tot"><td>Totale</td><td class="n"></td><td class="n"></td><td class="n"></td><td class="n">${eur(TA[1])}</td><td class="n">${eur(TB[1])}</td><td class="n">${dv(TA[1],TB[1])}</td></tr></tbody>`;
  document.getElementById("pt").innerHTML=t;
}
function renderLines(){
  const el=document.getElementById("c2"),W=600,H=250,ml=36,mr=64,mt=12,mb=28,iw=W-ml-mr,ih=H-mt-mb;
  const ser=PRODS.slice(1,4).map(([pr,c])=>[pr,c,M.map(m=>prodVal(pr,"Consumer",[m])[0]+prodVal(pr,"Business",[m])[0])]);
  const step=niceStep(Math.max(...ser.flatMap(s=>s[2]),4)/4),ymax=Math.ceil(Math.max(...ser.flatMap(s=>s[2]),4)/step)*step,dx=iw/Math.max(1,NM-1);
  const X=i=>ml+i*dx,Y=v=>mt+ih-Math.max(0,v)/ymax*ih;
  let s=`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Pezzi mensili Energia, Gas, ADSL/Fibra"><g class="grid">`;
  for(let v=0;v<=ymax+.1;v+=step)s+=`<line x1="${ml}" x2="${W-mr}" y1="${Y(v)}" y2="${Y(v)}"/>`;
  s+=`</g><g class="axis">`;for(let v=0;v<=ymax+.1;v+=step)s+=`<text x="${ml-6}" y="${Y(v)+4}" text-anchor="end">${nf(v)}</text>`;
  M.forEach((m,i)=>{if(i%3===0||i===NM-1)s+=`<text x="${X(i)}" y="${H-8}" text-anchor="middle">${lab(m)}</text>`});s+=`</g>`;
  const ends=ser.map(([pr,c,v])=>({pr,c,y:Y(v[NM-1]),v:v[NM-1]})).sort((a,b)=>a.y-b.y);for(let i=1;i<ends.length;i++)if(ends[i].y-ends[i-1].y<14)ends[i].y=ends[i-1].y+14;
  ser.forEach(([pr,c,v])=>{s+=`<path d="${v.map((y,i)=>(i?"L":"M")+X(i).toFixed(1)+","+Y(y).toFixed(1)).join(" ")}" fill="none" stroke="${css(c)}" stroke-width="2" stroke-linejoin="round"/><circle cx="${X(NM-1)}" cy="${Y(v[NM-1])}" r="4" fill="${css(c)}" stroke="var(--surface)" stroke-width="2"/>`});
  ends.forEach(e=>{s+=`<text x="${W-mr+8}" y="${e.y+4}" style="fill:var(--fg-2);font:11px var(--f-body)">${e.pr.replace("ADSL/Fibra","Fibra")} ${e.v}</text>`});
  s+=`<line id="xh" y1="${mt}" y2="${mt+ih}" stroke="var(--fg-3)" stroke-dasharray="3 3" visibility="hidden"/><rect id="hz" x="${ml}" y="${mt}" width="${iw}" height="${ih}" fill="transparent"/></svg>`;
  el.innerHTML=s;const hz=el.querySelector("#hz"),xh=el.querySelector("#xh");
  hz.addEventListener("mousemove",e=>{const b=el.getBoundingClientRect(),sx=(e.clientX-b.left)*W/b.width;const i=Math.max(0,Math.min(NM-1,Math.round((sx-ml)/dx)));xh.setAttribute("x1",X(i));xh.setAttribute("x2",X(i));xh.setAttribute("visibility","visible");
    tipAt(el,X(i)*b.width/W,e.clientY-b.top,`<b>${labL(M[i])}</b>`+ser.map(([pr,c,v])=>`<div class="r"><span><i class="sw" style="background:${css(c)}"></i> ${pr}</span><span>${v[i]} pz</span></div>`).join(""))});
  hz.addEventListener("mouseleave",()=>{xh.setAttribute("visibility","hidden");hideTip(el)});
  document.getElementById("lg2").innerHTML=ser.map(([pr,c])=>`<span><i class="sw" style="background:${css(c)}"></i>${pr}</span>`).join("");
  const sum=(s,ms)=>ms.reduce((a,m)=>a+s[2][idx(m)],0);
  const g=ser.find(s=>s[0]==="Gas"),en=ser.find(s=>s[0]==="Energia");
  const mob=M.map(m=>prodVal("Mobile","Consumer",[m])[1]+prodVal("Mobile","Business",[m])[1]),all=M.map(m=>PRODS.reduce((a,[pr])=>a+prodVal(pr,"Consumer",[m])[1]+prodVal(pr,"Business",[m])[1],0));
  const sh=all.reduce((a,b)=>a+b,0)?mob.reduce((a,b)=>a+b,0)/all.reduce((a,b)=>a+b,0):0;
  document.getElementById("notes").innerHTML=[
    `Mobile vale il ${Math.round(sh*100)}% dei compensi del periodo: è il motore del portafoglio.`,
    `Gas: ${sum(g,H26)} pezzi nel periodo A (${perLab(H26)}) contro ${sum(g,H25)} nel periodo B (${perLab(H25)}).`,
    `Energia: ${sum(en,H26)} pezzi nel periodo A contro ${sum(en,H25)} nel periodo B.`].map(t=>`<li>${t}</li>`).join("");
}

// ---- negozi vs Effepi
function negMon(){const ds=dealersIn();return M.map((m,i)=>ds.reduce((a,d)=>a+d.ng[i],0))}
function renderNeg(){
  const ng=negMon(),ef=M.map((m,i)=>sumMon([m])-(PF==="Tutti"?DATA.mon[BON][i]:0));
  const s=(arr,ms)=>ms.reduce((a,m)=>a+arr[idx(m)],0);
  const n26=s(ng,H26),e26=s(ef,H26),nt=s(ng,M),et=s(ef,M),n25=s(ng,H25);
  const q=et/(nt+et),q26=e26/(n26+e26);const v=n25?n26/n25-1:0;
  const e25=s(ef,H25);
  const k=[[`Ai negozi · A ${perLab(H26)}`,eur(n26),`${dv(n26,n25)} rispetto a B (${eur(n25)})`],
    [`A Effepi · A ${perLab(H26)}`,eur(e26),`media ${eur(e26/Math.max(1,H26.length))} al mese · ${dv(e26,e25)} rispetto a B (${eur(e25)})`],
    [`Ai negozi in ${NM} mesi`,eur(nt),`a Effepi ${eur(et)} sugli stessi negozi`],
    ["Quota Effepi",(n26+e26?Math.round(q26*100):0)+"%",`nel periodo A · ${Math.round(q*100)}% su tutti i ${NM} mesi`]];
  document.getElementById("kpis2").innerHTML=k.map(([l,v,d])=>`<div class="kpi"><div class="eyebrow">${l}</div><div class="v">${v}</div><div class="d">${d}</div></div>`).join("");
  document.getElementById("lg4").innerHTML=`<span><i class="sw" style="background:var(--c-neg)"></i>Pagato ai negozi</span><span><i class="sw" style="background:var(--c-eff)"></i>Pagato a Effepi</span>`;
  const el=document.getElementById("c4"),W=1000,H=280,ml=58,mr=10,mt=14,mb=30,iw=W-ml-mr,ih=H-mt-mb;
  const tot=M.map((m,i)=>Math.max(0,ng[i])+Math.max(0,ef[i]));const step=niceStep(Math.max(...tot,1)/4),ymax=Math.ceil(Math.max(...tot,1)/step)*step;
  const bw=iw/NM,bar=Math.min(38,bw*.62);
  let sv=`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Compensi mensili negozi ed Effepi"><g class="grid">`;
  for(let y=0;y<=ymax+1;y+=step){const yy=mt+ih-y/ymax*ih;sv+=`<line x1="${ml}" x2="${W-mr}" y1="${yy}" y2="${yy}"/>`}
  sv+=`</g>`+bandSvg(i=>ml+bw*i+1,bw-2,mt,ih)+`<g class="axis">`;for(let y=0;y<=ymax+1;y+=step){const yy=mt+ih-y/ymax*ih;sv+=`<text x="${ml-8}" y="${yy+4}" text-anchor="end">${y>=1000?(y/1000).toLocaleString("it-IT")+"k":y}</text>`}
  M.forEach((m,i)=>{if(i%2===0||i===NM-1)sv+=`<text x="${ml+bw*i+bw/2}" y="${H-10}" text-anchor="middle">${lab(m)}</text>`});sv+=`</g>`;
  M.forEach((m,i)=>{const x=ml+bw*i+(bw-bar)/2,y0=mt+ih,hn=Math.max(0,ng[i])/ymax*ih,he=Math.max(0,ef[i])/ymax*ih;
    sv+=`<rect x="${x}" y="${y0-hn}" width="${bar}" height="${hn}" fill="var(--c-neg)"/>`;
    if(he>0)sv+=`<path d="M${x},${y0-hn-2} V${y0-hn-he+4} q0,-4 4,-4 h${bar-8} q4,0 4,4 V${y0-hn-2} Z" fill="var(--c-eff)"/>`;
    sv+=`<rect class="hit" data-i="${i}" x="${ml+bw*i}" y="${mt}" width="${bw}" height="${ih}" fill="transparent"/>`});
  sv+=`</svg>`;el.innerHTML=sv;
  el.querySelectorAll(".hit").forEach(r=>{r.addEventListener("mousemove",e=>{const i=+r.dataset.i,b=el.getBoundingClientRect();const t=ng[i]+ef[i];
    tipAt(el,e.clientX-b.left,e.clientY-b.top,`<b>${labL(M[i])}</b><div class="r"><span>Negozi</span><span>${eur(ng[i])}</span></div><div class="r"><span>Effepi</span><span>${eur(ef[i])}</span></div><div class="r" style="border-top:1px solid;margin-top:4px;padding-top:4px"><span>Totale Optima</span><span>${eur(t)}</span></div><div class="r"><span>Quota Effepi</span><span>${t?Math.round(ef[i]/t*100):0}%</span></div>`)});r.addEventListener("mouseleave",()=>hideTip(el))});
  let tb=`<thead><tr><th>Prodotto</th><th>Contratti</th><th>Al negozio</th><th>A Effepi</th><th>Quota Effepi</th></tr></thead><tbody>`;
  PRODS.forEach(([p,c])=>{const o=DATA.cmp[p];if(!o)return;tb+=`<tr><td><span class="pname"><i class="sw" style="background:${css(c)}"></i>${p==="Mobile"?"Mobile (SIM)":p}</span></td><td class="n">${nf(o[0])}</td><td class="n">€ ${(o[1]/o[0]).toLocaleString("it-IT",{maximumFractionDigits:1})}</td><td class="n">€ ${(o[2]/o[0]).toLocaleString("it-IT",{maximumFractionDigits:1})}</td><td class="n">${Math.round(o[2]/(o[1]+o[2])*100)}%</td></tr>`});
  document.getElementById("cmpBox").hidden=!Object.keys(DATA.cmp).length;
  document.getElementById("cmpT").innerHTML=tb+`</tbody>`;
}
// ---- dealer table
const ST={"In crescita":"crescita","Stabile":"stabile","Ripartito":"ripartito","In calo":"calo","Fermo":"fermo","Mai prodotto":"mai","Nuovo – in avvio":"nuovo","Nuovo – non ancora partito":"nuovo"};
const fs=document.getElementById("fs");
function fillStates(){const opts=["Tutti",...Object.keys(ST)];fs.innerHTML=opts.map(o=>`<option ${o===FS?"selected":""}>${o}</option>`).join("")}
fs.onchange=()=>{FS=fs.value;renderDealers()};
document.getElementById("q").oninput=e=>{Q=e.target.value.toLowerCase();renderDealers()};
function spark(m){const w=110,h=24,mx=Math.max(...m,1);const pts=m.map((v,i)=>`${(i*(w-4)/Math.max(1,m.length-1)+2).toFixed(1)},${(h-2-Math.max(0,v)/mx*(h-6)).toFixed(1)}`);const last=pts[pts.length-1].split(",");
  return `<svg width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" aria-hidden="true"><polyline points="${pts.join(" ")}" fill="none" stroke="var(--accent)" stroke-width="1.5"/><circle cx="${last[0]}" cy="${last[1]}" r="2.5" fill="var(--accent)"/></svg>`}
function mixBar(d){const t=PRODS.slice(0,4).map(([pr,c])=>[c,(d.pr[pr+"|Consumer"]?.[1]||0)+(d.pr[pr+"|Business"]?.[1]||0)]);const s=t.reduce((a,b)=>a+Math.max(0,b[1]),0);if(!s)return '<span class="seg">—</span>';
  return `<div class="mix" title="${t.map((x,i)=>PRODS[i][0]+": "+Math.round(Math.max(0,x[1])/s*100)+"%").join(" · ")}">${t.filter(x=>x[1]>0).map(([c,v])=>`<i style="width:${v/s*100}%;background:${css(c)}"></i>`).join("")}</div>`}
function cols(){return [["n","Dealer",0],["st","Stato",0],["m",`Andamento ${NM} mesi`,0],["ea","Effepi A",1],["eb","Effepi B",1],["ev","Δ Effepi",1],["na","Negozio A",1],["nb","Negozio B",1],["nv","Δ Negozio",1],["qe","Quota Effepi A",1],["l3",`${lab(L3[0])}–${lab(L3[2])}`,1],["var","vs 3 mesi prec.",1],["mix","Mix €",0],["az","Azione proposta",0]]}
function rows(){return dealersIn().filter(d=>(FS==="Tutti"||d.st===FS)&&(!Q||(d.n+" "+(d.com||"")).toLowerCase().includes(Q))).map(d=>{const g=d.ng,S=(v,ms)=>ms.reduce((a,m)=>a+v[idx(m)],0),ea=S(d.m,H26),eb=S(d.m,H25),na=S(g,H26),nb=S(g,H25);return {...d,var:d.p3>0?d.l3/d.p3-1:(d.l3>0?9:-9),ea,eb,na,nb,ev:dvn(ea,eb),nv:dvn(na,nb),qe:(ea+na)>0?ea/(ea+na):-1}})}
function renderDealers(){
  const COLS=cols();const r=rows();const k=SORT.k;r.sort((a,b)=>{const x=a[k],y=b[k];return (typeof x==="string"?x.localeCompare(String(y)):(x-y))*SORT.dir});
  document.getElementById("cnt").textContent=`${r.length} dealer`;
  let h=`<thead><tr>${COLS.map(([k,l,s])=>`<th ${s?`data-k="${k}" tabindex="0"`:k==="n"||k==="st"?`data-k="${k}" tabindex="0"`:""} ${SORT.k===k?`aria-sort="${SORT.dir>0?"ascending":"descending"}"`:""} style="${k==="az"||k==="n"?"text-align:left":""}">${l}</th>`).join("")}</tr></thead><tbody>`;
  r.forEach((d,i)=>{const loc=d.com?`${d.com}${d.prov?" ("+d.prov+")":""}`:(d.p===UNA?"Regione da attribuire":d.ex?`${d.reg||"Senza regione"} · non più in cruscotto`:"");
    const vv=d.p3>0?`<span class="${d.var>=0?"up":"down"}">${pct(d.var)}</span>`:(d.l3>0?'<span class="seg">nuovo</span>':'<span class="seg">—</span>');
    h+=`<tr class="row" data-id="${d.id}" tabindex="0" aria-expanded="${OPEN===d.id}"><td><div class="dname" title="${esc(d.n)}">${esc(d.n)}</div><div class="dloc">${esc(loc)}${PF==="Tutti"&&d.p!==UNA?" · portafoglio "+esc(d.p):""}</div></td>
    <td><span class="pill st-${ST[d.st]}">${d.st}</span></td><td>${spark(d.m)}</td><td class="n">${eur(d.ea)}</td><td class="n">${eur(d.eb)}</td><td class="n">${dv(d.ea,d.eb)}</td><td class="n">${eur(d.na)}</td><td class="n">${eur(d.nb)}</td><td class="n">${dv(d.na,d.nb)}</td><td class="n">${d.qe>=0?Math.round(d.qe*100)+"%":"—"}</td><td class="n">${eur(d.l3)}</td><td class="n">${vv}</td><td>${mixBar(d)}</td><td class="az">${esc(d.az)}</td></tr>`;
    if(OPEN===d.id)h+=`<tr class="detail"><td colspan="${COLS.length}">${detail(d)}</td></tr>`});
  if(!r.length)h+=`<tr><td colspan="${COLS.length}" style="text-align:left;color:var(--fg-3)">Nessun dealer con questi filtri.</td></tr>`;
  document.getElementById("dt").innerHTML=h+"</tbody>";
  fitDbox();
  if(OPEN){const od=r.find(x=>x.id===OPEN);if(od)bindDTrend(od)}
  document.querySelectorAll("#dt th[data-k]").forEach(th=>{const go=()=>{const k=th.dataset.k;SORT=SORT.k===k?{k,dir:-SORT.dir}:{k,dir:(k==="n"||k==="st")?1:-1};renderDealers()};th.onclick=go;th.onkeydown=e=>{if(e.key==="Enter")go()}});
  document.querySelectorAll("#dt tr.row").forEach(tr=>{const go=()=>{const n=+tr.dataset.id;OPEN=OPEN===n?null:n;renderDealers()};tr.onclick=go;tr.onkeydown=e=>{if(e.key==="Enter")go()}});
}
function detail(d){
  const gg=d.ng;const mm=M.map((m,i)=>`<tr><td>${lab(m)}</td><td class="n">${eur(d.m[i])}</td><td class="n">${eur(gg[i])}</td></tr>`);
  const half=Math.ceil(NM/2);
  const tm=`<table class="mini"><thead><tr><th>Mese</th><th>Effepi</th><th>Negozio</th><th>Mese</th><th>Effepi</th><th>Negozio</th></tr></thead><tbody>${mm.slice(0,half).map((r,i)=>r.replace("</tr>","")+(mm[half+i]?mm[half+i].replace("<tr>",""):"<td></td><td></td><td></td></tr>")).join("")}</tbody></table>`;
  const pr=`<table class="mini"><thead><tr><th>Prodotto</th><th>Cons. pz</th><th>Cons. €</th><th>Bus. pz</th><th>Bus. €</th></tr></thead><tbody>${PRODS.map(([p])=>{const a=d.pr[p+"|Consumer"]||[0,0],b=d.pr[p+"|Business"]||[0,0];return (a[0]||b[0]||a[1]||b[1])?`<tr><td>${p}</td><td class="n">${nf(a[0])}</td><td class="n">${eur(a[1])}</td><td class="n">${nf(b[0])}</td><td class="n">${eur(b[1])}</td></tr>`:""}).join("")||'<tr><td colspan="5">Nessuna produzione</td></tr>'}</tbody></table>`;
  const kv=[["Portafoglio",d.p],["Agente",d.ag||"—"],["Regione",d.reg||"—"],["Codificato il",d.cod?d.cod.split("-").reverse().join("/"):"—"],["Mesi con compensi",`${d.ma} su ${NM}`],["Ultimo mese",d.ult?labL(d.ult):"mai"],[`Effepi (${NM} mesi)`,eur(d.tot)],[`Pagato al negozio (${NM} mesi)`,eur(gg.reduce((a,b)=>a+b,0))],["Storni",d.sto],["Referente",d.ref||"—"],["Cellulare",d.cel||"—"]].concat(d.nota?[["Nota interna",d.nota]]:[]);
  return `<div class="dbox">`+dTrend(d)+`<div class="dgrid"><div><h3>Prodotti e segmenti (${NM} mesi)</h3><div class="tbl-wrap">${pr}</div></div><div><h3>Compensi mese per mese</h3>${tm}</div><div><h3>Anagrafica</h3><dl class="kv">${kv.map(([a,b])=>`<dt>${a}</dt><dd>${esc(b)}</dd>`).join("")}</dl></div></div></div>`;
}

let MIS="pz";
const LINES=[["Energy",["Energia","Gas"],"--p-energia"],["ADSL/Fibra",["ADSL/Fibra"],"--p-fibra"],["SIM Mobile",["Mobile"],"--p-mobile"]];
function lineVal(p,prs,m){let pz=0,e=0;prs.forEach(pr=>["Consumer","Business"].forEach(sg=>{const o=DATA.ps[p]&&DATA.ps[p][pr]&&DATA.ps[p][pr][sg];if(o&&o[m]){pz+=o[m][0];e+=o[m][1]}}));return MIS==="pz"?pz:e}
(function(){const el=document.getElementById("mis");[["pz","Pezzi"],["eur","Compensi €"]].forEach(([k,l])=>{const b=document.createElement("button");b.className="chip";b.textContent=l;b.setAttribute("aria-pressed",k===MIS);b.onclick=()=>{MIS=k;[...el.children].forEach(x=>x.setAttribute("aria-pressed",x===b));renderTrend()};el.appendChild(b)})})();
function renderTrend(){
  const ps=ports().filter(p=>p!==BON), multi=ps.length>1;
  const fmt=v=>MIS==="pz"?nf(v)+" pz":eur(v);
  document.getElementById("lg3").innerHTML=(multi?`<span><i class="sw" style="background:var(--fg)"></i>Totale</span>`:"")+ps.map(p=>{const q=PORTS.find(x=>x[0]===p);return `<span><i class="sw" style="background:${css(q[1])}"></i>${esc(q[2])}</span>`}).join("");
  const box=document.getElementById("tr3");box.innerHTML="";
  LINES.forEach(([name,prs,col])=>{
    const ser=ps.map(p=>[PORTS.find(q=>q[0]===p),M.map(m=>lineVal(p,prs,m))]);
    const tot=M.map((m,i)=>ser.reduce((a,s)=>a+s[1][i],0));
    const t26=H26.reduce((a,m)=>a+tot[idx(m)],0),t25=H25.reduce((a,m)=>a+tot[idx(m)],0);
    const cell=document.createElement("div");cell.className="cell";
    cell.innerHTML=`<h3><i class="sw" style="background:${css(col)}"></i>${name}</h3><div class="big">A: ${fmt(t26)} · B: ${fmt(t25)} ${dv(t26,t25)}</div><div class="chart"></div>`;
    box.appendChild(cell);const el=cell.querySelector(".chart");
    const W=420,H=230,ml=44,mr=10,mt=10,mb=26,iw=W-ml-mr,ih=H-mt-mb;
    const all=(multi?tot:ser[0][1]);const mx=Math.max(...all,...ser.flatMap(s=>s[1]),MIS==="pz"?4:40);
    const step=niceStep(mx/4),ymax=Math.ceil(mx/step)*step,dx=iw/Math.max(1,NM-1);
    const mn=Math.min(0,...ser.flatMap(s=>s[1]));const ymin=mn<0?-step:0;
    const X=i=>ml+i*dx,Y=v=>mt+ih-(v-ymin)/(ymax-ymin)*ih;
    let s=`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Andamento ${name}">`+bandSvg(i=>X(i)-dx/2,dx,mt,ih)+`<g class="grid">`;
    for(let v=ymin;v<=ymax+.1;v+=step)s+=`<line x1="${ml}" x2="${W-mr}" y1="${Y(v)}" y2="${Y(v)}"/>`;
    s+=`</g><g class="axis">`;for(let v=ymin;v<=ymax+.1;v+=step)s+=`<text x="${ml-6}" y="${Y(v)+4}" text-anchor="end">${v>=1000?(v/1000).toLocaleString("it-IT")+"k":nf(v)}</text>`;
    M.forEach((m,i)=>{if((NM-1-i)%4===0)s+=`<text x="${X(i)}" y="${H-8}" text-anchor="middle">${lab(m)}</text>`});s+=`</g>`;
    const path=(v,c,w,d)=>`<path d="${v.map((y,i)=>(i?"L":"M")+X(i).toFixed(1)+","+Y(y).toFixed(1)).join(" ")}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linejoin="round" ${d?'stroke-dasharray="0"':""}/>`;
    ser.forEach(([q,v])=>{s+=path(v,css(q[1]),multi?1.6:2.2)});
    if(multi){s+=path(tot,"var(--fg)",2.4);s+=`<circle cx="${X(NM-1)}" cy="${Y(tot[NM-1])}" r="3.5" fill="var(--fg)" stroke="var(--surface)" stroke-width="2"/>`}
    else s+=`<circle cx="${X(NM-1)}" cy="${Y(ser[0][1][NM-1])}" r="3.5" fill="${css(ser[0][0][1])}" stroke="var(--surface)" stroke-width="2"/>`;
    s+=`<line class="xh" y1="${mt}" y2="${mt+ih}" stroke="var(--fg-3)" stroke-dasharray="3 3" visibility="hidden"/><rect class="hz" x="${ml}" y="${mt}" width="${iw}" height="${ih}" fill="transparent"/></svg>`;
    el.innerHTML=s;const hz=el.querySelector(".hz"),xh=el.querySelector(".xh");
    hz.addEventListener("mousemove",e=>{const b=el.getBoundingClientRect(),sx=(e.clientX-b.left)*W/b.width;const i=Math.max(0,Math.min(NM-1,Math.round((sx-ml)/dx)));xh.setAttribute("x1",X(i));xh.setAttribute("x2",X(i));xh.setAttribute("visibility","visible");
      let h=`<b>${name} · ${labL(M[i])}</b>`+ser.map(([q,v])=>`<div class="r"><span>${esc(q[2])}</span><span>${fmt(v[i])}</span></div>`).join("");
      if(multi)h+=`<div class="r" style="border-top:1px solid;margin-top:4px;padding-top:4px"><span>Totale</span><span>${fmt(tot[i])}</span></div>`;
      if(name==="Energy"){const lu=ps.reduce((a,p)=>a+lineVal(p,["Energia"],M[i]),0),ga=ps.reduce((a,p)=>a+lineVal(p,["Gas"],M[i]),0);h+=`<div class="r" style="opacity:.75"><span>di cui Luce / Gas</span><span>${MIS==="pz"?nf(lu)+" / "+nf(ga):eur(lu)+" / "+eur(ga)}</span></div>`}
      tipAt(el,X(i)*b.width/W,e.clientY-b.top,h)});
    hz.addEventListener("mouseleave",()=>{xh.setAttribute("visibility","hidden");hideTip(el)});
  });
}

// ---- andamento per singolo negozio
let DMIS="pz";
const DL=[["Energy",["L","G"],"--p-energia"],["ADSL/Fibra",["A"],"--p-fibra"],["SIM Mobile",["S"],"--p-mobile"]];
function dSer(d,ks,mis){const t=d.td,j=(mis||DMIS)==="pz"?0:1;return M.map((m,i)=>t?ks.reduce((a,k)=>a+t[k][i][j],0):0)}
function dTrend(d){
  const fmt=v=>DMIS==="pz"?nf(v)+" pz":eur(v);
  if(!d.td)return `<div class="dtr"><div class="hd"><h3>Andamento Energy, ADSL e SIM</h3></div><p class="seg">Nessuna produzione nei ${NM} mesi.</p></div>`;
  const cells=DL.map(([name,ks,col],ci)=>{const v=dSer(d,ks);const t26=H26.reduce((a,m)=>a+v[idx(m)],0),t25=H25.reduce((a,m)=>a+v[idx(m)],0),tt=v.reduce((a,b)=>a+b,0);
    const cmp=t25>0?`<span class="${t26>=t25?"up":"down"}">${pct(t26/t25-1)}</span>`:(t26>0?'<span class="seg">nuovo</span>':'');
    return `<div class="cell"><h3><i class="sw" style="background:${css(col)}"></i>${name}</h3><div class="big">A: ${fmt(t26)} · B: ${fmt(t25)} ${dv(t26,t25)} · ${NM} mesi: ${fmt(tt)}</div><div class="chart" data-ci="${ci}"></div></div>`}).join("");
  return `<div class="dtr"><div class="hd"><h3>Andamento mese per mese: Energy, ADSL/Fibra, SIM</h3><div class="chips" role="group" aria-label="Misura">${[["pz","Pezzi"],["eur","Compensi €"]].map(([k,l])=>`<button class="chip dmis" data-k="${k}" aria-pressed="${k===DMIS}">${l}</button>`).join("")}</div></div><div class="tr3">${cells}</div></div>`;
}
function bindDTrend(d){
  document.querySelectorAll("#dt .dmis").forEach(b=>b.onclick=e=>{e.stopPropagation();DMIS=b.dataset.k;renderDealers()});
  const fmt=v=>DMIS==="pz"?nf(v)+" pz":eur(v);
  document.querySelectorAll("#dt .dtr .chart").forEach(el=>{
    const [name,ks,col]=DL[+el.dataset.ci];const v=dSer(d,ks);
    const W=420,H=180,ml=40,mr=10,mt=10,mb=24,iw=W-ml-mr,ih=H-mt-mb;
    const mx=Math.max(...v,DMIS==="pz"?4:40),step=niceStep(mx/4),ymax=Math.ceil(mx/step)*step,mn=Math.min(0,...v),ymin=mn<0?-step*Math.ceil(-mn/step):0,dx=iw/Math.max(1,NM-1);
    const X=i=>ml+i*dx,Y=y=>mt+ih-(y-ymin)/(ymax-ymin)*ih;
    let s=`<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="${name} ${esc(d.n)}"><g class="grid">`;
    for(let y=ymin;y<=ymax+.1;y+=step)s+=`<line x1="${ml}" x2="${W-mr}" y1="${Y(y)}" y2="${Y(y)}"/>`;
    s+=`</g><g class="axis">`;for(let y=ymin;y<=ymax+.1;y+=step)s+=`<text x="${ml-6}" y="${Y(y)+4}" text-anchor="end">${y>=1000?(y/1000).toLocaleString("it-IT")+"k":nf(y)}</text>`;
    M.forEach((m,i)=>{if((NM-1-i)%4===0)s+=`<text x="${X(i)}" y="${H-6}" text-anchor="middle">${lab(m)}</text>`});s+=`</g>`;
    const bw=Math.min(14,dx*.55);
    v.forEach((y,i)=>{if(!y)return;const y0=Y(0),y1=Y(y);s+=`<rect x="${X(i)-bw/2}" y="${Math.min(y0,y1)}" width="${bw}" height="${Math.max(1,Math.abs(y1-y0))}" rx="2" fill="${y<0?"var(--bad)":css(col)}" opacity="${y<0?.8:.9}"/>`});
    s+=`<line class="xh" y1="${mt}" y2="${mt+ih}" stroke="var(--fg-3)" stroke-dasharray="3 3" visibility="hidden"/><rect class="hz" x="${ml-dx/2}" y="${mt}" width="${iw+dx}" height="${ih}" fill="transparent"/></svg>`;
    el.innerHTML=s;const hz=el.querySelector(".hz"),xh=el.querySelector(".xh");
    hz.addEventListener("mousemove",e=>{const b=el.getBoundingClientRect(),sx=(e.clientX-b.left)*W/b.width;const i=Math.max(0,Math.min(NM-1,Math.round((sx-ml)/dx)));xh.setAttribute("x1",X(i));xh.setAttribute("x2",X(i));xh.setAttribute("visibility","visible");
      let t=`<b>${name} · ${labL(M[i])}</b><div class="r"><span>${DMIS==="pz"?"Pezzi":"Compensi"}</span><span>${fmt(v[i])}</span></div>`;
      if(name==="Energy"){const lu=dSer(d,["L"])[i],ga=dSer(d,["G"])[i];t+=`<div class="r" style="opacity:.75"><span>di cui Luce / Gas</span><span>${DMIS==="pz"?nf(lu)+" / "+nf(ga):eur(lu)+" / "+eur(ga)}</span></div>`}
      tipAt(el,X(i)*b.width/W,e.clientY-b.top,t)});
    hz.addEventListener("mouseleave",()=>{xh.setAttribute("visibility","hidden");hideTip(el)});
    hz.addEventListener("click",e=>e.stopPropagation());
  });
}
function fitDbox(){const x=document.querySelector("#dt .dbox");if(x)x.style.width=(document.getElementById("dt").parentElement.clientWidth-28)+"px"}
window.addEventListener("resize",fitDbox);
function renderAll(){renderSum();renderKpi();renderBars();renderYoY();renderNeg();renderTrend();renderProd();renderLines();renderDealers()}
renderCmp();setCmp();fillStates();renderAll();

// ---- Esportazione Excel della tabella dealer ----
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
function dealersWorkbook(){
  const X=XL,r=rows(),k=SORT.k;r.sort((a,b)=>{const x=a[k],y=b[k];return (typeof x==="string"?x.localeCompare(String(y)):(x-y))*SORT.dir});
  const pl=p=>(PORTS.find(q=>q[0]===p)||[0,0,p])[2];
  const pc=(a,b)=>b>0?a/b-1:"";
  const H=["Dealer","Portafoglio","Regione","Agente","Comune","Prov.","Stato",`Effepi A (${perLab(H26)})`,`Effepi B (${perLab(H25)})`,"Δ Effepi %",`Negozio A (${perLab(H26)})`,`Negozio B (${perLab(H25)})`,"Δ Negozio %","Quota Effepi A",`Effepi ${lab(L3[0])}–${lab(L3[2])}`,"Effepi 3 mesi prec.","vs 3 mesi prec. %",`Mesi con compensi (su ${NM})`,"Ultimo mese",`Effepi totale ${NM} mesi`,"Storni","Referente","Cellulare","Azione proposta"];
  const R=[H].concat(r.map(d=>[d.n,pl(d.p),d.reg||"",d.ag||"",d.com||"",d.prov||"",d.st,d.ea,d.eb,pc(d.ea,d.eb),d.na,d.nb,pc(d.na,d.nb),d.qe>=0?d.qe:"",d.l3,d.p3,d.p3>0?d.l3/d.p3-1:"",d.ma,d.ult?labL(d.ult):"mai",d.tot,d.sto,d.ref||"",d.cel?String(d.cel).replace(/\.0$/,""):"",d.az]));
  const ws=X.utils.aoa_to_sheet(R);
  const EUR=[7,8,10,11,14,15,19],PCT=[9,12,13,16];
  for(let i=1;i<R.length;i++){EUR.forEach(c=>{const o=ws[X.utils.encode_cell({r:i,c})];if(o)o.z='#,##0.00 "€"'});PCT.forEach(c=>{const o=ws[X.utils.encode_cell({r:i,c})];if(o)o.z='0.0%'})}
  ws['!cols']=[38,12,10,20,18,6,16,14,14,10,14,14,10,10,14,14,10,10,14,14,8,22,14,70].map(w=>({wch:w}));
  ws['!autofilter']={ref:X.utils.encode_range({s:{r:0,c:0},e:{r:R.length-1,c:H.length-1}})};
  const wb=X.utils.book_new();X.utils.book_append_sheet(wb,ws,"Dealer");
  const info=[["Analisi Effepi – Dealer: stato e azione proposta"],["Scaricato il",new Date().toLocaleDateString("it-IT")],["Periodo A",perLab(H26)],["Periodo B",perLab(H25)],["Portafoglio",PF==="Tutti"?"Tutti":pl(PF)],["Filtro stato",FS],["Ricerca",Q||"—"],["Dealer esportati",r.length],["Stato calcolato su",`${lab(L3[0])}–${lab(L3[2])} contro i 3 mesi precedenti`],["Fonte","Inviti a fatturare Optima a Effepi e ai singoli negozi"]];
  const wi=X.utils.aoa_to_sheet(info);wi['!cols']=[{wch:24},{wch:60}];X.utils.book_append_sheet(wb,wi,"Info");
  return {wb,n:r.length};
}
document.getElementById("xlsBtn").addEventListener("click",async()=>{
  const btn=document.getElementById("xlsBtn"),msg=document.getElementById("xlsMsg");
  btn.disabled=true;msg.textContent="Preparo il file…";
  try{
    const {wb,n}=dealersWorkbook();const buf=XL.write(wb);
    const fn=(`Dealer Effepi ${PF==="Tutti"?"":(PORTS.find(q=>q[0]===PF)||[0,0,PF])[2]+" "}${FS!=="Tutti"?FS+" ":""}${M[NM-1]}`).replace(/[\\/:*?"<>|–]+/g," ").replace(/\s+/g," ").trim()+".xlsx";
    {const blob=new Blob([buf],{type:"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"});const a=document.createElement("a");a.href=URL.createObjectURL(blob);a.download=fn;document.body.appendChild(a);a.click();setTimeout(()=>{URL.revokeObjectURL(a.href);a.remove()},2000)}
    msg.textContent=`File pronto: ${n} dealer`;
  }catch(e){msg.textContent="Download non riuscito"}
  finally{btn.disabled=false;setTimeout(()=>{if(msg.textContent.startsWith("File pronto"))msg.textContent=""},5000)}
});
})();
