<?php

return [
    'navigation' => 'Checklisten',
    'model_label' => 'Checkliste',
    'plural_model_label' => 'Checklisten',
    'sections' => [
        'general' => 'Allgemeine Informationen',
        'questions' => 'Fragen',
        'allowed_answers' => 'Erlaubte Antworten',
        'allowed_answers_hint' => 'Wählen Sie, welche Antworten für diese Frage verfügbar sind.',
    ],
    'fields' => [
        'name' => 'Name',
        'description' => 'Beschreibung',
        'is_active' => 'Aktiv',
        'question_text' => 'Fragetext',
        'is_required' => 'Erforderlich',
        'type' => 'Checklistentyp',
        'type_column' => 'Typ',
        'question_nl' => 'Frage (Niederländisch)',
        'allow_yes' => 'Ja',
        'allow_no' => 'Nein',
        'allow_na' => 'N/A',
        'order' => 'Reihenfolge',
        'questions_count' => 'Anzahl der Fragen',
        'created_at' => 'Erstellt am',
        'updated_at' => 'Zuletzt geändert',
    ],
    'types' => [
        'inspection' => 'Baustelleninspektion (VCA)',
        'incident' => 'Vorfallbericht',
    ],
    'actions' => [
        'add_question' => 'Frage hinzufügen',
    ],
    'validation' => [
        'at_least_one_answer' => 'Mindestens eine Antwort muss erlaubt sein.',
    ],
];
