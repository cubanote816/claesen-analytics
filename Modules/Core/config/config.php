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
