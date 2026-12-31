<section class="box" id="como-funciona">
    <div class="wrap">
        <p class="kick">Cómo funciona</p>
        <h2 class="t">Así de fácil <span class="o">importas.</span></h2>

        <div class="how-pin" id="howpin">
            <div class="how" id="how">
                <div class="how-rail" role="tablist" aria-label="Pasos para importar con IZIPRIME">
                    <button class="hs" role="tab" id="ht1" aria-controls="hp1" aria-selected="true">
                        <span class="hn">01</span>
                        <svg viewBox="0 0 24 24">
                            <rect x="4" y="3" width="16" height="18" rx="2"/>
                            <path d="M8 8h8M8 12h8M8 16h5"/>
                        </svg>
                        <span class="hl">Casillero</span>
                        <i></i>
                    </button>

                    <button class="hs" role="tab" id="ht2" aria-controls="hp2" aria-selected="false" tabindex="-1">
                        <span class="hn">02</span>
                        <svg viewBox="0 0 24 24">
                            <path d="M3 4h2l2.4 11h10.2L20 7H6.2"/>
                            <circle cx="9" cy="19" r="1.5"/>
                            <circle cx="17" cy="19" r="1.5"/>
                        </svg>
                        <span class="hl">Compra</span>
                        <i></i>
                    </button>

                    <button class="hs key" role="tab" id="ht3" aria-controls="hp3" aria-selected="false" tabindex="-1">
                        <span class="hn">03</span>
                        <svg viewBox="0 0 24 24">
                            <path d="M12 3a6 6 0 0 0-6 6v4l-2 3h16l-2-3V9a6 6 0 0 0-6-6zM10 19a2 2 0 0 0 4 0"/>
                        </svg>
                        <span class="hl">Prealerta</span>
                        <i></i>
                    </button>

                    <button class="hs" role="tab" id="ht4" aria-controls="hp4" aria-selected="false" tabindex="-1">
                        <span class="hn">04</span>
                        <svg viewBox="0 0 24 24">
                            <path d="M3 8l9-5 9 5-9 5-9-5zM3 8v8l9 5 9-5V8M12 13v8"/>
                        </svg>
                        <span class="hl">Consolidamos</span>
                        <i></i>
                    </button>

                    <button class="hs" role="tab" id="ht5" aria-controls="hp5" aria-selected="false" tabindex="-1">
                        <span class="hn">05</span>
                        <svg viewBox="0 0 24 24">
                            <path d="M5 20h14l-2-11H7L5 20zM9 9a3 3 0 0 1 6 0"/>
                        </svg>
                        <span class="hl">Cotización</span>
                        <i></i>
                    </button>

                    <button class="hs" role="tab" id="ht6" aria-controls="hp6" aria-selected="false" tabindex="-1">
                        <span class="hn">06</span>
                        <svg viewBox="0 0 24 24">
                            <path d="M2 13l20-8-6 16-4-6-10-2zM12 15l4-6"/>
                        </svg>
                        <span class="hl">Despacho</span>
                        <i></i>
                    </button>

                    <button class="hs" role="tab" id="ht7" aria-controls="hp7" aria-selected="false" tabindex="-1">
                        <span class="hn">07</span>
                        <svg viewBox="0 0 24 24">
                            <path d="M3 11l9-7 9 7M5 10v10h14V10M10 20v-6h4v6"/>
                        </svg>
                        <span class="hl">Entrega</span>
                        <i></i>
                    </button>
                </div>

                <div class="how-stage">
                    <article class="hp on" role="tabpanel" id="hp1" aria-labelledby="ht1">
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso1.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip"><i>✓</i>Tu casillero en Miami</span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 01 <span>de 7</span></p>
                            <h3>Abre tu casillero</h3>
                            <p>Regístrate <strong>gratis</strong> en iziprime.co y obtén tu dirección de casillero en Miami.</p>
                            <ul class="hk">
                                <li>Registro sin costo</li>
                                <li>Tu propia dirección en Miami para tus compras</li>
                            </ul>
                        </div>
                    </article>

                    <article class="hp" role="tabpanel" id="hp2" aria-labelledby="ht2" hidden>
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso2.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip"><i>→</i>Envío a tu casillero</span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 02 <span>de 7</span></p>
                            <h3>Compra en EE.UU.</h3>
                            <p>Compra en tus tiendas favoritas y envía los pedidos a la dirección de tu casillero.</p>
                            <ul class="hk">
                                <li>Usa tu dirección de casillero como dirección de envío</li>
                                <li>Puedes hacer varias compras en distintas tiendas</li>
                            </ul>
                        </div>
                    </article>

                    <article class="hp" role="tabpanel" id="hp3" aria-labelledby="ht3" hidden>
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso3.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip hot">
                                    <i>✓</i>
                                    <b>Prealerta creada</b>
                                    <small>Tu paquete viene en camino</small>
                                </span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 03 <span>de 7</span> <em class="tagk">Paso clave</em></p>
                            <h3>Crea tu prealerta</h3>
                            <p>
                                Envíanos el número de rastreo (tracking) de cada compra. Con la <strong>prealerta</strong>
                                sabemos que tu paquete viene en camino y lo identificamos apenas llega a la bodega.
                            </p>
                            <ul class="hk">
                                <li>Una prealerta por cada compra</li>
                                <li>El tracking te lo da la tienda al despachar tu pedido</li>
                            </ul>
                        </div>
                    </article>

                    <article class="hp" role="tabpanel" id="hp4" aria-labelledby="ht4" hidden>
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso4.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip"><i>＋</i>Varias compras = 1 envío</span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 04 <span>de 7</span></p>
                            <h3>Consolidamos</h3>
                            <p>Agrupamos toda tu mercancía en un solo envío para que ahorres en transporte.</p>
                            <ul class="hk">
                                <li>Varias compras, un solo despacho</li>
                                <li>Consolidación en nuestra bodega en Miami</li>
                            </ul>
                        </div>
                    </article>

                    <article class="hp" role="tabpanel" id="hp5" aria-labelledby="ht5" hidden>
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso5.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip"><i>⚖</i>Peso total y valor del envío</span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 05 <span>de 7</span></p>
                            <h3>Te cotizamos</h3>
                            <p>Te informamos el peso total de tu carga y el valor del envío.</p>
                            <ul class="hk">
                                <li>Conoces el valor antes de pagar</li>
                                <li>Envíos a partir de 15 libras</li>
                            </ul>
                        </div>
                    </article>

                    <article class="hp" role="tabpanel" id="hp6" aria-labelledby="ht6" hidden>
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso6.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip">
                                    <i>✓</i>
                                    <b>Pago confirmado</b>
                                    <small>Miami → Colombia</small>
                                </span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 06 <span>de 7</span></p>
                            <h3>Pagas y despachamos</h3>
                            <p>Confirmas el pago y despachamos tu carga a la dirección que nos indiques en Colombia.</p>
                            <ul class="hk">
                                <li>Tu carga viaja por vía aérea</li>
                                <li>Tú eliges la dirección de entrega</li>
                            </ul>
                        </div>
                    </article>

                    <article class="hp" role="tabpanel" id="hp7" aria-labelledby="ht7" hidden>
                        <div class="hv" aria-hidden="true">
                            <div class="mk ill">
                                <img
                                    src="{{ asset('media/paso7.jpg') }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    width="1200"
                                    height="896"
                                >
                                <span class="chip big">
                                    <b>8 a 10</b>
                                    <small>días hábiles</small>
                                </span>
                            </div>
                        </div>
                        <div class="ht">
                            <p class="pn">Paso 07 <span>de 7</span></p>
                            <h3>Lo recibes en tu puerta</h3>
                            <p>
                                Recibes tu mercancía en un tiempo estimado de <strong>8 a 10 días hábiles</strong>,
                                en condiciones logísticas normales.
                            </p>
                            <ul class="hk">
                                <li>Entrega hasta la puerta de tu casa o negocio</li>
                                <li>En toda Colombia</li>
                            </ul>
                        </div>
                    </article>
                </div>

                <div class="how-nav">
                    <button type="button" class="hb" data-d="-1" aria-label="Paso anterior">←</button>
                    <span class="hc"><b>1</b> / 7</span>
                    <button type="button" class="hb" data-d="1" aria-label="Paso siguiente">→</button>
                </div>

                <div class="hdots" role="group" aria-label="Ir a un paso"></div>
            </div>
        </div>
    </div>
</section>
