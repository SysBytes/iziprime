/* IZIPRIME — portada: video 4K del avión de carga con shader de iluminación y HUD */
{
/* Scroll-scrubbed photoreal sequence + interface globe + HUD */
const IZI = window.IZI, ss = IZI.ss;
const cv = document.getElementById('gl');
const hud = document.getElementById('hud'), h = hud.getContext('2d');
const journey = document.getElementById('journey');
const MOB = Math.min(innerWidth,innerHeight)<700 && innerWidth/innerHeight<.8;
/* cargo plane on the apron in daylight, 4K loop; a shader keeps the orange edge lights of the pallets off until the scroll sweeps across them */
const IW=3840, IH=2160, OX=0;
/* on a phone the same video as on a computer fills the screen; the scroll pans it from the plane to the pallets, so the whole frame is seen */
const MEDIA_BASE=((journey&&journey.dataset.mediaBase)||'/media/hero').replace(/\/+$/,'')+'/';
/* a 2560px copy for ordinary screens: the 4K file only where the screen really has the pixels for it */
const VS=MOB?'plane_d25':(innerWidth*Math.min(devicePixelRatio||1,1.5)>2700?'plane_d4':'plane_d25');
const vid=document.createElement('video');
Object.assign(vid,{muted:true,loop:true,playsInline:true,preload:'auto'}); vid.setAttribute('muted',''); vid.setAttribute('playsinline','');
vid.style.cssText='position:fixed;width:1px;height:1px;opacity:0;pointer-events:none;left:0;top:0';
vid.src=MEDIA_BASE+VS+'.mp4'; document.body.appendChild(vid);
/* phone: a vertical still of the same scene, full screen; the scroll lights the pallets the same way */
const poster=new Image(); poster.src=MEDIA_BASE+VS+'.jpg'; poster.decode().then(()=>dirty=true,()=>{});
let playing=false;
function wantPlay(on){ if(IZI.reduce) on=false; if(on&&!playing){ playing=true; vid.play().catch(()=>{playing=false;}); } else if(!on&&playing){ playing=false; vid.pause(); } }
vid.addEventListener('loadeddata',()=>{dirty=true;fresh=true;});
/* upload a frame to the GPU only when the video actually has a new one (24 fps), not on every screen refresh */
let fresh=true; const rvfc='requestVideoFrameCallback' in HTMLVideoElement.prototype;
if(rvfc){ const onF=()=>{ fresh=true; vid.requestVideoFrameCallback(onF); }; vid.requestVideoFrameCallback(onF); }
let W=0,H=0,dpr=1,dirty=true,bgUp=false;
/* phone: a tall still of the same scene (sky and apron extended) fills the screen; the video plays in its slot in the middle */
const bgImg=new Image();
const gl=cv.getContext('webgl',{alpha:false,antialias:false,premultipliedAlpha:false,preserveDrawingBuffer:false});
let g2=null, U={};
if(gl){
  const sh=(t,src)=>{ const o=gl.createShader(t); gl.shaderSource(o,src); gl.compileShader(o); return o; };
  const pr=gl.createProgram();
  gl.attachShader(pr,sh(gl.VERTEX_SHADER,'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}'));
  gl.attachShader(pr,sh(gl.FRAGMENT_SHADER,`precision highp float;
uniform sampler2D T,B;uniform vec4 R,M;uniform vec2 C,TS;uniform float SX,SF,MB,BK;
float om(vec3 c){float mx=max(c.r,max(c.g,c.b)),mn=min(c.r,min(c.g,c.b));float sat=(mx-mn)/max(mx,.004);
 return smoothstep(.1,.2,c.r-c.b)*smoothstep(1.,1.12,c.r/max(c.g,.004))*smoothstep(.26,.4,sat);}
void main(){vec2 f=vec2(gl_FragCoord.x,C.y-gl_FragCoord.y);vec2 uv=(f-R.xy)/R.zw;vec2 q=.25/R.zw;
 vec3 a=(texture2D(T,uv+vec2(-q.x,-q.y)).rgb+texture2D(T,uv+vec2(q.x,-q.y)).rgb+texture2D(T,uv+vec2(-q.x,q.y)).rgb+texture2D(T,uv+vec2(q.x,q.y)).rgb)*.25;
 float lit=1.-smoothstep(SX-SF*.5,SX+SF*.5,f.x);
 vec2 ip=uv*TS;float inM=step(M.x,ip.x)*step(ip.x,M.z)*step(M.y,ip.y)*step(ip.y,M.w);
 if(lit<.999&&inM>.5){vec2 d=4./TS;float o=om(a);
  o=max(o,om(texture2D(T,uv+vec2(d.x,0.)).rgb));o=max(o,om(texture2D(T,uv-vec2(d.x,0.)).rgb));
  o=max(o,om(texture2D(T,uv+vec2(0.,d.y)).rgb));o=max(o,om(texture2D(T,uv-vec2(0.,d.y)).rgb));
  float l=dot(a,vec3(.3,.59,.11));a=mix(a,vec3(l*.62+.05,l*.64+.055,l*.68+.06),o*(1.-lit));}
 if(MB>0.){vec3 bg=texture2D(B,vec2(f.x*BK/1080.,(1300.+(f.y-C.y*.5)*BK)/2600.)).rgb;
  float w=step(0.,uv.y)*step(uv.y,1.)*smoothstep(0.,.2,min(uv.y,1.-uv.y));a=mix(bg,a,w);}
 gl_FragColor=vec4(a,1.);}`));
  gl.linkProgram(pr); gl.useProgram(pr);
  const b=gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER,b); gl.bufferData(gl.ARRAY_BUFFER,new Float32Array([-1,-1,1,-1,-1,1,1,1]),gl.STATIC_DRAW);
  const loc=gl.getAttribLocation(pr,'p'); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc,2,gl.FLOAT,false,0,0);
  const tx=gl.createTexture(); gl.bindTexture(gl.TEXTURE_2D,tx);
  [[gl.TEXTURE_MIN_FILTER,gl.LINEAR],[gl.TEXTURE_MAG_FILTER,gl.LINEAR],[gl.TEXTURE_WRAP_S,gl.CLAMP_TO_EDGE],[gl.TEXTURE_WRAP_T,gl.CLAMP_TO_EDGE]].forEach(([k,v])=>gl.texParameteri(gl.TEXTURE_2D,k,v));
  for(const n of ['R','M','C','TS','SX','SF','MB','BK','T','B']) U[n]=gl.getUniformLocation(pr,n);
  gl.uniform1i(U.T,0); gl.uniform1i(U.B,1);
  if(false){ const bt=gl.createTexture(); gl.activeTexture(gl.TEXTURE1); gl.bindTexture(gl.TEXTURE_2D,bt);
    [[gl.TEXTURE_MIN_FILTER,gl.LINEAR],[gl.TEXTURE_MAG_FILTER,gl.LINEAR],[gl.TEXTURE_WRAP_S,gl.CLAMP_TO_EDGE],[gl.TEXTURE_WRAP_T,gl.CLAMP_TO_EDGE]].forEach(([k,v])=>gl.texParameteri(gl.TEXTURE_2D,k,v));
    gl.activeTexture(gl.TEXTURE0);
    bgImg.decode().then(()=>{ gl.activeTexture(gl.TEXTURE1); gl.bindTexture(gl.TEXTURE_2D,bt); gl.texImage2D(gl.TEXTURE_2D,0,gl.RGB,gl.RGB,gl.UNSIGNED_BYTE,bgImg); gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D,tx); bgUp=true; dirty=true; },()=>{}); }
  if(!gl.getProgramParameter(pr,gl.LINK_STATUS)) g2=null;
} else g2=cv.getContext('2d');
function size(){ draw.hd=true; W=cv.clientWidth; H=cv.clientHeight; dpr=Math.min(devicePixelRatio||1, MOB?2:1.5, 2880/Math.max(W,1)); for(const c of [cv,hud]){c.width=Math.round(W*dpr); c.height=Math.round(H*dpr);} dirty=true; }
new ResizeObserver(size).observe(cv); size();
function pan(p){ let t=Math.min(1,Math.max(0,(p-.04)/.58)); return t*t*(3-2*t); }
function lay(){ const s=Math.max(W/IW,H/IH), k=(W/H<1)?pan(IZI.p):.5; return [s,(W-IW*s)*k,(H-IH*s)/2]; }
function rect(){ const [s,ox,oy]=lay(); return [ox*dpr,oy*dpr,IW*s*dpr,IH*s*dpr,s]; }
// sweep position in image pixels, from p .06 to about .44
const SW=[1850,3840], SOFT=3840*.06, MASK=[1800,900,3840,2060];
function sweep(p){ let t=Math.min(1,Math.max(0,(p-.06)/(.44*.85))); t=t*t*(3-2*t); return [SW[0]+t*(SW[1]-SW[0]),t]; }
let texFrom=null;
function paint(p){
  const live=vid.readyState>=2, srcEl=live?vid:poster; if(!live&&!poster.complete) return false;
  const [x,y,w,hh,s]=rect(), [sx,t]=sweep(p);
  if(!gl){ if(MOB&&bgImg.complete&&bgImg.naturalWidth){ const k=cv.width/1080; g2.drawImage(bgImg,0,cv.height/2-1300*k,cv.width,2600*k); } g2.drawImage(srcEl,x,y,w,hh); return true; }
  if(fresh||!live||!paint.up){ try{ gl.texImage2D(gl.TEXTURE_2D,0,gl.RGB,gl.RGB,gl.UNSIGNED_BYTE,srcEl); paint.up=live; fresh=!rvfc; }catch(e){ return false; } }
  gl.viewport(0,0,cv.width,cv.height);
  gl.uniform4f(U.R,x,y,w,hh); gl.uniform2f(U.C,cv.width,cv.height); gl.uniform2f(U.TS,IW,IH); gl.uniform4f(U.M,MASK[0],MASK[1],MASK[2],MASK[3]);
  gl.uniform1f(U.SX,t>=1?1e6:x+sx*s*dpr); gl.uniform1f(U.SF,SOFT*s*dpr); gl.uniform1f(U.MB,0); gl.uniform1f(U.BK,1080/Math.max(1,cv.width));
  gl.drawArrays(gl.TRIANGLE_STRIP,0,4); return true;
}

let t0=performance.now();
function draw(now){
  const p=IZI.p, t=IZI.reduce?0:(now-t0)/1000;
  const vis=journey.getBoundingClientRect().bottom>0;
  wantPlay(vis && !document.hidden);
  if(vis){
    const moving=playing&&vid.readyState>=2&&fresh;
    if(dirty || moving || p!==draw.pp){ if(paint(p)) dirty=false; draw.pp=p; }
    const anim=p>.6&&p<.9;
    if(p!==draw.hp || draw.hd || (anim && now-(draw.ht||0)>40)){ drawHud(p,t); draw.hp=p; draw.ht=now; draw.hd=false; }
  }
  requestAnimationFrame(draw);
}
function rr(x,y,w,hh,r){ h.beginPath(); h.moveTo(x+r,y); h.arcTo(x+w,y,x+w,y+hh,r); h.arcTo(x+w,y+hh,x,y+hh,r); h.arcTo(x,y+hh,x,y,r); h.arcTo(x,y,x+w,y,r); h.closePath(); }
function glass(x,y,w,hh,a,hi){ rr(x,y,w,hh,12); h.fillStyle=hi?`rgba(255,106,26,${.16*a})`:`rgba(2,16,36,${.62*a})`; h.fill(); h.strokeStyle=hi?`rgba(255,130,60,${.8*a})`:`rgba(255,255,255,${.14*a})`; h.lineWidth=1; h.stroke(); }
const BOX=[3300,1150];
function boxPos(p){ const [s,ox,oy]=lay(); return [ox+BOX[0]*s, oy+BOX[1]*s]; }
function drawShipUI(a,t,p){
  const mob=W<700; h.save(); h.textBaseline='middle';
  const [tgx,tgy]=boxPos(p);
  const cw=mob?Math.min(340,W-28):300, ch=mob?196:228;
  const cx=mob?(W-cw)/2:Math.min(W-cw-32,tgx+W*.17), cy=mob?Math.min(H-ch-84,Math.max(tgy+60,H*.58)):Math.max(96,Math.min(H-ch-40,tgy-ch*.85));
  h.strokeStyle=`rgba(255,150,80,${.7*a})`; h.setLineDash([3,4]); h.beginPath(); h.moveTo(tgx,tgy); h.lineTo(mob?cx+cw/2:cx,mob?cy:cy+34); h.stroke(); h.setLineDash([]);
  h.fillStyle=`rgba(255,120,40,${a})`; h.beginPath(); h.arc(tgx,tgy,4,0,7); h.fill(); h.strokeStyle=`rgba(255,120,40,${(1-(t*.8%1))*a})`; h.beginPath(); h.arc(tgx,tgy,6+(t*.8%1)*20,0,7); h.stroke();
  glass(cx,cy,cw,ch,a);
  h.fillStyle=`rgba(255,106,26,${a})`; h.font='600 11px Inter,sans-serif'; h.fillText('CARGA CONSOLIDADA',cx+18,cy+24);
  h.font=`600 ${mob?16:18}px Archivo,Inter,sans-serif`; h.fillStyle=`rgba(255,255,255,${a})`; h.fillText('Tu carga IZIPRIME',cx+18,cy+48);
  h.font='400 12px Inter,sans-serif'; h.fillStyle=`rgba(170,185,190,${a})`; h.fillText('Vía aérea · Miami → Colombia',cx+18,cy+68);
  const st=[['Recibido en Miami',2],['Consolidado',2],['En vuelo a Colombia',1],['Entrega en tu puerta',0]], gap=mob?26:32, y0=cy+(mob?98:104);
  st.forEach(([s,k],i)=>{ const y=y0+i*gap; h.fillStyle=k===2?`rgba(255,106,26,${a})`:k===1?`rgba(255,106,26,${(.5+.5*Math.sin(t*4))*a})`:`rgba(255,255,255,${.25*a})`; h.beginPath(); h.arc(cx+24,y,5,0,7); h.fill();
    if(i<3){ h.fillStyle=`rgba(255,255,255,${.18*a})`; h.fillRect(cx+23.5,y+7,1,gap-14); }
    h.font=`${k===1?600:400} 13px Inter,sans-serif`; h.fillStyle=`rgba(230,238,242,${(k?1:.55)*a})`; h.fillText(s,cx+40,y); });
  h.textBaseline='alphabetic'; h.restore();
}
function bracket(x,y,s,dx,dy){ h.beginPath(); h.moveTo(x+dx*s,y); h.lineTo(x,y); h.lineTo(x,y+dy*s); h.stroke(); }
function drawHud(p,t){
  h.setTransform(dpr,0,0,dpr,0,0); h.clearRect(0,0,W,H);
  if(drawHud.vk!==W+'x'+H){ drawHud.vk=W+'x'+H; const vg=h.createRadialGradient(W/2,H*.55,Math.min(W,H)*.25,W/2,H/2,Math.max(W,H)*.75); vg.addColorStop(0,'rgba(2,10,28,0)'); vg.addColorStop(1,'rgba(2,10,28,.28)'); drawHud.vg=vg; } h.fillStyle=drawHud.vg; h.fillRect(0,0,W,H);
  const hA=ss(.03,.08,p)*(1-ss(.86,.9,p));
  if(hA>.01){
    h.strokeStyle=`rgba(255,255,255,${.5*hA})`; h.lineWidth=1.2; const m=W<700?14:28, s=W<700?16:26, top=W<700?150:96;
    bracket(m,top,s,1,1); bracket(W-m,top,s,-1,1); bracket(m,H-m,s,1,-1); bracket(W-m,H-m,s,-1,-1);
    h.font='500 11px Inter,sans-serif'; h.fillStyle=`rgba(220,232,240,${.75*hA})`; h.textBaseline='top';
    const seg = p<.35?'01 · ESTADOS UNIDOS → COLOMBIA': p<.63?'02 · CARGA CONSOLIDADA EN RUTA':'03 · TU CARGA IZIPRIME';
    h.font='600 12px Inter,sans-serif'; const tw=h.measureText(seg).width, px=m+s+4, ph=30;
    rr(px,top-8,tw+32,ph,15); const gg=h.createLinearGradient(0,top-8,0,top-8+ph); gg.addColorStop(0,`rgba(255,255,255,${.30*hA})`); gg.addColorStop(1,`rgba(120,160,210,${.22*hA})`);
    h.fillStyle=`rgba(8,34,78,${.42*hA})`; h.fill(); h.fillStyle=gg; h.fill(); h.strokeStyle=`rgba(255,255,255,${.45*hA})`; h.lineWidth=1; h.stroke();
    h.fillStyle=`rgba(255,255,255,${hA})`; h.fillText(seg, px+16, top-8+ (ph-12)/2 );
    
    const bw=Math.min(260,W*.4), bx=W-m-bw, by=H-m-26; const barA=W<700?0:1; if(barA>.01){ h.save(); h.globalAlpha=barA; h.fillStyle=`rgba(255,255,255,${.18*hA})`; h.fillRect(bx,by,bw,2); h.fillStyle=`rgba(255,106,26,${hA})`; h.fillRect(bx,by,bw*ss(0,.9,p),2);
    h.textBaseline='bottom'; h.fillStyle=`rgba(220,232,240,${.75*hA})`; h.fillText('RECORRIDO '+Math.round(ss(0,.9,p)*100)+'%', bx, by-6); h.textBaseline='alphabetic'; h.restore(); }
      }
  const uiA=ss(.63,.69,p)*(1-ss(.84,.88,p)); if(uiA>.01) drawShipUI(uiA,t,p);
  const wA=ss(.8,.9,p); if(wA>.01){ h.save(); h.globalCompositeOperation='lighter'; const gg=h.createRadialGradient(W/2,H*.5,0,W/2,H*.5,Math.max(W,H)*.45); gg.addColorStop(0,`rgba(255,150,60,${.18*wA})`); gg.addColorStop(1,'rgba(255,150,60,0)'); h.fillStyle=gg; h.fillRect(0,0,W,H); h.restore(); }
}
requestAnimationFrame(draw);
}
