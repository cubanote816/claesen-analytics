<?php

// CLA-714: AI providers screen. CLA-811: dynamic provider registration.
return [
    'navigation_label' => 'AI providers',
    'title' => 'AI providers',
    'sections' => [
        'keys' => 'API keys',
        'keys_desc' => 'Keys stay in the server configuration (.env). This page never shows or stores them.',
        'registered_providers' => 'Registered providers',
        'registered_providers_desc' => 'Built-in providers (Gemini, Anthropic) are always available. Add OpenAI-compatible providers here without deploying code.',
        'task_assignments' => 'Task assignments',
    ],
    'tasks' => [
        'lead_summary' => 'Lead summary (hot leads)',
    ],
    'fields' => [
        'provider' => 'Provider',
        'model' => 'Model',
        'use_configuration' => 'Use the configuration',
        'key' => 'Provider key',
        'key_help' => 'Lowercase slug, e.g. deepseek, groq. Cannot be changed after creation.',
        'label' => 'Display name',
        'driver' => 'Driver',
        'base_url' => 'Base URL',
        'base_url_help' => 'Root URL of the OpenAI-compatible API, e.g. https://api.deepseek.com',
        'api_key_env_var' => 'API key env variable',
        'api_key_env_var_help' => 'Name of the environment variable that holds the API key, e.g. DEEPSEEK_API_KEY',
        'models' => 'Allowed models',
        'models_help' => 'Press Enter after each model name.',
        'is_active' => 'Active',
    ],
    'drivers' => [
        'openai_compat' => 'OpenAI-compatible',
    ],
    'badges' => [
        'builtin' => 'Built-in',
        'custom' => 'Custom',
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],
    'actions' => [
        'test' => 'Test',
        'save' => 'Save',
        'add_provider' => 'Add provider',
        'edit_provider' => 'Edit provider',
        'delete_provider' => 'Delete provider',
        'view_grid' => 'Grid',
        'view_list' => 'List',
    ],
    'notifications' => [
        'saved_title' => 'AI settings saved',
        'save_failed_title' => 'AI settings not saved',
        'test_ok_title' => 'The provider answered',
        'test_ok_body' => ':provider · :model · :ms ms',
        'test_failed_title' => 'The test failed',
        'provider_created_title' => 'Provider added',
        'provider_updated_title' => 'Provider updated',
        'provider_deleted_title' => 'Provider deleted',
    ],
    'effective' => 'In use: :provider · :model (:source)',
    'effective_invalid' => 'The current setting is not valid: :reason',
    'sources' => [
        'screen' => 'chosen on this screen',
        'task_config' => 'task configuration',
        'default_config' => 'default configuration',
    ],
    'keys' => [
        'configured' => 'configured',
        'missing' => 'not configured',
    ],
    'delete_confirm' => 'Delete ":label"?',
    'delete_confirm_description' => 'Any tasks currently assigned to this provider will fall back to the default configuration.',
];
