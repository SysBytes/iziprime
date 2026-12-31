@extends('site.layouts.landing')

@push('structured-data')
    @php
        $organizationSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => 'IZIPRIME Logistics',
            'alternateName' => 'IZIPRIME',
            'url' => url('/'),
            'logo' => asset('favicon.png'),
            'slogan' => 'Tu aliado logístico experto para importar desde Estados Unidos',
            'description' => 'Casillero en Miami, consolidación y envío de carga y paquetería desde Estados Unidos hasta tu puerta en Colombia.',
            'areaServed' => [
                ['@type' => 'Country', 'name' => 'Colombia'],
                ['@type' => 'Country', 'name' => 'Estados Unidos'],
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'telephone' => '+57 301 711 6323',
                'availableLanguage' => 'es',
                'areaServed' => 'CO',
            ],
            'makesOffer' => [
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Casillero en Miami']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Envío de paquetería']],
                ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Courier internacional']],
            ],
        ];

        $faqSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => '¿Cómo funciona IZIPRIME?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Te registras gratis y recibes tu casillero. Envías tus compras a esa dirección en Miami, nosotros las consolidamos, las pesamos y te cotizamos. Pagas y comenzamos el envío. La entrega tarda de 8 a 10 días hábiles, en condiciones logísticas normales.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Qué es el casillero premium?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Es el servicio de carga desde EE.UU. a Colombia para envíos a partir de 15 libras.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Dónde están sus bodegas?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Contamos con varias bodegas en Miami. Nuestra oficina principal está en 5518 NW 79th Ave, Doral, FL 33166. La dirección exacta de tu casillero te llega al registrarte.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Es seguro enviar con IZIPRIME?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Sí. Llevamos más de 15 años conectando a Estados Unidos y Colombia.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Qué productos puedo enviar?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Casi todo lo que vende tu negocio: perfumería, ropa y calzado, suplementos, skincare, dulces y comestibles, repuestos, relojes y accesorios, y mucho más. No enviamos celulares. Si tu producto no aparece, pregúntanos.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Cómo pago mi envío?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Con transferencia a nuestra cuenta ACH en EE.UU., PayPal o transferencia Bancolombia, una vez confirmamos el peso final.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Hay costos adicionales?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'La tarifa publicada incluye el transporte hasta tu ciudad en Colombia. Solo un embalaje especial puede tener un costo adicional.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿Ustedes compran por mí?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'No. No compramos la mercancía ni buscamos proveedores; recibimos y enviamos lo que tú compras.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => '¿En qué tiendas puedo comprar?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'En cualquier tienda de EE.UU., en línea o física, o con tus proveedores actuales, siempre que pongas tu dirección de casillero al pagar.',
                    ],
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($organizationSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    <script type="application/ld+json">{!! json_encode($faqSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
    @include('site.partials.sections.hero')
    @include('site.partials.sections.about')
    @include('site.partials.sections.advantages')
    @include('site.partials.sections.backing')
    @include('site.partials.sections.services')
    @include('site.partials.sections.how-it-works')
    @include('site.partials.sections.route-map')
    @include('site.partials.sections.track-quote')
    @include('site.partials.sections.faq-cta')
@endsection
