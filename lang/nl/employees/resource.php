<?php

return [
    'label' => 'Medewerker',
    'plural_label' => 'Medewerkers',
    'navigation_label' => 'Medewerkers',
    'navigation_group' => 'Operatie & Personeel',
    'placeholders' => [
        'no_function' => 'Geen functie opgegeven',
        'total_hours' => '--- u',
        'efficiency' => '--%',
        'projects_count' => '--',
        'ai_insights_loading' => 'AI-analyse wordt uitgevoerd...',
        'project_timeline_loading' => 'Recente projecten laden...',
        'last_6_months' => 'Laatste 6 maanden',
        'last_month' => 'Vorige Maand',
        'this_month' => 'Deze Maand',
        'last_quarter' => 'Vorig Kwartaal',
        'last_semester' => 'Vorig Semester',
        'previous_year' => 'Vorig Jaar',
        'from' => 'Van',
        'to' => 'Tot',
    ],

    'navigation' => [
        'details' => 'Details',
        'edit' => 'Bewerken',
        'performance' => 'Prestaties',
    ],

    'fields' => [
        'id' => 'ID',
        'name' => 'Naam',
        'email' => 'E-mail',
        'mobile' => 'GSM',
        'phone' => 'Telefoon',
        'is_active' => 'Status',
        'job_function' => 'Functie',
        'function_default' => 'Algemeen',
        'avatar' => 'Avatar',
        'address' => 'Adres',
        'street' => 'Straat',
        'zip' => 'Postcode',
        'city' => 'Stad',
        'country' => 'Land',
        'notes' => 'Notities',
        'personal_information' => 'Persoonlijke Informatie',
        'contact_details' => 'Contactgegevens',
    ],

    'status' => [
        'all' => 'Alle',
        'active' => 'Actief',
        'inactive' => 'Inactief',
    ],

    'actions' => [
        // CLA-772: actions named in the in-app guide.
        'refresh_ai' => [
            'label' => 'IA Analyse Herberekenen',
            'limit_title' => 'Limiet Bereikt',
            'limit_body' => 'De AI-analyse kan slechts eenmaal per 24 uur worden vernieuwd.',
            'done_title' => 'IA Analyse Voltooid',
            'done_body' => 'De prestatie-insights zijn succesvol bijgewerkt.',
            'error_title' => 'Error',
        ],
        'download_pdf' => [
            'label' => 'Rapport Downloaden',
        ],
        'view_hours' => [
            'label' => 'Uren bekijken',
        ],
        'save' => [
            'label' => 'Wijzigingen opslaan',
        ],
        'cancel' => [
            'label' => 'Annuleren',
        ],
        'performance' => 'Prestaties',
        'edit' => [
            'label' => 'Bewerken',
        ],
        'sync' => [
            'label' => 'Sincronizar SAP/ERP',
            'notification' => [
                'success' => 'Synchronisatie voltooid: :created nieuw, :updated bijgewerkt.',
                'error' => 'Er is een fout opgetreden tijdens de synchronisatie.',
            ],
            'command' => [
                'description' => 'Synchronizeer techniekers vanuit Legacy SQL Server naar lokale MySQL',
                'starting' => 'Starten van synchronisatie van techniekers...',
                'up_to_date' => 'Alle records zijn al up-to-date.',
                'success' => 'Synchronisatie succesvol voltooid.',
                'failed' => 'Synchronisatie mislukt: :error',
                'table' => [
                    'created' => 'Aangemaakt',
                    'updated' => 'Bijgewerkt',
                    'errors' => 'Fouten',
                ],
            ],
        ],
        'analyze' => [
            'label' => 'AI Analyse Starten',
            'confirm' => [
                'title' => 'Nieuwe analyse starten?',
                'body' => 'Dit zal de prestatiegegevens van de laatste 6 maanden opnieuw ophalen en analyseren met AI. Dit kan even duren.',
            ],
            'notification' => [
                'success' => 'Analyse gestart op de achtergrond. Vernieuw de pagina over enkele ogenblikken.',
            ],
        ],
    ],
    'sections' => [
        'business_card' => 'Visitekaartje',
        'performance_dashboard' => 'Performance Dashboard',
        'performance_dashboard_desc' => 'Analyse van de urenverdeling en projectactiviteit over de geselecteerde periode.',
        'ai_insights' => 'AI Analyse & Archetype',
        'project_timeline' => 'Project Tijdlijn',
        'project_timeline_title' => 'PROJECT TIJDLIJN',
        'hours_distribution' => 'URENVERDELING',
        'watchdog_alerts' => 'WATCHDOG ALERT',
        'watchdog_description' => 'Kritieke meldingen voor dit profiel.',
    ],

    'insights' => [
        'archetype' => 'Technicus Arquetype',
        'burnout_risk' => 'Burnout Risico',
        'efficiency_trend' => 'Efficiëntie Trend',
        'efficiency_trend' => 'Efficiëntie Trend',
        'current_project' => 'Actieve Projecten (30d)',
        'manager_insight' => 'Manager Inzicht',
        'last_audited' => 'Laatst geanalyseerd',
        'status' => [
            'stable' => 'Stabiel',
            'increasing' => 'Stijgend',
            'decreasing' => 'Dalend',
        ],
    ],

    'messages' => [
        'watchdog_warning' => 'Kritieke prestatie-afwijking gedetecteerd. Controleer de projectdetails onmiddellijk.',
    ],

    'stats' => [
        'total_hours' => 'Totaal Gewerkt',
        'efficiency' => 'Efficiëntie',
        'projects_count' => 'Actieve Projecten',
    ],

    'empty_state' => [
        'title' => 'Geen Gegevens Beschikbaar',
        'description' => 'Er zijn geen geregistreerde werkuren gevonden voor :name binnen de geselecteerde reeks.',
        'action_this_month' => 'Bekijk Vorige Maand',
        'action_previous_year' => 'Bekijk Vorig Jaar',
        'erp_unavailable_title' => 'ERP Tijdelijk Niet Beschikbaar',
        'erp_unavailable_description' => 'De verbinding met het beheersysteem is verbroken. Gegevens kunnen tijdelijk niet worden geladen.',
        'erp_unavailable_retry' => 'Probeer Opnieuw',
        'no_activity_title' => 'Geen Activiteit in Deze Periode',
        'no_activity_description' => 'Er zijn geen werkuren geregistreerd voor :name in de geselecteerde periode. Kies een andere tijdsperiode.',
        'no_activity_suggestion' => 'Bekijk Vorig Semester',
    ],

    'dashboard' => [
        'active_range' => 'ACTIEF BEREIK',
        'global_load' => 'TOTALE BELASTING',
        'project_showcase' => 'PROJECT OVERZICHT',
        'project_insight' => 'Project Inzicht',
        'efficiency' => 'Efficiëntie',
        'verified_match' => 'Geverifieerde Match',
        'view_archives' => 'Archief Bekijken',
        'custom_range' => 'Aangepast Bereik',
        'loading' => [
            'focus' => 'Intelligentie Focus',
            'sync' => 'Analyses synchroniseren...',
            'stage' => 'Analyse Fase',
        ],
    ],
];
