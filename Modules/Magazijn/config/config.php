<?php

use Modules\Magazijn\Http\Middleware\EnsureBertelsPanelAccess;

return [
    // KNX-77: Electro Bertels' own CAFCA database (the one BertelsCafca already reads), not
    // Claesen's `sqlsrv`. The module reads it through its own `magazijn_cafca` copy of this
    // connection, so the SELECT-only guard never lands on the shared connection.
    'cafca_connection' => env('MAGAZIJN_CAFCA_CONNECTION', 'sqlsrv_bertels'),
    // POR CONFIRMAR: columna de "stock" con el código de barras (ver Modules/Magazijn/README.md)
    'barcode_column' => env('MAGAZIJN_CAFCA_BARCODE_COLUMN', 'call_id2'),

    // KNX-77: only Electro Bertels people who may enter the `bertels` panel. The prefix
    // (`api/v1/magazijn`) and the `api` group live in RouteServiceProvider.
    'middleware' => [
        'auth:sanctum',
        'organization:electro-bertels',
        EnsureBertelsPanelAccess::class,
    ],

    // Si una lectura trae menos de esta parte de los productos activos, no se desactiva nada
    'min_expected_ratio' => 0.5,
];
