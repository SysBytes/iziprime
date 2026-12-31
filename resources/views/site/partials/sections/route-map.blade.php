<section class="sec white" id="ruta">
    <div class="wrap">
        <p class="kick">Nuestra ruta</p>
        <h2 class="t">De Miami a <span class="o">toda Colombia.</span></h2>
        <p class="lead">Tu carga sale de Miami y llega hasta tu puerta en Colombia. La tarifa incluye el transporte hasta tu destino.</p>

        <div class="mapw">
            <canvas id="map" aria-label="Mapa interactivo con la ruta de Miami a Colombia" role="img"></canvas>

            <div class="mapui" role="group" aria-label="Vistas del mapa">
                <button type="button" data-v="ruta" class="on">Ruta completa</button>
                <button type="button" data-v="miami">Miami</button>
                <button type="button" data-v="colombia">Colombia</button>
            </div>

            <div class="mapz">
                <button type="button" id="zin" aria-label="Acercar">+</button>
                <button type="button" id="zout" aria-label="Alejar">&minus;</button>
            </div>

            <p class="maphint" id="mhint">Arrastra para moverte · usa + y &minus; para acercar</p>

            <div class="pop" id="pop">
                <b>Casillero IZIPRIME</b>
                <span>Miami, EE.UU.</span>
                <a href="https://wa.me/573017116323" target="_blank" rel="noopener">Escríbenos</a>
            </div>
        </div>
    </div>
</section>
