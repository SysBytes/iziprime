<!DOCTYPE html>
<html lang="es-CO">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', 'IZIPRIME Logistics')</title>
        <meta name="robots" content="noindex">
        <meta name="theme-color" content="#0e3672">
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;800&family=Inter:wght@400;500;600&display=swap"
            rel="stylesheet"
        >

        <link rel="stylesheet" href="{{ asset('site/css/registro.css') }}?v={{ filemtime(public_path('site/css/registro.css')) }}">
    </head>
    <body>
        @include('site.partials.logo-symbol')
        @include('site.partials.flow-header')

        @yield('content')

        @include('site.partials.flow-footer')

        @stack('scripts')
    </body>
</html>
