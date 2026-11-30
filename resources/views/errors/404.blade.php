@php
    $locale = request()->getPreferredLanguage(['en', 'nl', 'fr', 'de']) ?? 'en';
    $requestedPath = \Illuminate\Support\Str::limit('/'.ltrim(request()->decodedPath(), '/'), 200);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('errors.not_found.title', [], $locale) }}</title>
    <style>
        :root {
            --primary: #00aeef; --primary-400: #26c7ff;
            --industrial: #0b0b0f; --surface: #14141b; --surface-lighter: #1c1c28; --border: #252533;
            --gray-50: #f8f9fa; --gray-300: #dee2e6; --gray-400: #adb5bd; --focus: #7DB3F2;
            --radius: 12px;
            --shadow-signature-dark: 0 0 0 1px rgba(255,255,255,.08), 0 20px 50px -12px rgba(0,0,0,.6);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh; display: flex; flex-direction: column;
            font-family: 'Outfit', ui-sans-serif, system-ui, sans-serif; color: var(--gray-400);
            background:
                linear-gradient(var(--surface) 1px, transparent 1px) 0 0 / 48px 48px,
                linear-gradient(90deg, var(--surface) 1px, transparent 1px) 0 0 / 48px 48px,
                var(--industrial);
        }
        a, button { font-family: inherit; }
        :focus-visible { outline: 3px solid var(--focus); outline-offset: 3px; }

        header { display: flex; align-items: center; justify-content: space-between; padding: 28px 56px; }
        .brand { display: inline-flex; border-radius: 8px; }
        .brand img { display: block; height: 40px; width: auto; }
        .env { font-size: 13px; color: var(--gray-400); border: 1px solid var(--border); border-radius: 999px; padding: 6px 12px; background: var(--surface); }

        main { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: center; gap: 48px; padding: 0 56px 0 120px; }
        .eyebrow { font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--primary); }
        h1 { margin-top: 16px; font-size: 48px; line-height: 1.08; font-weight: 700; letter-spacing: -.03em; color: var(--gray-50); }
        .lead { margin-top: 20px; max-width: 480px; font-size: 18px; line-height: 1.6; }

        .path { margin-top: 28px; max-width: 480px; padding: 14px 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow-signature-dark); }
        .path span { display: block; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: var(--gray-400); }
        .path code { display: block; margin-top: 6px; font: 15px/1.4 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: var(--gray-300); overflow-wrap: anywhere; }

        .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 36px; }
        .btn { display: inline-flex; align-items: center; height: 54px; padding: 0 24px; border-radius: var(--radius); font-size: 16px; font-weight: 600; text-decoration: none; cursor: pointer; transition: background-color .15s, border-color .15s; }
        .btn-primary { background: var(--primary); color: var(--industrial); border: 0; }
        .btn-primary:hover { background: var(--primary-400); }
        .btn-ghost { background: transparent; color: var(--gray-50); border: 1px solid var(--border); }
        .btn-ghost:hover { border-color: var(--gray-400); background: var(--surface); }

        .art { display: flex; justify-content: center; }
        .art svg { width: 100%; max-width: 560px; height: auto; }

        footer { display: flex; flex-wrap: wrap; gap: 8px 24px; justify-content: space-between; padding: 24px 56px; font-size: 13px; color: var(--gray-400); }

        @media (max-width: 900px) {
            header { padding: 20px 24px; }
            main { grid-template-columns: minmax(0, 1fr); padding: 24px; }
            .art { display: none; }
            h1 { font-size: 36px; }
            footer { padding: 20px 24px; }
        }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
</head>
<body>
    <header>
        <a class="brand" href="{{ url('/') }}" aria-label="{{ __('errors.company', [], $locale) }}">
            <img src="{{ asset('img/brand-logo-dark.png') }}" alt="Claesen Verlichting" height="40">
        </a>
        <span class="env">{{ __('errors.product', [], $locale) }}</span>
    </header>

    <main>
        <section aria-labelledby="title">
            <p class="eyebrow">{{ __('errors.not_found.eyebrow', [], $locale) }}</p>
            <h1 id="title">{{ __('errors.not_found.heading', [], $locale) }}</h1>
            <p class="lead">{{ __('errors.not_found.lead', [], $locale) }}</p>

            <div class="path">
                <span>{{ __('errors.not_found.requested', [], $locale) }}</span>
                <code>{{ $requestedPath }}</code>
            </div>

            <div class="actions">
                <a class="btn btn-primary" href="{{ url('/') }}">{{ __('errors.not_found.dashboard', [], $locale) }}</a>
                <button class="btn btn-ghost" type="button" onclick="history.back()">&larr; {{ __('errors.not_found.back', [], $locale) }}</button>
            </div>
        </section>

        <div class="art" aria-hidden="true">
            <svg viewBox="0 0 560 640" fill="none" focusable="false">
                <defs>
                    <linearGradient id="cone" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#00aeef" stop-opacity=".42"/>
                        <stop offset="1" stop-color="#00aeef" stop-opacity="0"/>
                    </linearGradient>
                    <radialGradient id="pool" cx="50%" cy="50%" r="50%">
                        <stop offset="0" stop-color="#00aeef" stop-opacity=".28"/>
                        <stop offset="1" stop-color="#00aeef" stop-opacity="0"/>
                    </radialGradient>
                </defs>
                <path d="M120 600 V120 Q120 72 168 72 H300" stroke="#252533" stroke-width="10" stroke-linecap="round"/>
                <path d="M100 600 H140" stroke="#252533" stroke-width="10" stroke-linecap="round"/>
                <rect x="270" y="58" width="150" height="26" rx="13" fill="#1c1c28" stroke="#252533" stroke-width="2"/>
                <rect x="286" y="82" width="118" height="6" rx="3" fill="#26c7ff"/>
                <path d="M290 88 H400 L520 560 H170 Z" fill="url(#cone)"/>
                <ellipse cx="345" cy="560" rx="200" ry="34" fill="url(#pool)"/>
                <rect x="255" y="420" width="180" height="120" rx="12" stroke="#00aeef" stroke-opacity=".6" stroke-width="2" stroke-dasharray="8 8"/>
                <text x="345" y="497" text-anchor="middle" font-family="'Outfit', ui-sans-serif, system-ui, sans-serif" font-size="56" font-weight="700" fill="#f8f9fa" fill-opacity=".9" letter-spacing="-2">404</text>
                <path d="M40 600 H540" stroke="#252533" stroke-width="2"/>
            </svg>
        </div>
    </main>

    <footer>
        <span>{{ __('errors.company', [], $locale) }} · {{ __('errors.product', [], $locale) }}</span>
        <span>{{ __('errors.not_found.reference', [], $locale) }}: 404 · {{ now()->format('d-m-Y H:i') }}</span>
    </footer>
</body>
</html>
