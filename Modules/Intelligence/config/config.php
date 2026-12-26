<?php

return [
    'name' => 'Intelligence',

    /*
     * CLA-714: AI text generation. Provider and model per task; a task
     * without its own provider uses "default". Only models listed under
     * "providers" are accepted. API keys stay in config/services.php.
     */
    'ai' => [
        'timeout' => (int) env('AI_TIMEOUT_SECONDS', 30),

        'default' => [
            'provider' => env('AI_DEFAULT_PROVIDER', 'gemini'),
            'model' => env('AI_DEFAULT_MODEL', 'gemini-2.5-flash'),
        ],

        'tasks' => [
            'translation' => [
                'provider' => env('AI_TRANSLATION_PROVIDER'),
                'model' => env('AI_TRANSLATION_MODEL'),
            ],
            'translation_batch' => [
                'provider' => env('AI_TRANSLATION_BATCH_PROVIDER'),
                'model' => env('AI_TRANSLATION_BATCH_MODEL'),
            ],
            'lead_summary' => [
                'provider' => env('AI_LEAD_SUMMARY_PROVIDER'),
                'model' => env('AI_LEAD_SUMMARY_MODEL'),
            ],
            'opportunity_extraction' => [
                'provider' => env('AI_OPPORTUNITY_EXTRACTION_PROVIDER'),
                'model' => env('AI_OPPORTUNITY_EXTRACTION_MODEL'),
            ],
            // MAG-15: Magazijn reads product-box photos; needs a provider that can read images
            // (`vision` below). Own default (Anthropic), unlike the Gemini default of the other tasks.
            'product_photo_analysis' => [
                'provider' => env('AI_PRODUCT_PHOTO_ANALYSIS_PROVIDER', 'anthropic'),
                'model' => env('AI_PRODUCT_PHOTO_ANALYSIS_MODEL', env('ANTHROPIC_VISION_MODEL', 'claude-sonnet-5')),
            ],
            'project_audit' => [
                'provider' => env('AI_PROJECT_AUDIT_PROVIDER'),
                'model' => env('AI_PROJECT_AUDIT_MODEL'),
                'locked' => true,
            ],
            'project_audit_legacy' => [
                'provider' => env('AI_PROJECT_AUDIT_LEGACY_PROVIDER'),
                'model' => env('AI_PROJECT_AUDIT_LEGACY_MODEL'),
                'locked' => true,
            ],
            'project_strategy' => [
                'provider' => env('AI_PROJECT_STRATEGY_PROVIDER'),
                'model' => env('AI_PROJECT_STRATEGY_MODEL'),
                'locked' => true,
            ],
            'employee_analysis' => [
                'provider' => env('AI_EMPLOYEE_ANALYSIS_PROVIDER'),
                'model' => env('AI_EMPLOYEE_ANALYSIS_MODEL'),
                'locked' => true,
            ],
            'cash_flow_watchdog' => [
                'provider' => env('AI_CASH_FLOW_WATCHDOG_PROVIDER'),
                'model' => env('AI_CASH_FLOW_WATCHDOG_MODEL'),
                'locked' => true,
            ],
            'technician_archetype' => [
                'provider' => env('AI_TECHNICIAN_ARCHETYPE_PROVIDER'),
                'model' => env('AI_TECHNICIAN_ARCHETYPE_MODEL'),
                'locked' => true,
            ],
            'budget_assistant' => [
                'provider' => env('AI_BUDGET_ASSISTANT_PROVIDER'),
                'model' => env('AI_BUDGET_ASSISTANT_MODEL'),
                'locked' => true,
            ],
            'budget_simulation' => [
                'provider' => env('AI_BUDGET_SIMULATION_PROVIDER'),
                'model' => env('AI_BUDGET_SIMULATION_MODEL'),
                'locked' => true,
            ],
            'gallery_metadata' => [
                'provider' => env('AI_GALLERY_METADATA_PROVIDER'),
                'model' => env('AI_GALLERY_METADATA_MODEL'),
                'locked' => true,
            ],
            'maintenance_intake' => [
                'provider' => env('AI_MAINTENANCE_INTAKE_PROVIDER'),
                'model' => env('AI_MAINTENANCE_INTAKE_MODEL'),
                'locked' => true,
            ],
            'material_brain' => [
                'provider' => env('AI_MATERIAL_BRAIN_PROVIDER'),
                'model' => env('AI_MATERIAL_BRAIN_MODEL'),
                'locked' => true,
            ],
        ],

        'providers' => [
            'gemini' => [
                'label' => 'Google Gemini',
                'models' => ['gemini-2.5-flash', 'gemini-2.5-pro'],
            ],
            'anthropic' => [
                'label' => 'Anthropic Claude',
                // MAG-15: the driver can send photos. A new driver sets this once it supports images.
                'vision' => true,
                'models' => ['claude-sonnet-5', 'claude-sonnet-5-5', 'claude-haiku-5-5', 'claude-opus-5-5'],
                // CLA-871: models that answer HTTP 400 "`temperature` is deprecated for this model." The
                // driver drops a task's temperature for them, so switching a task's model never breaks it.
                'models_without_temperature' => ['claude-sonnet-5-5'],
            ],
        ],
    ],
];
