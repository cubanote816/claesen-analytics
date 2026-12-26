<?php

return [
    'navigation' => 'Checklists',
    'model_label' => 'Checklist',
    'plural_model_label' => 'Checklists',
    'sections' => [
        'general' => 'Algemene Informatie',
        'questions' => 'Vragen',
        'allowed_answers' => 'Toegestane Antwoorden',
        'allowed_answers_hint' => 'Selecteer welke antwoordopties beschikbaar zijn voor deze vraag.',
    ],
    'fields' => [
        'name' => 'Naam',
        'description' => 'Beschrijving',
        'is_active' => 'Is Actief',
        'question_text' => 'Vraagtekst',
        'is_required' => 'Verplicht',
        'type' => 'Type Checklist / Groep',
        'type_column' => 'Type / Groep',
        'question_nl' => 'Vraag (Nederlands)',
        'allow_yes' => 'Ja',
        'allow_no' => 'Nee',
        'allow_na' => 'N.V.T.',
        'order' => 'Volgorde',
        'questions_count' => 'Aantal Vragen',
        'created_at' => 'Aangemaakt op',
        'updated_at' => 'Laatst gewijzigd',
    ],
    'types' => [
        'inspection' => 'Werfinspectie (VCA)',
        'incident' => 'Incidentmelding',
    ],
    'actions' => [
        'add_question' => 'Nieuwe Vraag Toevoegen',
    ],
    'validation' => [
        'at_least_one_answer' => 'Minstens één antwoordmogelijkheid moet zijn toegestaan.',
    ],
];
