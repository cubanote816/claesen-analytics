<?php

// CLA-714: AI providers screen.
return [
    'navigation_label' => 'KI-Anbieter',
    'title' => 'KI-Anbieter',
    'sections' => [
        'keys' => 'API-Schlüssel',
        'keys_desc' => 'Die Schlüssel bleiben in der Serverkonfiguration (.env). Diese Seite zeigt oder speichert sie nie.',
        'global' => 'Globaler Standard',
        'global_desc' => 'Gilt für alle Aufgaben, sofern keine Modul- oder Aufgabeneinstellung dies überschreibt.',
        'module' => 'Modul: :module',
        'module_desc' => 'Gilt für alle Aufgaben von :module, sofern keine Aufgabeneinstellung dies überschreibt.',
        'readonly_tasks' => 'KI-Funktionen — nur anzeigen',
        'readonly_tasks_desc' => 'Diese Aufgaben folgen immer der globalen oder Modulkonfiguration. Um den Anbieter zu ändern, setzen Sie die entsprechende Umgebungsvariable.',
    ],
    'modules' => [
        'intelligence' => 'Intelligence',
        'mailing' => 'Mailing',
        'fieldops' => 'Feldeinsatz',
        'performance' => 'Leistung',
        'opportunities' => 'Chancen',
        'website' => 'Website',
    ],
    'tasks' => [
        'lead_summary' => 'Lead-Zusammenfassung (Hot Leads)',
        'project_audit' => 'Projektprüfung',
        'project_audit_legacy' => 'Projektprüfung (Legacy)',
        'project_strategy' => 'Projektstrategie',
        'employee_analysis' => 'Mitarbeiteranalyse',
        'cash_flow_watchdog' => 'Cashflow-Wächter',
        'technician_archetype' => 'Technikerarchetyp',
        'budget_assistant' => 'Budgetassistent',
        'budget_simulation' => 'Budgetsimulation',
        'gallery_metadata' => 'Galerie-Metadaten',
        'maintenance_intake' => 'Wartungserfassung',
        'material_brain' => 'Materialgehirn',
    ],
    'fields' => [
        'provider' => 'Anbieter',
        'model' => 'Modell',
        'use_configuration' => 'Konfiguration verwenden',
    ],
    'actions' => [
        'test' => 'Testen',
        'save' => 'Speichern',
    ],
    'notifications' => [
        'saved_title' => 'KI-Einstellungen gespeichert',
        'save_failed_title' => 'KI-Einstellungen nicht gespeichert',
        'test_ok_title' => 'Der Anbieter hat geantwortet',
        'test_ok_body' => ':provider · :model · :ms ms',
        'test_failed_title' => 'Der Test ist fehlgeschlagen',
        'test_choose_provider' => 'Wählen Sie einen Anbieter aus, bevor Sie testen.',
    ],
    'effective' => 'In Verwendung: :provider · :model (:source)',
    'effective_invalid' => 'Die aktuelle Einstellung ist ungültig: :reason',
    'sources' => [
        'screen' => 'auf diesem Bildschirm gewählt',
        'module_screen' => 'Modul-Überschreibung (Bildschirm)',
        'global_screen' => 'globale Überschreibung (Bildschirm)',
        'task_config' => 'Aufgabenkonfiguration',
        'default_config' => 'Standardkonfiguration',
    ],
    'keys' => [
        'configured' => 'eingerichtet',
        'missing' => 'nicht eingerichtet',
    ],
];
