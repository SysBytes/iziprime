<header class="bar" id="bar">
    <a class="word" href="#top" aria-label="IZIPRIME, inicio">
        <svg class="lg lg-bar" viewBox="-2 -2 254 80" role="img" aria-label="IZIPRIME Logistics">
            <use href="#izilogo"/>
        </svg>
    </a>

    <div class="pill" id="pill" role="navigation" aria-label="Secciones">
        <a class="on" href="#journey" data-go="track">Rastreo</a>
        <a href="#servicios">Servicios</a>
        <a href="#como-funciona">Cómo funciona</a>
        <a href="#preguntas">Preguntas</a>
    </div>

    <nav>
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
        <a class="btn acc" href="{{ route('site.register') }}">Abre tu casillero</a>
    </nav>
</header>
