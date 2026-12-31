/* IZIPRIME — contadores y efectos de aparición por scroll */
{
/* Counters, advantages 3D container, scroll-driven 3D reveals */
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const clamp=(x,a=0,b=1)=>Math.min(b,Math.max(a,x));
const ease=t=>1-Math.pow(1-t,3);
const fmt=(el,v)=>{el.textContent=(el.dataset.pre||'')+Math.round(v).toLocaleString('es-CO')+(el.dataset.suf||'');};
const nums=[...document.querySelectorAll('[data-to]')];
const fill=(el,k)=>{ const c=el.closest('.stats>div'); if(c) c.style.setProperty('--fill',k.toFixed(3)); };
if(!reduce){
  nums.forEach(el=>{fmt(el,+(el.dataset.from||0)); fill(el,0);});
  const io=new IntersectionObserver(es=>es.forEach(e=>{ if(!e.isIntersecting) return; io.unobserve(e.target); const el=e.target, a=+(el.dataset.from||0), b=+el.dataset.to, d=2000, t0=performance.now()+(+(el.closest('.stats>div')?.style.getPropertyValue('--i'))||0)*140;
    const step=t=>{const k=ease(clamp((t-t0)/d)); fmt(el,a+(b-a)*k); fill(el,k); if(k<1) requestAnimationFrame(step);}; requestAnimationFrame(step); }),{threshold:.6});
  nums.forEach(el=>io.observe(el));
} else { document.querySelectorAll('.stats>div').forEach(c=>c.style.setProperty('--fill',1)); }
/* section entrances: each block's text and cards rise in, one after another */
const groups=[...document.querySelectorAll('main > section:not(#journey)')];
groups.forEach(sec=>{ let i=0; sec.querySelectorAll('.kick, h2.t, .lead, .vc, .vcta, .stats>div, .svc details, .faq details, .cta > *, .tq .wrap > *, .mapw').forEach(el=>{ el.classList.add('rv'); el.style.setProperty('--i',i++); }); });
if(reduce){ groups.forEach(g=>g.classList.add('in')); }
else { const ro=new IntersectionObserver(es=>es.forEach(e=>{ if(e.isIntersecting){ e.target.classList.add('in'); ro.unobserve(e.target); e.target.querySelectorAll('.stats>div.fixed').forEach(c=>setTimeout(()=>c.style.setProperty('--fill',1),400)); } }),{threshold:.18, rootMargin:'0px 0px -8% 0px'}); groups.forEach(g=>ro.observe(g)); }
const secs=[...document.querySelectorAll('main > section.box, main > section.glass, main > section.tq, main > section.sec')]; secs.forEach(s=>s.dataset['3d']='');
const stp=[...document.querySelectorAll('#steps > li')], crane=document.querySelector('.crane'), wph=document.querySelector('.wphoto');
let lastY=-1, vh=innerHeight;
const absTop=el=>{let y=0; while(el){y+=el.offsetTop; el=el.offsetParent;} return y;};
let M=null; const measure=()=>{ vh=innerHeight; M={secs:secs.map(absTop), stp:stp.map(absTop)}; lastY=-1; };
addEventListener('resize',measure); addEventListener('load',measure); new ResizeObserver(measure).observe(document.body); measure();
const par=(el)=>{ if(!el) return; const q=el.getBoundingClientRect(); el.style.setProperty('--k2',clamp(1-(q.top+q.height/2)/(vh+q.height/2)).toFixed(3)); };
function loop(){
  const y=scrollY;
  if(y!==lastY){ lastY=y;
    const ks=[], kp=[];
    if(!reduce){ M.secs.forEach(t=>ks.push(ease(clamp((t-y-vh*.35)/(vh*.6))))); M.stp.forEach((t,i)=>kp.push(clamp((t-y-vh*.55-i*50)/(vh*.35)))); par(crane); par(wph); }
    secs.forEach((e,i)=>e.style.setProperty('--k',(ks[i]||0).toFixed(3))); stp.forEach((e,i)=>e.style.setProperty('--k',(kp[i]||0).toFixed(3)));
  }
  requestAnimationFrame(loop);
}
requestAnimationFrame(loop);
}

/* Por qué elegirnos: las tarjetas entran una a una al aparecer en pantalla */
{
  const cards=[...document.querySelectorAll('#why .vc, #ventaja .vcta')];
  if(cards.length && !matchMedia('(prefers-reduced-motion: reduce)').matches && 'IntersectionObserver' in window){
    cards.forEach(c=>c.classList.add('pre'));
    let q=0, last=0;
    const io=new IntersectionObserver(es=>{ const now=performance.now(); if(now-last>500) q=0; last=now;
      es.filter(e=>e.isIntersecting).forEach(e=>{ const c=e.target; io.unobserve(c); c.style.transitionDelay=(q++*110)+'ms'; c.classList.add('show'); setTimeout(()=>{c.style.transitionDelay='';},1400); }); },
      {threshold:.15, rootMargin:'0px 0px -6% 0px'});
    cards.forEach(c=>io.observe(c));
  }
}
