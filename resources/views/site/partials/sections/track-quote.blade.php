<section class="tq" id="rastrea">
    <div class="wrap">
        <div>
            <h2 class="t">Rastrea o cotiza <span class="o">tu envío.</span></h2>
            <p class="lead">Envío mínimo de 15 lbs. Pagas por ACH en EE.UU., PayPal o Bancolombia, después de confirmar el peso final.</p>

            <div class="tstates">
                <p class="tsh">¿Qué significa cada estado de tu paquete?</p>
                <ol>
                    <li>
                        <span class="tsi">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M3 4h2l2.4 11h10.2L20 7H6.2"/>
                                <circle cx="9" cy="19" r="1.5"/>
                                <circle cx="17" cy="19" r="1.5"/>
                            </svg>
                        </span>
                        <div>
                            <b>Envío IZIPRIME</b>
                            <p>Creamos tu envío.</p>
                        </div>
                    </li>

                    <li>
                        <span class="tsi">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M3 8l9-5 9 5-9 5-9-5zM3 8v8l9 5 9-5V8M12 13v8"/>
                            </svg>
                        </span>
                        <div>
                            <b>Consolidado</b>
                            <p>Pallet listo para entregar a la aerolínea.</p>
                        </div>
                    </li>

                    <li>
                        <span class="tsi">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M2 16l20-8-6 12-3-5-5-1z"/>
                            </svg>
                        </span>
                        <div>
                            <b>Aerolínea</b>
                            <p>Tu carga está en manos del operador aéreo.</p>
                        </div>
                    </li>

                    <li>
                        <span class="tsi">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/>
                                <path d="M8.5 12l2.5 2.5 4.5-5"/>
                            </svg>
                        </span>
                        <div>
                            <b>Aduana</b>
                            <p>En proceso con la entidad aduanera; el tiempo varía según la operación.</p>
                        </div>
                    </li>

                    <li>
                        <span class="tsi">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M3 21V9l9-5 9 5v12"/>
                                <path d="M7 21v-8h10v8M7 17h10"/>
                            </svg>
                        </span>
                        <div>
                            <b>Bodega Bogotá</b>
                            <p>Tu carga se prepara para la entrega final.</p>
                        </div>
                    </li>
                </ol>
            </div>
        </div>

        <div class="card">
            <div class="tabs" role="tablist">
                <button type="button" role="tab" id="t1" aria-selected="true">Rastrear</button>
                <button type="button" role="tab" id="t2" aria-selected="false">Cotizar</button>
            </div>

            <form
                class="tabp"
                id="p1"
                name="form1"
                method="post"
                action="https://cbone.controlbox.net/iziprimeandlogistics/cbone/app/rastreo/rastreo.asp"
                target="_blank"
                autocomplete="off"
            >
                <input type="hidden" name="ffw" value="00001">
                <label for="guia2">Número de envío</label>
                <input
                    id="guia2"
                    name="nrogui"
                    type="text"
                    placeholder="Escribe tu número de envío"
                    required
                >
                <button class="btn acc" type="submit" name="Submit" value="Rastrear">
                    Rastrear ahora
                </button>
            </form>

            <form class="tabp" id="p2" hidden>
                <label for="q-cat">Tipo de mercancía</label>
                <select id="q-cat"></select>

                <label for="q-lb">Peso aproximado (lbs, mínimo 15)</label>
                <input id="q-lb" type="number" min="15" placeholder="Ej. 40">

                <label for="q-city">Ciudad de entrega</label>
                <input id="q-city" type="text" placeholder="Ej. Medellín">

                <a class="btn acc" id="q-go" href="https://wa.me/573017116323" target="_blank" rel="noopener">
                    Enviar a un asesor por WhatsApp
                </a>
            </form>
        </div>
    </div>
</section>
