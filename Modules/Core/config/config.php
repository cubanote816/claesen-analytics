<?php

$magazijnAppUrls = array_values(array_filter([
    'http://localhost:5176/',
    env('MAGAZIJN_APP_URL'),
]));

return [
    'name' => 'Core',

    // Email domain required for Azure OAuth login. Only employees with this domain
    // can be provisioned as backoffice users. Overridable via COMPANY_EMAIL_DOMAIN.
    // CLA-464 (ADR D8), widened by CLA-684: every panel session not signed in
    // through Microsoft must have a second factor set up before reaching the
    // panel, whatever the role. Deliberately not env()-driven so production can't turn it
    // off by configuration; the test suite disables it in tests/TestCase.php.
    'panel_mfa_enforced' => true,

    'company_email_domain' => env('COMPANY_EMAIL_DOMAIN', 'claesen-verlichting.be'),

    // OAuth redirects are accepted only when their origin is explicitly listed.
    // CLIENT_PORTAL_URL remains empty until the production domain is confirmed.
    'frontend_redirect_urls' => array_values(array_filter([
        env('FRONTEND_URL'),
        env('CLIENT_PORTAL_URL'),
        // CLA-835: Safety's own URL, so FRONTEND_URL can point to the field app.
        env('SAFETY_URL'),
        'https://service.claesen-verlichting.be/',
        'https://lightcoral-whale-907350.hostingersite.com/safety/',
        'http://localhost:5173/',
        'http://localhost:5174/',
        // KNX-79: Magazijn app origins (also allowlisted above for the OAuth redirect).
        ...$magazijnAppUrls,
    ])),

    // KNX-79: origins of the Magazijn app (Vite dev :5176 + MAGAZIJN_APP_URL in production).
    // MicrosoftAuthController lets a non-Claesen user in only through one of these origins
    // (and only with bertels panel access). Empty entries are dropped (fail-closed).
    'magazijn_app_urls' => $magazijnAppUrls,

    /*
    |--------------------------------------------------------------------------
    | Login apps (CLA-888)
    |--------------------------------------------------------------------------
    | The apps a person can sign in from. The KEY is what login analytics stores
    | (core_access_events.app_source, users.last_login_app_source); `aliases` are
    | the strings clients send as app_source / source / device_name and `origins`
    | the URLs they are served from (scheme+host+port; an origin that carries a
    | path, like the Safety /safety/ URL, only matches under that path).
    | `origin_configs` names config keys read at resolve time, so deploy-specific
    | URLs defined elsewhere (and overridden in tests) stay the single source.
    | Sport has no origin of its own: it is served from the LightAtlas origin, so
    | only its alias can tell it apart. Empty env entries are dropped. See
    | Modules\Core\Services\Auth\LoginAppResolver.
    */
    'login_apps' => [
        'lightatlas' => [
            'origins' => array_values(array_filter([
                env('FRONTEND_URL'),
                'https://service.claesen-verlichting.be/',
            ])),
            'origin_configs' => ['fieldops.field_app_url'],
            'aliases' => ['LightAtlas', 'lightatlas'],
        ],
        'sport' => [
            'origins' => [],
            'aliases' => ['Claesen-FieldOps', 'Claesen-Sport', 'sport'],
        ],
        'safety' => [
            'origins' => array_values(array_filter([
                env('SAFETY_URL'),
                'https://lightcoral-whale-907350.hostingersite.com/safety/',
            ])),
            'origin_configs' => ['fieldops.safety_app_url'],
            'aliases' => ['Claesen-Safety', 'safety'],
        ],
        'client_portal' => [
            'origins' => array_values(array_filter([env('CLIENT_PORTAL_URL')])),
            'origin_configs' => ['fieldops.client_portal_url'],
            'aliases' => ['client_portal'],
        ],
        'magazijn' => [
            'origins' => [],
            'origin_configs' => ['core.magazijn_app_urls'],
            'aliases' => ['Electro-Bertels-Magazijn'],
        ],
        'kantoor' => [
            'origins' => ['https://'.env('KNX_KANTOOR_DOMAIN', 'kantoor.electrobertels.be')],
            'aliases' => ['kantoor'],
        ],
        'veld' => [
            'origins' => ['https://'.env('KNX_VELD_DOMAIN', 'veld.electrobertels.be')],
            'aliases' => ['veld'],
        ],
        'backoffice' => [
            'origins' => [],
            'aliases' => ['backoffice', 'filament'],
        ],
        'api' => [
            'origins' => [],
            'aliases' => ['api'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Security alert thresholds
    |--------------------------------------------------------------------------
    | Login failure auditing is persisted in core_auth_attempts. When the
    | counts below are crossed inside the rolling window, super_admin users
    | receive a database notification.
    */
    'security_alerts' => [
        'window_minutes' => env('CORE_SECURITY_ALERT_WINDOW_MINUTES', 15),
        'failed_login_threshold' => env('CORE_SECURITY_FAILED_LOGIN_THRESHOLD', 10),
        'throttled_login_threshold' => env('CORE_SECURITY_THROTTLED_LOGIN_THRESHOLD', 5),
        'repeated_identifier_threshold' => env('CORE_SECURITY_IDENTIFIER_THRESHOLD', 5),
        'repeated_ip_threshold' => env('CORE_SECURITY_IP_THRESHOLD', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Azure AD group -> local role mapping
    |--------------------------------------------------------------------------
    | CLA-532: built role-first then flipped so that unset AZURE_GROUP_* vars
    | (null) are removed by array_filter BEFORE they could collapse into a
    | single empty-string key (the previous runtime env() default array did
    | exactly that under config:cache, leaving every Azure user at 'viewer').
    | Evaluated at config-cache build time -> config:cache-safe.
    | Result shape: [ '<azure-group-guid>' => '<role>' ].
    */
    'azure_role_mapping' => array_flip(array_filter([
        'super_admin' => env('AZURE_GROUP_SUPER_ADMIN'),
        'admin' => env('AZURE_GROUP_ADMIN'),
        'financial_manager' => env('AZURE_GROUP_FINANCE'),
        'project_manager' => env('AZURE_GROUP_PM'),
    ])),
];
