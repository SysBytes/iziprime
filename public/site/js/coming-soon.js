/* IZIPRIME — Coming Soon: motor WebGL 4K del avión de carga, HUD táctico, cuenta regresiva y consola interactiva */
(() => {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const stage = document.getElementById('cs-stage');
    const cv = document.getElementById('cs-gl');
    const hud = document.getElementById('cs-hud');

    /* 1. Escenario WebGL + HUD aeronáutico (mismo shader de estibas iluminadas del hero principal) */
    if (stage && cv && hud) {
        const h = hud.getContext('2d');
        const MOB = Math.min(window.innerWidth, window.innerHeight) < 700 && window.innerWidth / window.innerHeight < 0.85;
        const IW = 3840;
        const IH = 2160;
        const MEDIA_BASE = (stage.dataset.mediaBase || '/media/hero').replace(/\/+$/, '') + '/';
        const VS = MOB
            ? 'plane_d25'
            : (window.innerWidth * Math.min(window.devicePixelRatio || 1, 1.5) > 2700 ? 'plane_d4' : 'plane_d25');

        const vid = document.createElement('video');
        Object.assign(vid, {
            muted: true,
            loop: true,
            playsInline: true,
            preload: 'auto',
        });
        vid.setAttribute('muted', '');
        vid.setAttribute('playsinline', '');
        vid.style.cssText = 'position:fixed;width:1px;height:1px;opacity:0;pointer-events:none;left:0;top:0';
        vid.src = MEDIA_BASE + VS + '.mp4';
        document.body.appendChild(vid);

        const poster = new Image();
        let dirty = true;
        let fresh = true;
        poster.src = MEDIA_BASE + VS + '.jpg';
        poster.decode().then(() => { dirty = true; }, () => {});

        let playing = false;
        const syncPlay = (want) => {
            if (reduce) want = false;
            if (want && !playing) {
                playing = true;
                vid.play().catch(() => { playing = false; });
            } else if (!want && playing) {
                playing = false;
                vid.pause();
            }
        };

        vid.addEventListener('loadeddata', () => {
            dirty = true;
            fresh = true;
        });

        const rvfc = 'requestVideoFrameCallback' in HTMLVideoElement.prototype;
        if (rvfc) {
            const onFrame = () => {
                fresh = true;
                vid.requestVideoFrameCallback(onFrame);
            };
            vid.requestVideoFrameCallback(onFrame);
        }

        const gl = cv.getContext('webgl', {
            alpha: false,
            antialias: false,
            premultipliedAlpha: false,
            preserveDrawingBuffer: false,
        });
        let g2 = null;
        const U = {};

        if (gl) {
            const compile = (type, src) => {
                const shader = gl.createShader(type);
                gl.shaderSource(shader, src);
                gl.compileShader(shader);
                return shader;
            };
            const pr = gl.createProgram();
            gl.attachShader(pr, compile(gl.VERTEX_SHADER, 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}'));
            gl.attachShader(pr, compile(gl.FRAGMENT_SHADER, `precision highp float;
uniform sampler2D T;uniform vec4 R,M;uniform vec2 C,TS;uniform float SX,SF;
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
 gl_FragColor=vec4(a,1.);}`));
            gl.linkProgram(pr);
            gl.useProgram(pr);

            const buf = gl.createBuffer();
            gl.bindBuffer(gl.ARRAY_BUFFER, buf);
            gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);
            const loc = gl.getAttribLocation(pr, 'p');
            gl.enableVertexAttribArray(loc);
            gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);

            const tx = gl.createTexture();
            gl.bindTexture(gl.TEXTURE_2D, tx);
            [
                [gl.TEXTURE_MIN_FILTER, gl.LINEAR],
                [gl.TEXTURE_MAG_FILTER, gl.LINEAR],
                [gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE],
                [gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE],
            ].forEach(([k, v]) => gl.texParameteri(gl.TEXTURE_2D, k, v));

            ['R', 'M', 'C', 'TS', 'SX', 'SF', 'T'].forEach((name) => {
                U[name] = gl.getUniformLocation(pr, name);
            });
            gl.uniform1i(U.T, 0);
        } else {
            g2 = cv.getContext('2d');
        }

        let W = 0;
        let H = 0;
        let dpr = 1;
        const resize = () => {
            W = cv.clientWidth;
            H = cv.clientHeight;
            dpr = Math.min(window.devicePixelRatio || 1, MOB ? 2 : 1.5, 2880 / Math.max(W, 1));
            [cv, hud].forEach((el) => {
                el.width = Math.round(W * dpr);
                el.height = Math.round(H * dpr);
            });
            dirty = true;
        };
        new ResizeObserver(resize).observe(cv);
        resize();

        /* Parallax suave con puntero en escritorio y paneo ambiental continuo en móvil */
        let targetPanX = 0.54;
        let targetPanY = 0.5;
        let curPanX = 0.54;
        let curPanY = 0.5;

        if (!reduce) {
            window.addEventListener('pointermove', (e) => {
                if (W < 700) return;
                const nx = e.clientX / Math.max(W, 1) - 0.5;
                const ny = e.clientY / Math.max(H, 1) - 0.5;
                targetPanX = 0.54 + nx * 0.14;
                targetPanY = 0.5 + ny * 0.08;
            }, { passive: true });
        }

        const SW = [1850, 3840];
        const SOFT = 3840 * 0.07;
        const MASK = [1800, 900, 3840, 2060];
        const BOX = [3300, 1150];
        let uploadedLive = false;

        const layoutRect = (t) => {
            const scale = Math.max(W / IW, H / IH) * (W >= 700 ? 1.03 : 1);
            const px = (W / H < 1 && !reduce) ? (0.5 + 0.36 * Math.sin(t * 0.22)) : curPanX;
            const py = curPanY;
            const ox = (W - IW * scale) * px;
            const oy = (H - IH * scale) * py;
            return [ox, oy, scale];
        };

        const paintGl = (sweepNorm, ox, oy, scale) => {
            const live = vid.readyState >= 2;
            const srcEl = live ? vid : poster;
            if (!live && !poster.complete) return false;

            const rx = ox * dpr;
            const ry = oy * dpr;
            const rw = IW * scale * dpr;
            const rh = IH * scale * dpr;

            if (!gl) {
                if (g2) g2.drawImage(srcEl, rx, ry, rw, rh);
                return true;
            }

            if (fresh || !live || !uploadedLive) {
                try {
                    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, srcEl);
                    uploadedLive = live;
                    fresh = !rvfc;
                } catch {
                    return false;
                }
            }

            const sx = SW[0] + sweepNorm * (SW[1] - SW[0]);
            gl.viewport(0, 0, cv.width, cv.height);
            gl.uniform4f(U.R, rx, ry, rw, rh);
            gl.uniform2f(U.C, cv.width, cv.height);
            gl.uniform2f(U.TS, IW, IH);
            gl.uniform4f(U.M, MASK[0], MASK[1], MASK[2], MASK[3]);
            gl.uniform1f(U.SX, sweepNorm >= 0.999 ? 1e6 : rx + sx * scale * dpr);
            gl.uniform1f(U.SF, SOFT * scale * dpr);
            gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
            return true;
        };

        const bracket = (x, y, s, dx, dy) => {
            h.beginPath();
            h.moveTo(x + dx * s, y);
            h.lineTo(x, y);
            h.lineTo(x, y + dy * s);
            h.stroke();
        };

        const paintHud = (t, ox, oy, scale) => {
            if (!h) return;
            h.setTransform(dpr, 0, 0, dpr, 0, 0);
            h.clearRect(0, 0, W, H);

            const m = W < 700 ? 12 : 24;
            const s = W < 700 ? 14 : 22;
            const top = W < 700 ? 74 : 84;
            const bot = W < 700 ? H - 14 : H - 72;

            if (bot - top > 180) {
                h.strokeStyle = 'rgba(255, 255, 255, 0.28)';
                h.lineWidth = 1.15;
                bracket(m, top, s, 1, 1);
                bracket(W - m, top, s, -1, 1);
                bracket(m, bot, s, 1, -1);
                bracket(W - m, bot, s, -1, -1);
            }

            /* Baliza sutil sobre las estibas de carga en pantallas amplias */
            if (W >= 1080) {
                const bx = ox + BOX[0] * scale;
                const by = oy + BOX[1] * scale;
                if (bx > 40 && bx < W - 40 && by > 90 && by < H - 90) {
                    const pulse = reduce ? 0.45 : (t * 0.75) % 1;
                    h.fillStyle = 'rgba(255, 138, 61, 0.9)';
                    h.beginPath();
                    h.arc(bx, by, 4, 0, Math.PI * 2);
                    h.fill();

                    h.strokeStyle = `rgba(255, 138, 61, ${(1 - pulse) * 0.75})`;
                    h.lineWidth = 1.4;
                    h.beginPath();
                    h.arc(bx, by, 6 + pulse * 22, 0, Math.PI * 2);
                    h.stroke();
                }
            }
        };

        const t0 = performance.now();
        const frame = (now) => {
            const t = reduce ? 1.5 : (now - t0) / 1000;
            syncPlay(!document.hidden);

            curPanX += (targetPanX - curPanX) * 0.05;
            curPanY += (targetPanY - curPanY) * 0.05;

            /* Barrido cíclico suave de iluminación naranja sobre las estibas */
            const wave = reduce ? 1 : 0.5 - 0.5 * Math.cos(Math.min(1, t / 2.6) * Math.PI * 0.65 + Math.sin(t * 0.35) * 0.35);
            const sweepNorm = reduce ? 1 : Math.min(1, Math.max(0.18, 0.32 + 0.68 * (0.5 + 0.5 * Math.sin(t * 0.45 - 0.6))));
            void wave;

            const [ox, oy, scale] = layoutRect(t);
            const moving = playing && vid.readyState >= 2 && fresh;

            if (dirty || moving || !reduce) {
                if (paintGl(sweepNorm, ox, oy, scale)) dirty = false;
                paintHud(t, ox, oy, scale);
            }

            requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
    }

    /* 2. Cuenta regresiva en tiempo real (si el administrador definió fecha de lanzamiento) */
    const cdWrap = document.getElementById('cs-countdown');
    if (cdWrap && cdWrap.dataset.launchAt) {
        const targetMs = Date.parse(cdWrap.dataset.launchAt);
        if (!Number.isNaN(targetMs)) {
            const elD = document.getElementById('cs-days');
            const elH = document.getElementById('cs-hours');
            const elM = document.getElementById('cs-mins');
            const elS = document.getElementById('cs-secs');
            const pad = (n) => String(n).padStart(2, '0');

            const tickCountdown = () => {
                const diff = targetMs - Date.now();
                if (diff <= 0) {
                    cdWrap.hidden = true;
                    return false;
                }
                cdWrap.hidden = false;
                const totalSecs = Math.floor(diff / 1000);
                const days = Math.floor(totalSecs / 86400);
                const hours = Math.floor((totalSecs % 86400) / 3600);
                const mins = Math.floor((totalSecs % 3600) / 60);
                const secs = totalSecs % 60;

                if (elD) elD.textContent = String(days).padStart(2, '0');
                if (elH) elH.textContent = pad(hours);
                if (elM) elM.textContent = pad(mins);
                if (elS) elS.textContent = pad(secs);
                return true;
            };

            if (tickCountdown()) {
                const interval = window.setInterval(() => {
                    if (!tickCountdown()) window.clearInterval(interval);
                }, 1000);
            }
        }
    }

    /* 3. Indicador interactivo/dinámico de etapas operativas y lanzamiento */
    const stageBtns = [...document.querySelectorAll('.cs-stage-btn')];
    const stageNote = document.getElementById('cs-stage-note');
    const barFill = document.getElementById('cs-bar-fill');
    if (stageBtns.length && stageNote && barFill) {
        let activeIdx = 0;
        let userTouched = false;

        const activateStage = (idx) => {
            activeIdx = idx;
            stageBtns.forEach((btn, i) => {
                btn.classList.toggle('on', i === idx);
            });
            const current = stageBtns[idx];
            stageNote.textContent = current.dataset.note || '';
            barFill.style.setProperty('--cs-prog', current.dataset.prog || '78%');
        };

        stageBtns.forEach((btn, idx) => {
            btn.addEventListener('click', () => {
                userTouched = true;
                activateStage(idx);
            });
        });

        activateStage(3);

        if (!reduce) {
            window.setInterval(() => {
                if (userTouched || document.hidden) return;
                activateStage((activeIdx + 1) % stageBtns.length);
            }, 4600);
        }
    }

    /* 4. Consola interactiva: Pestañas (Reservar casillero / Rastrear envío) y enlaces dinámicos a WhatsApp */
    const tab1 = document.getElementById('cs-t1');
    const tab2 = document.getElementById('cs-t2');
    const pane1 = document.getElementById('cs-p1');
    const pane2 = document.getElementById('cs-p2');

    if (tab1 && tab2 && pane1 && pane2) {
        const switchTab = (which) => {
            const first = which === 1;
            tab1.setAttribute('aria-selected', String(first));
            tab2.setAttribute('aria-selected', String(!first));
            pane1.hidden = !first;
            pane2.hidden = first;
        };
        tab1.addEventListener('click', () => switchTab(1));
        tab2.addEventListener('click', () => switchTab(2));
    }

    const nameInput = document.getElementById('cs-name');
    const topicSelect = document.getElementById('cs-topic');
    const cityInput = document.getElementById('cs-city');
    const waBtn = document.getElementById('cs-wa-btn');

    const updateLeadWhatsApp = () => {
        if (!waBtn) return;
        const name = nameInput?.value.trim();
        const topic = topicSelect?.value || 'Abrir mi casillero gratis en Miami';
        const city = cityInput?.value.trim();

        const parts = ['Hola IZIPRIME, vi su nueva web en lanzamiento.'];
        parts.push(`Interés: ${topic}.`);
        if (name) parts.push(`Nombre/Empresa: ${name}.`);
        if (city) parts.push(`Ciudad destino: ${city}.`);

        waBtn.href = 'https://wa.me/573017116323?text=' + encodeURIComponent(parts.join(' '));
    };

    [nameInput, topicSelect, cityInput].forEach((el) => {
        el?.addEventListener('input', updateLeadWhatsApp);
        el?.addEventListener('change', updateLeadWhatsApp);
    });
    updateLeadWhatsApp();

    const guideInput = document.getElementById('cs-guide');
    const trackWaBtn = document.getElementById('cs-track-wa');

    const updateTrackWhatsApp = () => {
        if (!trackWaBtn) return;
        const guide = guideInput?.value.trim();
        const msg = guide
            ? `Hola IZIPRIME, quiero consultar el estado de mi guía ${guide}.`
            : 'Hola IZIPRIME, quiero consultar el estado de mi envío en curso.';
        trackWaBtn.href = 'https://wa.me/573017116323?text=' + encodeURIComponent(msg);
    };

    guideInput?.addEventListener('input', updateTrackWhatsApp);
    updateTrackWhatsApp();

    document.getElementById('cs-p1')?.addEventListener('submit', (e) => e.preventDefault());
    document.getElementById('cs-p2')?.addEventListener('submit', (e) => {
        if (!guideInput) return;
        guideInput.value = guideInput.value.trim();
        if (!guideInput.value) {
            e.preventDefault();
            guideInput.focus();
        }
    });
})();
