<?php

// CLA-714: AI providers screen. CLA-811: dynamic provider registration.
return [
    'navigation_label' => 'AI-providers',
    'title' => 'AI-providers',
    'sections' => [
        'keys' => 'API-sleutels',
        'keys_desc' => 'De sleutels blijven in de serverconfiguratie (.env). Deze pagina toont of bewaart ze nooit.',
        'registered_providers' => 'Geregistreerde providers',
        'registered_providers_desc' => 'Ingebouwde providers (Gemini, Anthropic) zijn altijd beschikbaar. Voeg OpenAI-compatibele providers toe zonder code te deployen.',
        'task_assignments' => 'Taakinstellingen',
    ],
    'tasks' => [
        'lead_summary' => 'Leadsamenvatting (hot leads)',
    ],
    'fields' => [
        'provider' => 'Provider',
        'model' => 'Model',
        'use_configuration' => 'Configuratie gebruiken',
        'key' => 'Providersleutel',
        'key_help' => 'Kleine letters, bijv. deepseek of groq. Kan na aanmaken niet worden gewijzigd.',
        'label' => 'Weergavenaam',
        'driver' => 'Driver',
        'base_url' => 'Basis-URL',
        'base_url_help' => 'Root-URL van de OpenAI-compatibele API, bijv. https://api.deepseek.com',
        'api_key_env_var' => 'API-sleutel omgevingsvariabele',
        'api_key_env_var_help' => 'Naam van de omgevingsvariabele met de API-sleutel, bijv. DEEPSEEK_API_KEY',
        'models' => 'Toegestane modellen',
        'models_help' => 'Druk Enter na elke modelnaam.',
        'is_active' => 'Actief',
    ],
    'drivers' => [
        'openai_compat' => 'OpenAI-compatibel',
    ],
    'badges' => [
        'builtin' => 'Ingebouwd',
        'custom' => 'Aangepast',
        'active' => 'Actief',
        'inactive' => 'Inactief',
    ],
    'actions' => [
        'test' => 'Testen',
        'save' => 'Opslaan',
        'add_provider' => 'Provider toevoegen',
        'edit_provider' => 'Provider bewerken',
        'delete_provider' => 'Provider verwijderen',
        'view_grid' => 'Raster',
        'view_list' => 'Lijst',
    ],
    'notifications' => [
        'saved_title' => 'AI-instellingen opgeslagen',
        'save_failed_title' => 'AI-instellingen niet opgeslagen',
        'test_ok_title' => 'De provider heeft geantwoord',
        'test_ok_body' => ':provider · :model · :ms ms',
        'test_failed_title' => 'De test is mislukt',
        'provider_created_title' => 'Provider toegevoegd',
        'provider_updated_title' => 'Provider bijgewerkt',
        'provider_deleted_title' => 'Provider verwijderd',
    ],
    'effective' => 'In gebruik: :provider · :model (:source)',
    'effective_invalid' => 'De huidige instelling is ongeldig: :reason',
    'sources' => [
        'screen' => 'gekozen op dit scherm',
        'task_config' => 'taakconfiguratie',
        'default_config' => 'standaardconfiguratie',
    ],
    'keys' => [
        'configured' => 'ingesteld',
        'missing' => 'niet ingesteld',
    ],
    'delete_confirm' => '":label" verwijderen?',
    'delete_confirm_description' => 'Taken die momenteel aan deze provider zijn gekoppeld, vallen terug op de standaardconfiguratie.',
];
