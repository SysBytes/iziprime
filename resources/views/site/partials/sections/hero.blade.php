<section id="journey" aria-label="Recorrido de tu carga" data-media-base="{{ asset('media/hero') }}">
    <div id="stage">
        <canvas id="gl" aria-hidden="true"></canvas>
        <canvas id="hud" aria-hidden="true"></canvas>

        <div class="ov" id="logo">
            <h1 class="hlogo">
                <svg class="lg lg-hero" viewBox="-2 -2 254 80" role="img" aria-label="IZIPRIME Logistics">
                    <use href="#izilogo"/>
                </svg>
                <span class="sr">IZIPRIME Logistics: casillero en Miami y envíos de Estados Unidos a Colombia</span>
            </h1>
            <p>Tu aliado logístico experto para importar desde Estados Unidos</p>
            <div class="hint">Desliza para seguir tu carga<span></span></div>
        </div>

        <div class="cap" id="c1">
            <h2>15 años conectando EE.UU. y <span class="o">Colombia</span></h2>
            <p>La fuerza logística que tu emprendimiento necesita.</p>
        </div>

        <div class="cap" id="c2">
            <h2>De nuestro casillero en <span class="o">Miami</span> a la puerta de tu negocio</h2>
            <p>Consolidamos tus compras de cualquier tienda de EE.UU. y llegan por vía aérea en 8 a 10 días hábiles.</p>
        </div>

        <button type="button" id="skip" aria-label="Saltar la animación e ir al rastreo">
            Saltar al rastreo ↓
        </button>

        <div class="ov" id="track">
            <form
                class="panel"
                id="rastreo-panel"
                name="form1"
                method="post"
                action="https://cbone.controlbox.net/iziprimeandlogistics/cbone/app/rastreo/rastreo.asp"
                target="_blank"
                autocomplete="off"
            >
                <h2 class="ph1">Rastrea tu <span class="o">paquete</span></h2>
                <p>Escribe tu número de envío y mira en qué va tu carga.</p>

                <input type="hidden" name="ffw" value="00001">

                <div class="row">
                    <label for="guia" class="sr">Número de envío</label>
                    <input
                        id="guia"
                        name="nrogui"
                        type="text"
                        placeholder="Número de envío"
                        required
                    >
                    <button class="btn acc" id="go" type="submit" name="Submit" value="Rastrear">
                        Rastrear
                    </button>
                </div>

                <div class="small">Te llevamos al rastreo de IZIPRIME.</div>

                <div class="links">
                    <a href="{{ route('site.register') }}">Abre tu casillero gratis</a>
                    <a href="https://wa.me/573017116323" target="_blank" rel="noopener">Habla con un asesor</a>
                </div>
            </form>
        </div>
    </div>
</section>
