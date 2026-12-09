<?php

// CLA-714: AI providers screen.
return [
    'navigation_label' => 'AI providers',
    'title' => 'AI providers',
    'sections' => [
        'keys' => 'API keys',
        'keys_desc' => 'Keys stay in the server configuration (.env). This page never shows or stores them.',
        'global' => 'Global default',
        'global_desc' => 'Applies to all tasks unless a module or task override is configured.',
        'module' => 'Module: :module',
        'module_desc' => 'Applies to all :module tasks unless a task override is configured.',
        'readonly_tasks' => 'AI features — view only',
        'readonly_tasks_desc' => 'These tasks always follow the global or module configuration. To change their provider, set the corresponding environment variable.',
    ],
    'modules' => [
        'intelligence' => 'Intelligence',
        'mailing' => 'Mailing',
        'fieldops' => 'Field Operations',
        'performance' => 'Performance',
        'opportunities' => 'Opportunities',
        'website' => 'Website',
    ],
    'tasks' => [
        'lead_summary' => 'Lead summary (hot leads)',
        'project_audit' => 'Project audit',
        'project_audit_legacy' => 'Project audit (legacy)',
        'project_strategy' => 'Project strategy',
        'employee_analysis' => 'Employee analysis',
        'cash_flow_watchdog' => 'Cash flow watchdog',
        'technician_archetype' => 'Technician archetype',
        'budget_assistant' => 'Budget assistant',
        'budget_simulation' => 'Budget simulation',
        'gallery_metadata' => 'Gallery metadata',
        'maintenance_intake' => 'Maintenance intake',
        'material_brain' => 'Material brain',
    ],
    'fields' => [
        'provider' => 'Provider',
        'model' => 'Model',
        'use_configuration' => 'Use the configuration',
    ],
    'actions' => [
        'test' => 'Test',
        'save' => 'Save',
    ],
    'notifications' => [
        'saved_title' => 'AI settings saved',
        'save_failed_title' => 'AI settings not saved',
        'test_ok_title' => 'The provider answered',
        'test_ok_body' => ':provider · :model · :ms ms',
        'test_failed_title' => 'The test failed',
        'test_choose_provider' => 'Choose a provider before testing.',
    ],
    'effective' => 'In use: :provider · :model (:source)',
    'effective_invalid' => 'The current setting is not valid: :reason',
    'sources' => [
        'screen' => 'chosen on this screen',
        'module_screen' => 'module override (screen)',
        'global_screen' => 'global override (screen)',
        'task_config' => 'task configuration',
        'default_config' => 'default configuration',
    ],
    'keys' => [
        'configured' => 'configured',
        'missing' => 'not configured',
    ],
];
