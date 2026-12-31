@extends('site.layouts.flow')

@section('title', 'Registro recibido | IZIPRIME Logistics')

@section('content')
    <main class="rw rdone">
        <section class="rcard rok">
            <div class="rck" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <path d="M5 12.5l4.5 4.5L19 7.5"/>
                </svg>
            </div>

            <h1>¡Listo, recibimos tu registro!</h1>
            <p>
                Pronto te contactaremos con la dirección de tu casillero en Miami. Si tienes dudas,
                escríbenos y te ayudamos.
            </p>

            <div class="racts">
                <a class="rbtn" href="{{ route('home') }}">Volver al inicio</a>
                <a
                    class="rbtn ghost"
                    href="https://wa.me/573017116323"
                    target="_blank"
                    rel="noopener"
                >
                    Habla con un asesor
                </a>
            </div>
        </section>
    </main>
@endsection
