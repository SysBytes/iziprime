<!DOCTYPE html>
<html lang="es-CO">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'IZIPRIME Logistics | Casillero en Miami y envíos de EE.UU. a Colombia')</title>
        <meta
            name="description"
            content="@yield('description', 'Casillero gratis en Miami, consolidación sin costo y envío de tus compras de Estados Unidos hasta tu puerta en Colombia en 8 a 10 días hábiles. Más de 15 años de experiencia.')"
        >
        <meta name="robots" content="index, follow, max-image-preview:large">
        <link rel="canonical" href="{{ url('/') }}">
        <meta name="theme-color" content="#021024">
        <meta name="author" content="IZIPRIME Logistics">
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('favicon.png') }}">

        <meta property="og:type" content="website">
        <meta property="og:locale" content="es_CO">
        <meta property="og:site_name" content="IZIPRIME Logistics">
        <meta property="og:title" content="@yield('title', 'IZIPRIME Logistics | Casillero en Miami y envíos de EE.UU. a Colombia')">
        <meta
            property="og:description"
            content="@yield('description', 'Casillero gratis en Miami, consolidación sin costo y envío de tus compras de Estados Unidos hasta tu puerta en Colombia en 8 a 10 días hábiles. Más de 15 años de experiencia.')"
        >
        <meta property="og:url" content="{{ url('/') }}">
        <meta property="og:image" content="{{ asset('media/og.jpg') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="Avión de carga en plataforma con estibas de cajas listas para embarcar">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="@yield('title', 'IZIPRIME Logistics | Casillero en Miami y envíos de EE.UU. a Colombia')">
        <meta
            name="twitter:description"
            content="@yield('description', 'Casillero gratis en Miami, consolidación sin costo y envío de tus compras de Estados Unidos hasta tu puerta en Colombia en 8 a 10 días hábiles. Más de 15 años de experiencia.')"
        >
        <meta name="twitter:image" content="{{ asset('media/og.jpg') }}">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;800&family=Inter:wght@400;500;600&display=swap"
            rel="stylesheet"
        >

        <link rel="stylesheet" href="{{ asset('site/css/base.css') }}?v={{ filemtime(public_path('site/css/base.css')) }}">
        <link rel="stylesheet" href="{{ asset('site/css/hero.css') }}?v={{ filemtime(public_path('site/css/hero.css')) }}">
        <link rel="stylesheet" href="{{ asset('site/css/components.css') }}?v={{ filemtime(public_path('site/css/components.css')) }}">
        <link rel="stylesheet" href="{{ asset('site/css/sections.css') }}?v={{ filemtime(public_path('site/css/sections.css')) }}">
        <link rel="stylesheet" href="{{ asset('site/css/light.css') }}?v={{ filemtime(public_path('site/css/light.css')) }}">

        @stack('structured-data')
    </head>
    <body>
        @include('site.partials.logo-symbol')
        @include('site.partials.header')

        <main id="top">
            @yield('content')
        </main>

        @include('site.partials.footer')

        <script src="{{ asset('site/js/map-data.js') }}?v={{ filemtime(public_path('site/js/map-data.js')) }}" defer></script>
        <script src="{{ asset('site/js/main.js') }}?v={{ filemtime(public_path('site/js/main.js')) }}" defer></script>
        <script src="{{ asset('site/js/hero.js') }}?v={{ filemtime(public_path('site/js/hero.js')) }}" defer></script>
        <script src="{{ asset('site/js/effects.js') }}?v={{ filemtime(public_path('site/js/effects.js')) }}" defer></script>
    </body>
</html>
