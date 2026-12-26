<?php

use Modules\Magazijn\Http\Middleware\EnsureBertelsPanelAccess;
use Modules\Magazijn\Http\Middleware\EnsureGuestSessionIsValid;

return [
    // KNX-77: Electro Bertels' own CAFCA database (the one BertelsCafca already reads), not
    // Claesen's `sqlsrv`. The module reads it through its own `magazijn_cafca` copy of this
    // connection, so the SELECT-only guard never lands on the shared connection.
    'cafca_connection' => env('MAGAZIJN_CAFCA_CONNECTION', 'sqlsrv_bertels'),
    // Columna de "stock" con el código de barras. KNX-77 S12: `ref` guarda el EAN-13 (sonda de solo
    // lectura: 2236 artículos); `call_id2` no. Confirmar con una etiqueta real (ver README).
    'barcode_column' => env('MAGAZIJN_CAFCA_BARCODE_COLUMN', 'ref'),

    // KNX-77: only Electro Bertels people who may enter the `bertels` panel. The prefix
    // (`api/v1/magazijn`) and the `api` group live in RouteServiceProvider.
    'middleware' => [
        'auth:sanctum',
        // MAG-12: ends a guest session whose switch is off or whose chosen CAFCA user is no longer eligible.
        EnsureGuestSessionIsValid::class,
        // KNX-81: no `organization:electro-bertels` here — it would turn away a Claesen super_admin.
        // MagazijnAccess (behind EnsureBertelsPanelAccess) holds the organization rule.
        EnsureBertelsPanelAccess::class,
    ],

    // MAG-12: "I am a guest of X" — the warehouse app works under a CAFCA user's login without signing in.
    'guest' => [
        // Kill switch, OFF by default; checked on every guest request (off = the guest session ends, 403 guest_disabled).
        'enabled' => filter_var(env('MAGAZIJN_GUEST_ENABLED', false), FILTER_VALIDATE_BOOL),
    ],

    // MAG-15: "Invullen met AI" — photos of a product box are read by an AI provider to prefill "Nieuw product melden".
    // Which provider and model is NOT set here: it is the Intelligence task `product_photo_analysis`
    // (env AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER / AI_PRODUCT_PHOTO_ANALYSIS_MODEL, default Anthropic + ANTHROPIC_VISION_MODEL).
    'ai' => [
        // Kill switch, OFF by default: while false the endpoint answers 503 ai_disabled and /me says ai_assistant false.
        'enabled' => filter_var(env('MAGAZIJN_AI_ENABLED', false), FILTER_VALIDATE_BOOL),
    ],

    // Si una lectura trae menos de esta parte de los productos activos, no se desactiva nada
    'min_expected_ratio' => 0.5,

    // MAG-23 S5: the incremental read of CAFCA's stock_history (about 11 million rows) during the sync. SELECTs only, by id
    // range: `chunk` ids per query, at most `cap` ids per run (the first runs resume where the last one stopped).
    'history' => [
        // Off by default: switch on (MAGAZIJN_HISTORY_ENABLED=true) only after IT confirmed stock_history has an
        // index on id and ran `magazijn:sync --dry-run`; while off, the sync never touches stock_history.
        'enabled' => (bool) env('MAGAZIJN_HISTORY_ENABLED', false),
        'chunk' => (int) env('MAGAZIJN_HISTORY_CHUNK', 25000),
        'cap' => (int) env('MAGAZIJN_HISTORY_CAP', 500000),
    ],

    // MAG-26 S3: «X werkt hier», who is present in a zone (replaces the MAG-24 claim; nothing is ever blocked).
    'zones' => [
        // A presence is shown while its last activity is at most this many minutes old (a count of that person in the zone is activity).
        'presence_minutes' => (int) env('MAGAZIJN_ZONE_PRESENCE_MINUTES', 15),
    ],

    // KNX-85: writing the counted stock back to CAFCA (one stock-take per article, signed by the user).
    'cafca_writeback' => [
        // Kill switch, OFF by default: while false nothing can reach CAFCA and the UI hides the actions.
        'enabled' => filter_var(env('MAGAZIJN_CAFCA_WRITEBACK', false), FILTER_VALIDATE_BOOL),
        // CAFCASYSTEM user table. Since KNX-86 only the Bertels mirror sync reads it (id, name, login, email,
        // fl_active); signing uses users.cafca_login checked against that mirror.
        'user_table' => env('MAGAZIJN_CAFCA_USER_TABLE', 'CAFCASYSTEM.CAFCA.[user]'),
        // CAFCA stores local times
        'timezone' => 'Europe/Brussels',
    ],
];
