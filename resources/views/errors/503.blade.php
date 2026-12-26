@php
    $locale = request()->getPreferredLanguage(['en', 'nl', 'fr', 'de']) ?? 'en';

    $headers = (isset($exception) && is_object($exception) && method_exists($exception, 'getHeaders'))
        ? $exception->getHeaders()
        : [];
    $seconds = (int) ($headers['Refresh'] ?? 0);
    if ($seconds < 1) {
        $seconds = 30;
    }

    $downFile = storage_path('framework/down');
    $startedAt = is_file($downFile)
        ? \Illuminate\Support\Carbon::createFromTimestamp(filemtime($downFile))->timezone(config('app.timezone'))->format('H:i')
        : null;

    // CLA-868: config + request only, this page must render without a database.
    $brand = \App\Support\Maintenance\MaintenanceBrand::for(request());
    $isClaesen = $brand['key'] === 'claesen-verlichting';
    $logoSrc = $isClaesen ? asset('img/brand-logo-dark.png') : asset($brand['logo']);
    $logoAlt = $isClaesen ? 'Claesen Verlichting' : $brand['logo_alt'];
    $logoHeight = $isClaesen ? 40 : (int) $brand['logo_height'];
    $hue = (float) ($brand['accent_hue'] ?? 0);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <noscript><meta http-equiv="refresh" content="{{ $seconds }}"></noscript>
    <title>{{ __('errors.maintenance.title', [], $locale) }}</title>
    <style>
        :root {
            --primary: #00aeef; --primary-400: #26c7ff; --warning: #fcd34d;
            --industrial: #0b0b0f; --surface: #14141b; --surface-lighter: #1c1c28; --border: #252533;
            --gray-50: #f8f9fa; --gray-300: #dee2e6; --gray-400: #adb5bd; --focus: #7DB3F2;
            --radius: 12px;
            --shadow-signature-dark: 0 0 0 1px rgba(255,255,255,.08), 0 20px 50px -12px rgba(0,0,0,.6);
        }
        @unless ($isClaesen)
        :root { --primary: oklch(0.72 0.17 {{ $hue }}); --primary-400: oklch(0.78 0.16 {{ $hue }}); }
        @endunless
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh; display: flex; flex-direction: column;
            font-family: 'Outfit', ui-sans-serif, system-ui, sans-serif; color: var(--gray-400);
            background:
                linear-gradient(var(--surface) 1px, transparent 1px) 0 0 / 48px 48px,
                linear-gradient(90deg, var(--surface) 1px, transparent 1px) 0 0 / 48px 48px,
                var(--industrial);
        }
        button { font-family: inherit; }
        :focus-visible { outline: 3px solid var(--focus); outline-offset: 3px; }

        header { display: flex; align-items: center; justify-content: space-between; padding: 28px 56px; }
        .brand img { display: block; height: {{ $logoHeight }}px; width: auto; }
        .env { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: var(--gray-50); border: 1px solid var(--border); border-radius: 999px; padding: 6px 12px; background: var(--surface); }
        .env i { width: 8px; height: 8px; border-radius: 50%; background: var(--warning); animation: blink 1.6s ease-in-out infinite; }

        main { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: center; gap: 48px; padding: 0 56px 0 120px; }
        .eyebrow { font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--warning); }
        h1 { margin-top: 16px; font-size: 48px; line-height: 1.08; font-weight: 700; letter-spacing: -.03em; color: var(--gray-50); }
        .lead { margin-top: 20px; max-width: 480px; font-size: 18px; line-height: 1.6; }

        .panel { margin-top: 32px; max-width: 480px; background: var(--surface); border: 1px solid var(--border); border-radius: 16px; box-shadow: var(--shadow-signature-dark); }
        .row { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 16px 20px; font-size: 15px; }
        .row + .row { border-top: 1px solid var(--border); }
        .row strong { color: var(--gray-50); font-weight: 600; font-variant-numeric: tabular-nums; }
        .ring { display: inline-flex; align-items: center; gap: 10px; }
        .ring svg { transform: rotate(-90deg); }
        .ring circle.track { stroke: var(--border); }
        .ring circle.fill { stroke: var(--primary); transition: stroke-dashoffset 1s linear; }

        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; margin-top: 32px; }
        .btn { height: 54px; padding: 0 24px; border-radius: var(--radius); font-size: 16px; font-weight: 600; cursor: pointer; background: var(--primary); color: var(--industrial); border: 0; transition: background-color .15s; }
        .btn:hover { background: var(--primary-400); }
        .hint { font-size: 14px; }

        .art { display: flex; justify-content: center; }
        .art svg { width: 100%; max-width: 560px; height: auto; }
        .beam { animation: dim 3.2s ease-in-out infinite; }

        footer { padding: 24px 56px; font-size: 13px; color: var(--gray-400); }
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

        @keyframes dim { 0%, 100% { opacity: .25; } 50% { opacity: 1; } }
        @keyframes blink { 50% { opacity: .3; } }

        @media (max-width: 900px) {
            header { padding: 20px 24px; }
            main { grid-template-columns: minmax(0, 1fr); padding: 24px; }
            .art { display: none; }
            h1 { font-size: 36px; }
            footer { padding: 20px 24px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .beam, .env i { animation: none; }
            .beam { opacity: .6; }
            * { transition: none !important; }
        }
    </style>
</head>
<body>
    <header>
        <div class="brand">
            <img src="{{ $logoSrc }}" alt="{{ $logoAlt }}" height="{{ $logoHeight }}">
        </div>
        <span class="env"><i aria-hidden="true"></i>{{ __('errors.maintenance.badge', [], $locale) }}</span>
    </header>

    <main>
        <section aria-labelledby="title">
            <p class="eyebrow">{{ __('errors.maintenance.eyebrow', [], $locale) }}</p>
            <h1 id="title">{{ __('errors.maintenance.heading', [], $locale) }}</h1>
            <p class="lead">{{ __('errors.maintenance.lead', [], $locale) }}</p>

            <div class="panel">
                @if ($startedAt !== null)
                    <div class="row"><span>{{ __('errors.maintenance.started', [], $locale) }}</span><strong>{{ $startedAt }}</strong></div>
                @endif
                <div class="row">
                    <span>{{ __('errors.maintenance.next_check', [], $locale) }}</span>
                    <span class="ring" id="countdown" data-seconds="{{ $seconds }}">
                        <svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true" focusable="false">
                            <circle class="track" cx="11" cy="11" r="9" stroke-width="3" fill="none"/>
                            <circle class="fill" id="ring" cx="11" cy="11" r="9" stroke-width="3" fill="none" stroke-dasharray="56.55" stroke-dashoffset="0" stroke-linecap="round"/>
                        </svg>
                        <strong><span id="count" aria-hidden="true">{{ $seconds }}</span><span aria-hidden="true"> s</span><span class="sr-only">{{ __('errors.maintenance.check_every', ['seconds' => $seconds], $locale) }}</span></strong>
                    </span>
                </div>
            </div>

            <div class="actions">
                <button class="btn" type="button" onclick="location.reload()">{{ __('errors.maintenance.check_now', [], $locale) }}</button>
                <span class="hint">{{ __('errors.maintenance.unsaved', [], $locale) }}</span>
            </div>
        </section>

        <div class="art" aria-hidden="true">
            <svg viewBox="0 0 560 640" fill="none" focusable="false">
                <defs>
                    <linearGradient id="cone" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" style="stop-color:var(--primary)" stop-opacity=".32"/>
                        <stop offset="1" style="stop-color:var(--primary)" stop-opacity="0"/>
                    </linearGradient>
                    <radialGradient id="pool" cx="50%" cy="50%" r="50%">
                        <stop offset="0" style="stop-color:var(--primary)" stop-opacity=".22"/>
                        <stop offset="1" style="stop-color:var(--primary)" stop-opacity="0"/>
                    </radialGradient>
                </defs>
                <path d="M120 600 V120 Q120 72 168 72 H300" stroke="#252533" stroke-width="10" stroke-linecap="round"/>
                <path d="M100 600 H140" stroke="#252533" stroke-width="10" stroke-linecap="round"/>
                <rect x="270" y="58" width="150" height="26" rx="13" fill="#1c1c28" stroke="#252533" stroke-width="2"/>
                <circle cx="406" cy="71" r="4" fill="#fcd34d"/>
                <g class="beam">
                    <rect x="286" y="82" width="118" height="6" rx="3" fill="#26c7ff"/>
                    <path d="M290 88 H400 L520 560 H170 Z" fill="url(#cone)"/>
                    <ellipse cx="345" cy="560" rx="200" ry="34" fill="url(#pool)"/>
                </g>
                <g stroke="#252533" stroke-width="4" stroke-linecap="round">
                    <path d="M196 600 L250 160"/><path d="M226 600 L280 160"/>
                    <path d="M201 562 H231"/><path d="M210 488 H240"/><path d="M219 414 H249"/><path d="M228 340 H258"/><path d="M237 266 H267"/><path d="M246 192 H276"/>
                </g>
                <path d="M40 600 H540" stroke="#252533" stroke-width="2"/>
            </svg>
        </div>
    </main>

    <footer>{{ __('errors.company', [], $locale) }} · {{ __('errors.product', [], $locale) }}</footer>

    <script>
        (function () {
            var total = {{ $seconds }};
            var left = total;
            var el = document.getElementById('count');
            var ring = document.getElementById('ring');
            var circumference = 56.55;
            setInterval(function () {
                left -= 1;
                if (left <= 0) {
                    location.reload();
                    left = total;
                }
                el.textContent = left;
                ring.style.strokeDashoffset = (circumference * (1 - left / total)).toFixed(2);
            }, 1000);
        })();
    </script>
</body>
</html>
