<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $themeColor }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} - {{ $appName }}</title>
    {{-- Self-contained on purpose: this page is shown without a network connection. --}}
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: max(24px, env(safe-area-inset-top)) 24px max(24px, env(safe-area-inset-bottom));
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #111827;
            background-color: {{ $backgroundColor }};
            @if ($backgroundImage)
            background-image: url("{{ $backgroundImage }}");
            background-size: cover;
            background-position: center;
            @endif
        }
        .card {
            width: 100%;
            max-width: 360px;
            padding: 32px 28px;
            text-align: center;
            background: rgba(255, 255, 255, .94);
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, .12);
        }
        .card img { width: 72px; height: 72px; border-radius: 16px; margin-bottom: 20px; }
        h1 { margin: 0 0 8px; font-size: 1.25rem; line-height: 1.3; }
        p { margin: 0 0 24px; color: #4b5563; line-height: 1.5; }
        a {
            display: inline-block;
            padding: 12px 24px;
            font-weight: 600;
            color: #fff;
            text-decoration: none;
            background: {{ $themeColor }};
            border-radius: 12px;
        }
        a:focus-visible { outline: 3px solid {{ $themeColor }}; outline-offset: 3px; }
        @media (prefers-color-scheme: dark) {
            body { color: #f9fafb; }
            .card { background: rgba(17, 24, 39, .92); }
            p { color: #d1d5db; }
        }
    </style>
</head>
<body>
    <main class="card">
        @if ($icon)
            <img src="{{ $icon }}" alt="" width="72" height="72">
        @endif
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        {{-- The page is served at the URL that failed: an empty href retries it. --}}
        <a href="">{{ $retry }}</a>
    </main>
</body>
</html>
