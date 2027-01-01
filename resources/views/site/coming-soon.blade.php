<!DOCTYPE html>
<html lang="es-CO">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Próximamente | IZIPRIME Logistics — Casillero en Miami y envíos EE.UU. a Colombia</title>
        <meta
            name="description"
            content="Muy pronto estrenamos la nueva experiencia digital de IZIPRIME Logistics. Casillero gratis en Miami, consolidación sin costo y envíos aéreos puerta a puerta a Colombia."
        >
        <meta name="robots" content="noindex, nofollow">
        <meta name="theme-color" content="#030d1f">
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('favicon.png') }}">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;800&family=Inter:wght@400;500;600&display=swap"
            rel="stylesheet"
        >

        <link rel="stylesheet" href="{{ asset('site/css/coming-soon.css') }}?v={{ filemtime(public_path('site/css/coming-soon.css')) }}">
    </head>
    <body>
        @include('site.partials.logo-symbol')

        <div id="cs-stage" aria-hidden="true" data-media-base="{{ asset('media/hero') }}">
            <canvas id="cs-gl"></canvas>
            <canvas id="cs-hud"></canvas>
            <div class="cs-scrim"></div>
        </div>

        <div class="cs-shell">
            <header class="cs-bar">
                <a class="cs-word" href="{{ route('home') }}" aria-label="IZIPRIME Logistics">
                    <svg class="lg cs-lg-bar" viewBox="-2 -2 254 80" role="img" aria-label="IZIPRIME Logistics">
                        <use href="#izilogo"/>
                    </svg>
                </a>

                <nav class="cs-nav" aria-label="Contacto directo">
                    <span class="cs-live">
                        <i class="cs-dot" aria-hidden="true"></i>
                        Operación activa · Nueva web en pista
                    </span>

                    <a
                        class="ib"
                        href="https://wa.me/573017116323"
                        target="_blank"
                        rel="noopener"
                        aria-label="Escríbenos por WhatsApp"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                            <path d="M4 20l1.3-3.8A8 8 0 1 1 8 19z"/>
                            <path
                                d="M9 9.5c.3 2 2.2 4.1 4.6 4.8l1.2-1.2 1.8.8c-.2 1.2-1.1 2-2.3 1.9-3.3-.3-6.5-3.4-6.9-6.7-.1-1.2.7-2.1 1.9-2.3l.8 1.8z"
                                fill="currentColor"
                                stroke="none"
                            />
                        </svg>
                    </a>

                    <a
                        class="cs-top-cta"
                        href="https://wa.me/573017116323"
                        target="_blank"
                        rel="noopener"
                    >
                        Hablar con un asesor ↗
                    </a>
                </nav>
            </header>

            <main class="cs-main">
                <section class="cs-copy" aria-label="Anuncio de lanzamiento">
                    <p class="cs-kicker">Próximamente · Nueva plataforma digital</p>

                    <h1 class="cs-title">
                        Tu puente aéreo de EE.UU. a <span class="o">Colombia</span> estrena experiencia.
                    </h1>

                    <p class="cs-lead">
                        Estamos preparando nuestro nuevo portal para que abras tu casillero gratis en Miami,
                        consolides tus compras sin costo y sigas tu carga en tiempo real con la fuerza de más
                        de 15 años de experiencia logística.
                    </p>

                    <div
                        class="cs-countdown"
                        id="cs-countdown"
                        @if ($launchAtIso)
                            data-launch-at="{{ $launchAtIso }}"
                        @endif
                        hidden
                        aria-label="Cuenta regresiva para el lanzamiento"
                    >
                        <div class="cs-cd-cell">
                            <b id="cs-days">00</b>
                            <span>Días</span>
                        </div>
                        <div class="cs-cd-cell">
                            <b id="cs-hours">00</b>
                            <span>Horas</span>
                        </div>
                        <div class="cs-cd-cell">
                            <b id="cs-mins">00</b>
                            <span>Minutos</span>
                        </div>
                        <div class="cs-cd-cell">
                            <b id="cs-secs">00</b>
                            <span>Segundos</span>
                        </div>
                    </div>

                    <div class="cs-flight" aria-label="Estado operativo de la ruta">
                        <div class="cs-flight-head">
                            <span>Estado de operación</span>
                            <span class="cs-flight-route">Miami (MIA) <i>✈</i> Colombia (BOG)</span>
                        </div>

                        <div class="cs-bar-track" aria-hidden="true">
                            <div class="cs-bar-fill" id="cs-bar-fill"></div>
                        </div>

                        <div class="cs-stages" role="group" aria-label="Etapas de servicio">
                            <button
                                type="button"
                                class="cs-stage-btn"
                                data-prog="28%"
                                data-note="Nuestras bodegas en Doral, Miami (FL 33166) continúan recibiendo compras y mercancía con normalidad."
                            >
                                <small>01 · Activo</small>
                                <b>Bodega Miami</b>
                            </button>

                            <button
                                type="button"
                                class="cs-stage-btn"
                                data-prog="54%"
                                data-note="Agrupamos tus compras de múltiples tiendas de EE.UU. en un solo despacho sin costo adicional."
                            >
                                <small>02 · Sin costo</small>
                                <b>Consolidación</b>
                            </button>

                            <button
                                type="button"
                                class="cs-stage-btn"
                                data-prog="78%"
                                data-note="Despachos aéreos frecuentes con entrega puerta a puerta en toda Colombia de 8 a 10 días hábiles."
                            >
                                <small>03 · 8–10 días</small>
                                <b>Vuelo directo</b>
                            </button>

                            <button
                                type="button"
                                class="cs-stage-btn on"
                                data-prog="94%"
                                data-note="Afinando los últimos detalles de nuestra nueva plataforma web para emprendedores e importadores."
                            >
                                <small>04 · En pista</small>
                                <b>Nueva Web</b>
                            </button>
                        </div>

                        <p class="cs-stage-note" id="cs-stage-note">
                            Afinando los últimos detalles de nuestra nueva plataforma web para emprendedores e importadores.
                        </p>
                    </div>

                    <div class="cs-chips">
                        <span><i>✓</i> Casillero gratis en Miami</span>
                        <span><i>✓</i> Envío mínimo 15 lbs</span>
                        <span><i>✓</i> Pago tras confirmar peso real</span>
                    </div>
                </section>

                <aside class="cs-panel" aria-label="Atención prioritaria y rastreo">
                    <div class="cs-tabs" role="tablist" aria-label="Opciones rápidas">
                        <button type="button" role="tab" id="cs-t1" aria-selected="true" aria-controls="cs-p1">
                            Abrir casillero / Cotizar
                        </button>
                        <button type="button" role="tab" id="cs-t2" aria-selected="false" aria-controls="cs-p2">
                            Rastrear envío
                        </button>
                    </div>

                    <form class="cs-pane" id="cs-p1" role="tabpanel" aria-labelledby="cs-t1" autocomplete="off">
                        <h2>Atención <span class="o">prioritaria</span></h2>
                        <p>
                            ¿Quieres empezar a importar hoy mismo? Abre tu casillero gratis o cotiza tu carga
                            directamente con nuestro equipo mientras despega el nuevo sitio.
                        </p>

                        <div class="cs-fields">
                            <div class="cs-field">
                                <label for="cs-topic">¿Cómo podemos ayudarte?</label>
                                <select id="cs-topic">
                                    <option value="Abrir mi casillero gratis en Miami">Abrir mi casillero gratis en Miami</option>
                                    <option value="Cotizar envío comercial (+15 lbs)">Cotizar envío comercial (+15 lbs)</option>
                                    <option value="Consultar categoría de mercancía">Consultar categoría de mercancía</option>
                                    <option value="Hablar con un asesor logístico">Hablar con un asesor logístico</option>
                                </select>
                            </div>

                            <div class="cs-field">
                                <label for="cs-name">Tu nombre o empresa (opcional)</label>
                                <input id="cs-name" type="text" placeholder="Ej. Valentina Gómez / Tienda Nova">
                            </div>

                            <div class="cs-field">
                                <label for="cs-city">Ciudad de entrega en Colombia (opcional)</label>
                                <input id="cs-city" type="text" placeholder="Ej. Bogotá, Medellín, Cali, Barranquilla">
                            </div>
                        </div>

                        <div class="cs-actions">
                            <a
                                class="btn acc"
                                id="cs-wa-btn"
                                href="https://wa.me/573017116323"
                                target="_blank"
                                rel="noopener"
                            >
                                Continuar por WhatsApp ↗
                            </a>
                        </div>
                    </form>

                    <form
                        class="cs-pane"
                        id="cs-p2"
                        name="form1"
                        method="post"
                        action="https://cbone.controlbox.net/iziprimeandlogistics/cbone/app/rastreo/rastreo.asp"
                        target="_blank"
                        role="tabpanel"
                        aria-labelledby="cs-t2"
                        autocomplete="off"
                        hidden
                    >
                        <h2>Rastrea tu <span class="o">carga</span></h2>
                        <p>
                            Si ya tienes mercancía viajando con IZIPRIME, consulta el estado actualizado de tu guía
                            o escríbenos para asistencia inmediata.
                        </p>

                        <input type="hidden" name="ffw" value="00001">

                        <div class="cs-fields">
                            <div class="cs-field">
                                <label for="cs-guide">Número de guía o envío</label>
                                <input
                                    id="cs-guide"
                                    name="nrogui"
                                    type="text"
                                    placeholder="Ej. BOG0168108039"
                                    required
                                >
                            </div>
                        </div>

                        <div class="cs-actions">
                            <button
                                class="btn acc"
                                id="cs-track-btn"
                                type="submit"
                                name="Submit"
                                value="Rastrear"
                            >
                                Rastrear ahora ↗
                            </button>
                            <a
                                class="btn ghost"
                                id="cs-track-wa"
                                href="https://wa.me/573017116323"
                                target="_blank"
                                rel="noopener"
                            >
                                Consultar esta guía por WhatsApp
                            </a>
                        </div>
                    </form>

                    <div class="cs-panel-foot">
                        <span>Soporte directo: <a href="mailto:soporte@iziprime.co">soporte@iziprime.co</a></span>
                        <a href="https://www.instagram.com/iziprimeco" target="_blank" rel="noopener">@iziprimeco ↗</a>
                    </div>
                </aside>
            </main>

            <footer class="cs-foot">
                <div class="cs-foot-meta">
                    <p>© {{ date('Y') }} IZIPRIME, INC. Todos los derechos reservados.</p>
                    <span>·</span>
                    <p>5518 NW 79th Ave, Doral, FL 33166</p>
                </div>

                <div class="cs-seals" aria-label="Medios de pago y certificaciones">
                    <img
                        class="cs-pay"
                        src="{{ asset('media/logos/paypal.svg') }}"
                        alt="PayPal"
                        width="113"
                        height="30"
                        loading="lazy"
                        decoding="async"
                    >
                    <img
                        class="cs-pay"
                        src="{{ asset('media/logos/bancolombia.svg') }}"
                        alt="Bancolombia"
                        width="128"
                        height="30"
                        loading="lazy"
                        decoding="async"
                    >
                    <span class="cs-ach">ACH en EE.UU.</span>
                    <img
                        class="cs-tsa"
                        src="{{ asset('media/logos/tsa.svg') }}"
                        alt="Sello TSA"
                        width="40"
                        height="40"
                        loading="lazy"
                        decoding="async"
                    >
                </div>
            </footer>
        </div>

        <script src="{{ asset('site/js/coming-soon.js') }}?v={{ filemtime(public_path('site/js/coming-soon.js')) }}" defer></script>
    </body>
</html>
