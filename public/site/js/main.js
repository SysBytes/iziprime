/* IZIPRIME — interacciones de las secciones, mapa interactivo y recorrido por scroll */
{
const $ = id => document.getElementById(id);
{ const tl=[...document.querySelectorAll('#svcList .tile')]; tl.forEach(t=>t.addEventListener('click',()=>{const o=t.getAttribute('aria-expanded')!=='true'; tl.forEach(x=>x.setAttribute('aria-expanded',x===t?o:false)); document.getElementById('svcList').classList.toggle('has-open',o);})); }
const cats = ['Perfumería','Ropa y calzado','Suplementos','Skincare','Dulces y comestibles','Repuestos','Relojes y accesorios','Otro (cuéntanos cuál)'];
$('q-cat').innerHTML = cats.map(c=>`<option>${c}</option>`).join('');
const wa = () => { const m='Hola IZIPRIME, quiero cotizar un envío. Mercancía: '+$('q-cat').value+'. Peso aproximado: '+($('q-lb').value||'por definir')+' lbs. Ciudad de entrega: '+($('q-city').value||'por definir')+'.'; $('q-go').href='https://wa.me/573017116323?text='+encodeURIComponent(m); };
['q-cat','q-lb','q-city'].forEach(i=>$(i).addEventListener('input',wa)); wa();
const tab = n => { [1,2].forEach(k=>{ $('t'+k).setAttribute('aria-selected', k===n); $('p'+k).hidden = k!==n; }); };
$('t1').onclick=()=>tab(1); $('t2').onclick=()=>tab(2);
$('p2').addEventListener('submit',e=>e.preventDefault());
['rastreo-panel','p1'].forEach(id=>{ const f=$(id); f&&f.addEventListener('submit',e=>{ const i=f.querySelector('input[name="nrogui"]'); if(i){ i.value=i.value.trim(); if(!i.value){ e.preventDefault(); i.focus(); } } }); });
const DOTS=window.IZI_DOTS;
const LV=DOTS.map(([st,l0,a1,nx,ny,b64])=>{ const bin=atob(b64), pts=[]; for(let k=0;k<nx*ny;k++){ const v=(bin.charCodeAt(k>>2)>>((k&3)*2))&3; if(v) pts.push(l0+(k%nx+.5)*st, a1-((k/nx|0)+.5)*st, v); } return {st,l0,l1:l0+nx*st,a0:a1-ny*st,a1,pts}; });
const cv=$('map'), pop=$('pop'), mapw=cv.parentNode, hint=$('mhint');
const MIA=[-80.2,25.8], CO=[[-74.1,4.7],[-75.6,6.2],[-76.5,3.4],[-75.5,10.4],[-74.8,11]], COL=[-73.2,4.2];
const D2R=Math.PI/180, my=la=>Math.log(Math.tan(Math.PI/4+la*D2R/2))/D2R, iy=y=>(2*Math.atan(Math.exp(y*D2R))-Math.PI/2)/D2R;
const VIEWS={mundo:[-128,-32,-22,52], ruta:[-90,-64,-1,30], miami:[-83.6,-77.4,22.6,28.8], colombia:[-80.5,-66,-4.6,13.2]};
let MW=0,MH=0,md=1,mg=null,cam=null,fly=null,touched=false,mvis=false;
function fit([l0,l1,a0,a1]){ const k=Math.min(MW/(l1-l0), MH/(my(a1)-my(a0)))*.92; return {lo:(l0+l1)/2, y:(my(a0)+my(a1))/2, k}; }
const KMIN=()=>fit(VIEWS.mundo).k*.9, KMAX=()=>fit(VIEWS.colombia).k*2.4;
function clampCam(c){ c.k=Math.min(KMAX(),Math.max(KMIN(),c.k)); c.lo=Math.min(-30,Math.max(-130,c.lo)); c.y=Math.min(my(52),Math.max(my(-25),c.y)); return c; }
const X=lo=>(lo-cam.lo)*cam.k+MW/2, Y=la=>(cam.y-my(la))*cam.k+MH/2;
function sizeMap(){ const W=cv.clientWidth; if(!W) return; MW=W; MH=Math.round(W*(W<600?1.08:.52)); md=Math.min(devicePixelRatio||1,2); cv.width=MW*md; cv.height=MH*md; cv.style.height=MH+'px'; mg=cv.getContext('2d'); if(!cam) cam=fit(VIEWS.mundo); if(!touched&&!fly) cam=scrollCam(); clampCam(cam); }
function mix(a,b,t){ return {lo:a.lo+(b.lo-a.lo)*t, y:a.y+(b.y-a.y)*t, k:Math.exp(Math.log(a.k)+(Math.log(b.k)-Math.log(a.k))*t)}; }
function scrollCam(){ const r=mapw.getBoundingClientRect(), vh=innerHeight; let t=(vh-r.top)/(vh*.55+r.height*.45); t=Math.min(1,Math.max(0,t)); t=t*t*(3-2*t); return mix(fit(VIEWS.mundo),fit(VIEWS.ruta),t); }
function flyTo(name){ touched=true; fly={a:{...cam}, b:clampCam(fit(VIEWS[name])), t0:performance.now(), d:1100}; document.querySelectorAll('.mapui button').forEach(x=>x.classList.toggle('on',x.dataset.v===name)); }
function zoomAt(f,px,py){ touched=true; fly=null; const lo=cam.lo+(px-MW/2)/cam.k, y=cam.y-(py-MH/2)/cam.k; const k0=cam.k; cam.k=Math.min(KMAX(),Math.max(KMIN(),cam.k*f)); const r=cam.k/k0; cam.lo=lo-(lo-cam.lo)/r; cam.y=y-(y-cam.y)/r; clampCam(cam); offChips(); }
function zoomAnim(f){ touched=true; const b={...cam}; b.k*=f; fly={a:{...cam}, b:clampCam(b), t0:performance.now(), d:500}; offChips(); }
function offChips(){ document.querySelectorAll('.mapui button').forEach(x=>x.classList.remove('on')); }
function arc(c){ const x1=X(MIA[0]),y1=Y(MIA[1]),x2=X(c[0]),y2=Y(c[1]); return [x1,y1,(x1+x2)/2+Math.abs(y2-y1)*.28,(y1+y2)/2,x2,y2]; }
function qp([x1,y1,cx,cy,x2,y2],t){ const u=1-t; return [u*u*x1+2*u*t*cx+t*t*x2, u*u*y1+2*u*t*cy+t*t*y2]; }
function drawMap(now){
  if(!mg) return; const g=mg; g.setTransform(md,0,0,md,0,0); g.clearRect(0,0,MW,MH);
  const lo0=cam.lo-MW/2/cam.k, lo1=cam.lo+MW/2/cam.k, la1=iy(cam.y+MH/2/cam.k), la0=iy(cam.y-MH/2/cam.k);
  let pick=0; for(let i=1;i<LV.length;i++) if(LV[i].st*cam.k>=4.6 && lo0>=LV[i].l0-1 && lo1<=LV[i].l1+1 && la0>=LV[i].a0-1 && la1<=LV[i].a1+1) pick=i; const use=LV.map((L,i)=>i===pick);
  const cols=['','#7da0ca','rgba(125,160,202,.62)','#052659'];
  for(let i=0;i<LV.length;i++){ if(!use[i]) continue; const L=LV[i], r=Math.min(3.6,Math.max(.9,L.st*cam.k*.27));
    if(L.l1<lo0||L.l0>lo1||L.a1<la0||L.a0>la1) continue;
    const fin=LV.filter((F,j)=>j>i&&use[j]);
    for(let v=1;v<=3;v++){ g.fillStyle=cols[v]; g.beginPath();
      for(let k=0;k<L.pts.length;k+=3){ if(L.pts[k+2]!==v) continue; const lo=L.pts[k], la=L.pts[k+1];
        if(lo<lo0-1||lo>lo1+1||la<la0-1||la>la1+1) continue;
        if(fin.some(F=>lo>F.l0&&lo<F.l1&&la>F.a0&&la<F.a1)) continue;
        const x=X(lo), y=Y(la); g.moveTo(x+r,y); g.arc(x,y,r,0,6.2832); }
      g.fill(); } }
  const t=now/1000;
  CO.forEach((c,i)=>{ const A=arc(c); g.lineWidth=2; g.strokeStyle='rgba(125,160,202,.35)'; g.beginPath(); g.moveTo(A[0],A[1]); g.quadraticCurveTo(A[2],A[3],A[4],A[5]); g.stroke();
    g.setLineDash([6,10]); g.lineDashOffset=-t*38; g.strokeStyle='#7DA0CA'; g.stroke(); g.setLineDash([]);
    const f=((t*.22+i*.19)%1), [qx,qy]=qp(A,f); g.fillStyle='rgba(125,160,202,.25)'; g.beginPath(); g.arc(qx,qy,7,0,7); g.fill(); g.fillStyle='#7DA0CA'; g.beginPath(); g.arc(qx,qy,3,0,7); g.fill(); });
  CO.forEach(c=>{ const x=X(c[0]),y=Y(c[1]); g.fillStyle='#fff'; g.beginPath(); g.arc(x,y,6,0,7); g.fill(); g.fillStyle='#7DA0CA'; g.beginPath(); g.arc(x,y,4,0,7); g.fill(); });
  const mx=X(MIA[0]), myy=Y(MIA[1]), pu=(t*.7)%1;
  g.strokeStyle=`rgba(125,160,202,${1-pu})`; g.lineWidth=2; g.beginPath(); g.arc(mx,myy,9+pu*22,0,7); g.stroke();
  g.fillStyle='#fff'; g.beginPath(); g.arc(mx,myy,8,0,7); g.fill(); g.strokeStyle='#7DA0CA'; g.lineWidth=3; g.stroke();
  g.font='700 12px Inter,sans-serif'; g.textAlign='center';
  const lab=(txt,x,y)=>{ const w=g.measureText(txt).width+16; g.fillStyle='rgba(20,26,29,.88)'; g.beginPath(); g.roundRect?g.roundRect(x-w/2,y-11,w,22,11):g.rect(x-w/2,y-11,w,22); g.fill(); g.fillStyle='#fff'; g.fillText(txt,x,y+4); };
  if(cam.k>MW/60) lab('COLOMBIA',X(COL[0]),Y(COL[1]));
  const show=mx>-20&&mx<MW+20&&myy>-20&&myy<MH+20;
  pop.classList.toggle('off',!show); pop.classList.toggle('below',myy<(MW<600?150:190));
  pop.style.left=Math.min(Math.max(mx,(MW<600?100:125)),MW-(MW<600?100:125))+'px'; pop.style.top=myy+'px';
}
function mapLoop(now){ if(mvis&&mg){ if(fly){ let u=Math.min(1,(now-fly.t0)/fly.d); const e=u<.5?4*u*u*u:1-Math.pow(-2*u+2,3)/2; cam=mix(fly.a,fly.b,e); if(u>=1) fly=null; } else if(!touched) cam=clampCam(scrollCam()); drawMap(now); } requestAnimationFrame(mapLoop); }
new IntersectionObserver(es=>{ mvis=es[0].isIntersecting; },{rootMargin:'100px'}).observe(cv);
new ResizeObserver(sizeMap).observe(cv); requestAnimationFrame(mapLoop);
document.querySelectorAll('.mapui button').forEach(b=>b.addEventListener('click',()=>flyTo(b.dataset.v)));
$('zin').onclick=()=>zoomAnim(1.7); $('zout').onclick=()=>zoomAnim(1/1.7);
const ptr=new Map(); let pinch=0;
cv.addEventListener('pointerdown',e=>{ ptr.set(e.pointerId,[e.clientX,e.clientY]); cv.setPointerCapture(e.pointerId); cv.classList.add('drag'); fly=null; touched=true; hint.classList.add('gone'); offChips(); if(ptr.size===2){ const [a,b]=[...ptr.values()]; pinch=Math.hypot(a[0]-b[0],a[1]-b[1]); } });
cv.addEventListener('pointermove',e=>{ if(!ptr.has(e.pointerId)) return; const [ox,oy]=ptr.get(e.pointerId); ptr.set(e.pointerId,[e.clientX,e.clientY]);
  if(ptr.size===2){ const [a,b]=[...ptr.values()], d=Math.hypot(a[0]-b[0],a[1]-b[1]), r=cv.getBoundingClientRect(); if(pinch) zoomAt(d/pinch,(a[0]+b[0])/2-r.left,(a[1]+b[1])/2-r.top); pinch=d; return; }
  cam.lo-=(e.clientX-ox)/cam.k; cam.y+=(e.clientY-oy)/cam.k; clampCam(cam); });
const up=e=>{ ptr.delete(e.pointerId); if(ptr.size<2) pinch=0; if(!ptr.size) cv.classList.remove('drag'); };
cv.addEventListener('pointerup',up); cv.addEventListener('pointercancel',up);
cv.addEventListener('dblclick',e=>{ const r=cv.getBoundingClientRect(); zoomAt(1.8,e.clientX-r.left,e.clientY-r.top); });
cv.addEventListener('wheel',e=>{ if(!(e.ctrlKey||e.metaKey)) return; e.preventDefault(); const r=cv.getBoundingClientRect(); zoomAt(Math.exp(-e.deltaY*.002),e.clientX-r.left,e.clientY-r.top); },{passive:false});

const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const bword=document.querySelector('#bar .word');
const journey=$('journey'), bar=$('bar'), pill=[...document.querySelectorAll('#pill a')];
document.querySelector('#pill a[data-go]').addEventListener('click',e=>{e.preventDefault();$('skip').click();});
const ss=(a,b,x)=>{const t=Math.min(1,Math.max(0,(x-a)/(b-a)));return t*t*(3-2*t);};
const band=(a,b,x,f=.03)=>ss(a,a+f,x)*(1-ss(b-f,b,x));
const caps=[['c1',.07,.34],['c2',.37,.62]];
const IZI = window.IZI = {p:0, ss, reduce};
$('skip').addEventListener('click',()=>{ const top=journey.getBoundingClientRect().top+scrollY, span=journey.offsetHeight-innerHeight; scrollTo({top:top+span*.96,behavior:reduce?'auto':'smooth'}); setTimeout(()=>$('guia').focus({preventScroll:true}),900); });
const raw=()=>{ const r=journey.getBoundingClientRect(); return Math.min(1,Math.max(0,-r.top/(r.height-innerHeight))); };
function tick(){
  const now=performance.now(), dt=Math.min(64,now-(tick.t||now)); tick.t=now; const p=raw(); IZI.p += (p-IZI.p)*(reduce?1:1-Math.exp(-dt/(innerWidth<700?150:110))); if(Math.abs(p-IZI.p)<2e-5) IZI.p=p; const q=IZI.p;
  const lo=1-ss(.02,.07,q); $('logo').style.opacity=lo; $('logo').style.transform=`scale(${1+(1-lo)*.08})`; bword.style.opacity=journey.getBoundingClientRect().bottom>0?1-lo:1;
  caps.forEach(([id,a,b])=>{const o=band(a,b,q);const el=$(id);el.style.opacity=o;el.style.transform=`translateY(${(1-o)*24}px)`;});
  $('skip').classList.toggle('on',q>.06&&q<.86); const t=ss(.89,.95,q), tr=$('track'); tr.style.opacity=t; tr.classList.toggle('on',t>.5);
  const inJ=journey.getBoundingClientRect().bottom>innerHeight*.5;
  bar.classList.toggle('solid', !inJ); pill.forEach((a,i)=>a.classList.toggle('on', i===0 ? inJ : false));
  requestAnimationFrame(tick);
}
requestAnimationFrame(tick);
}

/* Preguntas frecuentes: al abrir una, se cierran las demás (respaldo para navegadores sin details[name]) */
document.querySelectorAll('#faq details').forEach(d=>d.addEventListener('toggle',()=>{ if(d.open) document.querySelectorAll('#faq details').forEach(o=>{ if(o!==d) o.open=false; }); }));

/* Enlaces internos: el título de la sección queda justo debajo del menú fijo (también en celular, donde el menú ocupa dos filas) */
document.querySelectorAll('a[href^="#"]:not([data-go])').forEach(a=>a.addEventListener('click',e=>{
  const id=a.getAttribute('href').slice(1), el=id&&document.getElementById(id);
  if(!el||id==='top') return;
  e.preventDefault();
  let y=0; for(let n=el;n;n=n.offsetParent) y+=n.offsetTop;
  const head=Math.max(document.getElementById('bar').getBoundingClientRect().bottom, (document.getElementById('pill')?.getBoundingClientRect().bottom)||0);
  const pad=parseFloat(getComputedStyle(el).paddingTop)||0, gap=Math.min(pad, 56);
  scrollTo({top:Math.max(0,y-head-12+pad-gap),behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
  history.replaceState(null,'','#'+id);
}));

/* Cómo funciona: los pasos avanzan uno a uno con el scroll (la sección queda fija mientras tanto);
   también se pueden tocar, usar flechas o deslizar. Si la pantalla es muy baja para fijarla, avanzan solos. */
(()=>{
  const how=document.getElementById('how'), pin=document.getElementById('howpin'); if(!how||!pin) return;
  const tabs=[...how.querySelectorAll('.hs')], pans=[...how.querySelectorAll('.hp')], cnt=how.querySelector('.hc b'), rail=how.querySelector('.how-rail'), N=tabs.length;
  const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches, DUR=6000, STEP=.62;
  const dw=how.parentNode.parentNode.querySelector('.hdots')||how.querySelector('.hdots'); const dots=tabs.map((t,i)=>{ const b=document.createElement('button'); b.type='button'; b.className='hdot'; b.setAttribute('aria-label','Paso '+(i+1)); b.addEventListener('click',()=>seek(i)); dw&&dw.appendChild(b); return b; });
  let cur=-1, mode='', timer=null, seen=false, user=false; /* avanza solo cada 6 s hasta que el usuario elige un paso */
  const top=()=>Math.max(document.getElementById('bar').getBoundingClientRect().bottom, (document.querySelector('.pill')?.getBoundingClientRect().bottom)||0)+10;
  const go=(n,focus)=>{
    n=Math.max(0,Math.min(N-1,n)); if(n===cur) return; const back=n<cur;
    tabs.forEach((t,i)=>{ const on=i===n; t.setAttribute('aria-selected',on); t.tabIndex=on?0:-1; t.classList.toggle('done',i<n); });
    pans.forEach((p,i)=>{ const on=i===n; p.hidden=!on; p.classList.remove('on','back'); if(on){ void p.offsetWidth; p.classList.add('on'); if(back) p.classList.add('back'); } });
    cur=n; cnt.textContent=n+1; dots.forEach((d,i)=>{d.setAttribute('aria-current',i===n?'step':'false');}); how.classList.toggle('last',n===N-1); how.style.setProperty('--prog',(n/(N-1)).toFixed(3));
    const t=tabs[n]; rail.scrollTo({left:t.offsetLeft-rail.clientWidth/2+t.offsetWidth/2,behavior:reduce?'auto':'smooth'});
    if(focus) t.focus({preventScroll:true});
    if(mode==='auto') schedule();
  };
  const schedule=()=>{ clearTimeout(timer); how.classList.remove('play'); if(mode!=='auto'||user||!seen||reduce) return; void how.offsetWidth; how.classList.add('play'); timer=setTimeout(()=>go(cur+1<N?cur+1:0),DUR); };
  const absTop=el=>{let y=0; while(el){y+=el.offsetTop; el=el.offsetParent;} return y;};
  /* pinned mode: the section is (7 × STEP) screens tall and the step follows the scroll */
  const setup=()=>{
    pin.style.height=''; how.classList.remove('pinned');
    const st=how.querySelector('.how-stage'); st.style.minHeight=''; let mh=0;
    pans.forEach(p=>{ const h=p.hidden; p.hidden=false; mh=Math.max(mh,p.offsetHeight); p.hidden=h; }); st.style.minHeight=mh+'px';
    const T=top(), fits=false; /* carrusel: sin fijar la sección al scroll */
    mode=fits?'pin':'auto';
    if(fits){ how.classList.add('pinned'); how.style.top=T+'px'; pin.style.height=(how.offsetHeight+innerHeight*STEP*(N-1))+'px'; }
    onScroll(); schedule();
  };
  const onScroll=()=>{ if(mode!=='pin') return; const y=scrollY+top()-absTop(pin), k=Math.max(0,Math.min(N-1,Math.floor(y/(innerHeight*STEP)+.35))); go(k); };
  const seek=n=>{ if(mode==='pin'){ scrollTo({top:absTop(pin)-top()+n*innerHeight*STEP+2,behavior:reduce?'auto':'smooth'}); } else { user=true; go(n); schedule(); } };
  tabs.forEach((t,i)=>t.addEventListener('click',()=>seek(i)));
  rail.addEventListener('keydown',e=>{ const k={ArrowRight:1,ArrowLeft:-1}[e.key]; if(k){ e.preventDefault(); seek(Math.max(0,Math.min(N-1,cur+k))); tabs[Math.max(0,Math.min(N-1,cur+k))].focus({preventScroll:true}); } });
  how.querySelectorAll('.hb').forEach(b=>b.addEventListener('click',()=>seek(Math.max(0,Math.min(N-1,cur+ +b.dataset.d)))));
  const stage=how.querySelector('.how-stage'); let x0=null,y0=0;
  stage.addEventListener('touchstart',e=>{ x0=e.touches[0].clientX; y0=e.touches[0].clientY; },{passive:true});
  stage.addEventListener('touchend',e=>{ if(x0===null) return; const dx=e.changedTouches[0].clientX-x0, dy=e.changedTouches[0].clientY-y0; x0=null; if(Math.abs(dx)>45&&Math.abs(dx)>Math.abs(dy)*1.3) seek(Math.max(0,Math.min(N-1,cur+(dx<0?1:-1)))); },{passive:true});
  addEventListener('scroll',onScroll,{passive:true});
  let rt; addEventListener('resize',()=>{ clearTimeout(rt); rt=setTimeout(setup,150); });
  new IntersectionObserver(es=>es.forEach(e=>{ seen=e.isIntersecting; schedule(); }),{threshold:.15}).observe(how);
  go(0); addEventListener('load',setup); setup();
})();
