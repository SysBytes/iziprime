@php
    $resolvedPanel = $panel ?? null;

    if (! in_array($resolvedPanel, ['admin', 'portal'], true)) {
        try {
            $path = trim(request()->path(), '/');
            $resolvedPanel = str_starts_with($path, 'backoffice') ? 'admin' : 'portal';
        } catch (\Throwable) {
            $resolvedPanel = 'portal';
        }
    }

    $isAdminContext = $resolvedPanel === 'admin';
    $homeUrl = $isAdminContext ? url('/backoffice') : url('/');
    $homeLabel = 'Ir al inicio';
    $logoUrl = file_exists(public_path('logo-iziprime.png')) ? asset('logo-iziprime.png') : null;

    $accent = match ($accentColor ?? 'blue') {
        'amber' => [
            'bg' => '#fffbeb',
            'border' => '#fde68a',
            'text' => '#b45309',
            'ring' => '#f59e0b',
        ],
        'rose' => [
            'bg' => '#fff1f2',
            'border' => '#fecdd3',
            'text' => '#be123c',
            'ring' => '#f43f5e',
        ],
        default => [
            'bg' => '#eff6ff',
            'border' => '#bfdbfe',
            'text' => '#1d4ed8',
            'ring' => '#2563eb',
        ],
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('code') · @yield('title') — IZIPrime</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }

        :root {
            color-scheme: light;
        }

        body {
            margin: 0;
            min-height: 100dvh;
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: linear-gradient(160deg, #f8fafc 0%, #eff6ff 55%, #eef2ff 100%);
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            -webkit-font-smoothing: antialiased;
        }

        .error-card {
            width: 100%;
            max-width: 32rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 1.25rem;
            padding: 2.5rem 2rem;
            text-align: center;
            box-shadow: 0 20px 45px -20px rgba(15, 23, 42, 0.14), 0 4px 12px -4px rgba(15, 23, 42, 0.06);
        }

        .brand {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 0.45rem;
            margin-bottom: 1.75rem;
            text-decoration: none;
        }

        .brand img {
            height: 2.6rem;
            width: auto;
            max-width: 100%;
            object-fit: contain;
            display: block;
        }

        .brand-fallback {
            font-size: 1.35rem;
            font-weight: 800;
            letter-spacing: -0.025em;
            color: #0f172a;
        }

        .code-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.4rem 0.95rem;
            border-radius: 9999px;
            font-size: 0.875rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            background-color: {{ $accent['bg'] }};
            border: 1px solid {{ $accent['border'] }};
            color: {{ $accent['text'] }};
            margin-bottom: 1rem;
        }

        .code-badge svg {
            width: 1.1rem;
            height: 1.1rem;
            flex-shrink: 0;
        }

        h1 {
            margin: 0 0 0.75rem;
            font-size: 1.55rem;
            line-height: 1.25;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: #0f172a;
        }

        .message {
            margin: 0 auto 1.75rem;
            max-width: 26rem;
            font-size: 0.95rem;
            line-height: 1.6;
            color: #475569;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 2.75rem;
            padding: 0.65rem 1.25rem;
            border-radius: 0.65rem;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 150ms ease;
        }

        .btn:focus-visible {
            outline: 3px solid {{ $accent['ring'] }};
            outline-offset: 2px;
        }

        .btn-primary {
            background-color: #1d4ed8;
            color: #ffffff;
            border: 1px solid #1d4ed8;
        }

        .btn-primary:hover {
            background-color: #1e40af;
            border-color: #1e40af;
        }

        .footer-note {
            margin-top: 1.75rem;
            padding-top: 1.25rem;
            border-top: 1px solid #f1f5f9;
            font-size: 0.8rem;
            color: #94a3b8;
        }

        @media (prefers-reduced-motion: reduce) {
            .btn {
                transition: none;
            }
        }

        @media (max-width: 480px) {
            .error-card {
                padding: 2rem 1.35rem;
            }

            .actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="error-card" role="main">
        <a href="{{ $homeUrl }}" class="brand" aria-label="IZIPrime Logistics">
            @if ($logoUrl !== null)
                <img src="{{ $logoUrl }}" alt="IZIPrime Logistics">
            @else
                <span class="brand-fallback">IZIPrime Logistics</span>
            @endif
        </a>

        <div>
            <span class="code-badge">
                @yield('icon')
                <span>Error @yield('code')</span>
            </span>
        </div>

        <h1>@yield('title')</h1>

        <p class="message">@yield('message')</p>

        <div class="actions">
            <a href="{{ $homeUrl }}" class="btn btn-primary">{{ $homeLabel }}</a>
        </div>

        <p class="footer-note">
            IZIPrime Logistics · Casillero Internacional EE. UU. → Colombia
        </p>
    </main>
</body>
</html>
