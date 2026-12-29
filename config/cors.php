<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'v1/*', 'mailing/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter([
        env('FRONTEND_URL'),
        env('CLIENT_PORTAL_URL'),
        // CLA-835: Safety and the field app (LightAtlas) each have their own URL,
        // so FRONTEND_URL can point to the field app without breaking Safety.
        env('SAFETY_URL'),
        'https://service.claesen-verlichting.be',
        'https://www.claesen-verlichting.be',
        'https://claesen-verlichting.be',
        'https://lightcoral-whale-907350.hostingersite.com',
        'http://localhost:5173',
        'http://localhost:5174',
        'http://localhost:5180',
        'http://localhost:5186',
        'http://localhost:5190',

        // El sitio público de Astro. Faltaba, y no es cosmético: el formulario de
        // contacto vive en OTRO origen, así que sin esto el navegador bloquea cada
        // envío con «Failed to fetch» mientras el endpoint responde 201 a `curl`
        // (curl no aplica CORS, y por eso el problema no se veía desde la terminal).
        // Comprobado con un navegador real desde los dos orígenes: 8080 bloqueado,
        // 5173 con 201.
        'http://localhost:8080',
        // En producción lo sirve su propio dominio. `https://www.electrobertels.be` es
        // el que el repo del sitio declara como canónico por defecto
        // (`astro.config.ts`, `SITE_URL`); **confirmado por el usuario el 2026-10-04**.
        'https://www.electrobertels.be',
        // Y también el dominio PELADO, porque comprobé que no lo cubre: con
        // `Origin: https://electrobertels.be` la respuesta no traía cabecera CORS
        // (`www.` sí la traía, y el preflight daba 204). Es el mismo sitio, así que si
        // alguien entra sin `www` y el sitio no lo redirige, el formulario falla con
        // «Failed to fetch» — exactamente el fallo silencioso que costó encontrar hoy.
        'https://electrobertels.be',
    ]))),

    'allowed_origins_patterns' => array_values(array_filter([
        // Túnel público (cloudflared trycloudflare.com) para probar el dev
        // server en dispositivos fuera de la red local. Cualquiera puede
        // levantar un túnel gratuito bajo este dominio con un subdominio
        // aleatorio, así que este patrón nunca debe aplicar fuera de
        // `local` — combinado con `supports_credentials`, en cualquier
        // otro entorno sería CORS abierto a un origen no controlado por
        // nosotros. Quitar cuando ya no se necesite exponer el frontend
        // de dev.
        env('APP_ENV') === 'local'
            ? '#^https://[a-z0-9-]+\.trycloudflare\.com$#i'
            : null,
    ])),

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
