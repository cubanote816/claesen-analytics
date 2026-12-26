<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google_geocoding' => [
        'key' => env('GOOGLE_GEOCODING_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile (F4/CLA-475)
    |--------------------------------------------------------------------------
    | Two-step activation, same D4-style pattern as organizations.enforce
    | elsewhere in this program: setting 'secret_key' alone changes nothing.
    | Modules\Website\Services\IntakeSpamGuard::assertTurnstilePasses() only
    | calls out to Cloudflare when BOTH a secret key is configured AND
    | 'enforce' is explicitly true — so a public form can go on submitting
    | without a token indefinitely until this is a deliberate two-step
    | decision (get real site/secret keys from Cloudflare, wire the widget
    | into the separate Astro frontend, then flip 'enforce'). Until then the
    | honeypot field (config('website.intake_hardening.honeypot_field')) and
    | the IP rate limit are the only active anti-spam layers.
    */
    'turnstile' => [
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'enforce' => (bool) env('TURNSTILE_ENFORCE', false),
        'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'url' => env('GEMINI_API_URL'),
        // CLA-702 — explicit HTTP timeouts (seconds) for every Gemini call.
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
        'connect_timeout' => (int) env('GEMINI_CONNECT_TIMEOUT', 10),
        // CLA-407 — org policy blocks simple API keys for Gemini; auth is via
        // a dedicated service account's JSON credentials instead (OAuth2
        // JWT-bearer flow), see GoogleServiceAccountAuthService.
        'service_account_path' => env(
            'GEMINI_SERVICE_ACCOUNT_PATH',
            storage_path('app/private/credentials/gemini-service-account.json')
        ),
        // CLA-786 — docs search embeddings (Vertex). Off by default: without the switch the docs
        // index and search behave as keyword-only. The location is its own setting (EU residency)
        // and is never derived from the chat URL above, which may point at another region.
        // `project` defaults to the one in `url` (projects/<P>/). See docs/rag/README.md.
        'embedding' => [
            'enabled' => (bool) env('DOCS_SEARCH_EMBEDDINGS', false),
            'model' => env('DOCS_EMBEDDING_MODEL', 'gemini-embedding-001'), // CLA-792: text-multilingual-embedding-002 retires 2027-04-01
            'location' => env('DOCS_EMBEDDING_LOCATION', 'europe-west1'), // enforced: VertexEmbeddingClient rejects anything but europe-west1
            'project' => env('DOCS_EMBEDDING_PROJECT'),
            'dimensions' => (int) env('DOCS_EMBEDDING_DIMENSIONS', 768),
            'semantic_ratio' => (float) env('DOCS_SEARCH_SEMANTIC_RATIO', 0.5),
        ],
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'vision_model' => env('ANTHROPIC_VISION_MODEL', 'claude-sonnet-5'),
    ],

    // CLA-440 — frame-type illustration generation (CLA-390 Fase 3) moved
    // from Gemini 2.5 Flash Image to OpenAI: real side-by-side comparison
    // showed Gemini's output far below usable catalog quality, while
    // gpt-image-2 also gives native alpha transparency (no chroma-key
    // post-processing needed, unlike Gemini). See OpenAiImageGenerationService.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'image_model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-2'),
        'image_quality' => env('OPENAI_IMAGE_QUALITY', 'low'),
        // "low" measured at 25-28s for the real 7-image payload (6 catalog
        // references + technician photo) vs 56-61s at "medium" — the public
        // proxy in front of this API (sbapu03, backend.claesen-verlichting.be
        // /api/ block) has proxy_read_timeout 60s, so "medium" left no safety
        // margin and one real run already exceeded it.
        'name_model' => env('OPENAI_NAME_MODEL', 'gpt-5.4-nano-2026-03-17'),
    ],

    'github' => [
        'webhook_pat' => env('GITHUB_WEBHOOK_PAT'),
        'portfolio_repo' => env('GITHUB_PORTFOLIO_REPO', 'totti/claesen-astro'),
        'action_webhook_url' => env('GITHUB_ACTION_WEBHOOK_URL'),
        'action_token' => env('GITHUB_ACTION_TOKEN'),
    ],

    'azure' => [
        'client_id' => env('MICROSOFT_GRAPH_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_GRAPH_CLIENT_SECRET'),
        'redirect' => env('APP_URL') . '/auth/microsoft/callback',
        'public_redirect' => env('MICROSOFT_AUTH_PUBLIC_REDIRECT'),
        'tenant' => env('MICROSOFT_GRAPH_TENANT_ID'),
        'proxy' => env('PROXY'),
    ],

    // CLA-784: docs search index. Null host = not configured; the docs:* index commands then fail.
    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST'),
        'key' => env('MEILISEARCH_KEY'),
        'docs_index' => env('MEILISEARCH_DOCS_INDEX', 'docs_chunks'),
    ],

];
