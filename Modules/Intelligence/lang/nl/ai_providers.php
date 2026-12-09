<?php

// CLA-714: AI providers screen.
return [
    'navigation_label' => 'AI-providers',
    'title' => 'AI-providers',
    'sections' => [
        'keys' => 'API-sleutels',
        'keys_desc' => 'De sleutels blijven in de serverconfiguratie (.env). Deze pagina toont of bewaart ze nooit.',
        'global' => 'Globale standaard',
        'global_desc' => 'Van toepassing op alle taken tenzij een module- of taakinstelling dit overschrijft.',
        'module' => 'Module: :module',
        'module_desc' => 'Van toepassing op alle taken van :module tenzij een taakinstelling dit overschrijft.',
        'readonly_tasks' => 'AI-functies — alleen weergeven',
        'readonly_tasks_desc' => 'Deze taken volgen altijd de globale of module-configuratie. Om de provider te wijzigen, stel de bijbehorende omgevingsvariabele in.',
    ],
    'modules' => [
        'intelligence' => 'Intelligence',
        'mailing' => 'Mailing',
        'fieldops' => 'Veldoperaties',
        'performance' => 'Prestaties',
        'opportunities' => 'Kansen',
        'website' => 'Website',
    ],
    'tasks' => [
        'lead_summary' => 'Leadsamenvatting (hot leads)',
        'project_audit' => 'Projectaudit',
        'project_audit_legacy' => 'Projectaudit (legacy)',
        'project_strategy' => 'Projectstrategie',
        'employee_analysis' => 'Medewerkeranalyse',
        'cash_flow_watchdog' => 'Cashflow-bewaker',
        'technician_archetype' => 'Technicienarchetyp',
        'budget_assistant' => 'Budgetassistent',
        'budget_simulation' => 'Budgetsimulatie',
        'gallery_metadata' => 'Galeriemetadata',
        'maintenance_intake' => 'Onderhoudsinname',
        'material_brain' => 'Materiaalbrein',
    ],
    'fields' => [
        'provider' => 'Provider',
        'model' => 'Model',
        'use_configuration' => 'Configuratie gebruiken',
    ],
    'actions' => [
        'test' => 'Testen',
        'save' => 'Opslaan',
    ],
    'notifications' => [
        'saved_title' => 'AI-instellingen opgeslagen',
        'save_failed_title' => 'AI-instellingen niet opgeslagen',
        'test_ok_title' => 'De provider heeft geantwoord',
        'test_ok_body' => ':provider · :model · :ms ms',
        'test_failed_title' => 'De test is mislukt',
        'test_choose_provider' => 'Kies een provider voor het testen.',
    ],
    'effective' => 'In gebruik: :provider · :model (:source)',
    'effective_invalid' => 'De huidige instelling is ongeldig: :reason',
    'sources' => [
        'screen' => 'gekozen op dit scherm',
        'module_screen' => 'module-overschrijving (scherm)',
        'global_screen' => 'globale overschrijving (scherm)',
        'task_config' => 'taakconfiguratie',
        'default_config' => 'standaardconfiguratie',
    ],
    'keys' => [
        'configured' => 'ingesteld',
        'missing' => 'niet ingesteld',
    ],
];
