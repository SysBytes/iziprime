@php
    $logoUrl = match (true) {
        file_exists(public_path('logo-iziprime.png')) => asset('logo-iziprime.png'),
        file_exists(public_path('images/iziprime-logo.png')) => asset('images/iziprime-logo.png'),
        file_exists(public_path('images/iziprime-logo.svg')) => asset('images/iziprime-logo.svg'),
        file_exists(public_path('images/iziprime-logo.webp')) => asset('images/iziprime-logo.webp'),
        default => null,
    };
    $isAuthPage = request()->routeIs('*.auth.*');
@endphp

<div
    style="{{ $isAuthPage
        ? 'display: inline-flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.45rem; white-space: nowrap;'
        : 'display: inline-flex; align-items: center; gap: 0.625rem; white-space: nowrap;' }}"
>
    @if ($logoUrl !== null)
        <img
            src="{{ $logoUrl }}"
            alt="IZIPrime Logistics"
            style="height: {{ $isAuthPage ? '2.75rem' : '2rem' }}; width: auto; max-width: 100%; object-fit: contain; display: block;"
        >
    @else
        <span style="font-size: 1.05rem; font-weight: 700; letter-spacing: -0.02em; color: #0f172a; line-height: 1;">
            IZIPrime
        </span>
    @endif

    <span
        style="font-size: 0.72rem; font-weight: 600; color: #4338ca; background-color: #eef2ff; border: 1px solid #c7d2fe; border-radius: 9999px; padding: 0.175rem 0.55rem; line-height: 1.1;"
    >
        Mi Casillero
    </span>
</div>
