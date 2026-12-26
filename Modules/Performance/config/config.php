<?php

return [
    'name' => 'Performance',
    'ai_insight_locale' => env('PERFORMANCE_AI_LOCALE', 'nl'),

    /*
    |--------------------------------------------------------------------------
    | Nightly AI project audit
    |--------------------------------------------------------------------------
    | CLA-879: performance:sync-all used to queue one AuditProjectJob (an AI
    | call) per CAFCA project on the `analysis` queue every night. No worker
    | listens on that queue, so 103 076 jobs piled up unprocessed. Off by
    | default; the manual audit from the project insight page is unaffected.
    | Do not switch it on without a worker and a cost plan for `analysis`.
    */
    'nightly_audit' => [
        'enabled' => (bool) env('PERFORMANCE_NIGHTLY_AUDIT_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Watchdog
    |--------------------------------------------------------------------------
    | CLA-532: recipients / thresholds read via config() (config:cache-safe),
    | never env() at runtime. No default recipient address — an unset value is
    | a deliberate "no recipient configured" signal each caller handles
    | (command returns FAILURE / warning + no send, alert flag left unchanged).
    */
    'watchdog' => [
        'report_email' => env('WATCHDOG_REPORT_EMAIL'),
        'vanguard_email' => env('WATCHDOG_VANGUARD_EMAIL'),
        'immediate_threshold' => (int) env('WATCHDOG_IMMEDIATE_THRESHOLD', 20000),
        'sync_years_back' => (int) env('WATCHDOG_SYNC_YEARS_BACK', 5),
    ],
];
