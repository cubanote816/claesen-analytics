<?php

// CLA-714: AI providers screen.
return [
    'navigation_label' => 'Fournisseurs d\'IA',
    'title' => 'Fournisseurs d\'IA',
    'sections' => [
        'keys' => 'Clés d\'API',
        'keys_desc' => 'Les clés restent dans la configuration du serveur (.env). Cette page ne les affiche ni ne les enregistre jamais.',
        'global' => 'Défaut global',
        'global_desc' => 'S\'applique à toutes les tâches sauf si un paramètre de module ou de tâche le remplace.',
        'module' => 'Module : :module',
        'module_desc' => 'S\'applique à toutes les tâches :module sauf si un paramètre de tâche le remplace.',
        'readonly_tasks' => 'Fonctionnalités IA — lecture seule',
        'readonly_tasks_desc' => 'Ces tâches suivent toujours la configuration globale ou de module. Pour modifier le fournisseur, définissez la variable d\'environnement correspondante.',
    ],
    'modules' => [
        'intelligence' => 'Intelligence',
        'mailing' => 'Mailing',
        'fieldops' => 'Opérations terrain',
        'performance' => 'Performance',
        'opportunities' => 'Opportunités',
        'website' => 'Site web',
    ],
    'tasks' => [
        'lead_summary' => 'Résumé de prospect (hot leads)',
        'project_audit' => 'Audit de projet',
        'project_audit_legacy' => 'Audit de projet (legacy)',
        'project_strategy' => 'Stratégie de projet',
        'employee_analysis' => 'Analyse des employés',
        'cash_flow_watchdog' => 'Surveillance des flux de trésorerie',
        'technician_archetype' => 'Archétype de technicien',
        'budget_assistant' => 'Assistant budgétaire',
        'budget_simulation' => 'Simulation budgétaire',
        'gallery_metadata' => 'Métadonnées de galerie',
        'maintenance_intake' => 'Prise en charge de maintenance',
        'material_brain' => 'Cerveau matériel',
    ],
    'fields' => [
        'provider' => 'Fournisseur',
        'model' => 'Modèle',
        'use_configuration' => 'Utiliser la configuration',
    ],
    'actions' => [
        'test' => 'Tester',
        'save' => 'Enregistrer',
    ],
    'notifications' => [
        'saved_title' => 'Paramètres d\'IA enregistrés',
        'save_failed_title' => 'Paramètres d\'IA non enregistrés',
        'test_ok_title' => 'Le fournisseur a répondu',
        'test_ok_body' => ':provider · :model · :ms ms',
        'test_failed_title' => 'Le test a échoué',
        'test_choose_provider' => 'Choisissez un fournisseur avant de tester.',
    ],
    'effective' => 'En cours : :provider · :model (:source)',
    'effective_invalid' => 'Le paramètre actuel n\'est pas valide : :reason',
    'sources' => [
        'screen' => 'choisi sur cet écran',
        'module_screen' => 'remplacement de module (écran)',
        'global_screen' => 'remplacement global (écran)',
        'task_config' => 'configuration de la tâche',
        'default_config' => 'configuration par défaut',
    ],
    'keys' => [
        'configured' => 'configurée',
        'missing' => 'non configurée',
    ],
];
