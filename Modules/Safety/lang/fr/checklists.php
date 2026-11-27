<?php

return [
    'navigation' => 'Listes de contrôle',
    'model_label' => 'Liste de contrôle',
    'plural_model_label' => 'Listes de contrôle',
    'sections' => [
        'general' => 'Informations générales',
        'questions' => 'Questions',
        'allowed_answers' => 'Réponses autorisées',
        'allowed_answers_hint' => 'Choisissez les réponses disponibles pour cette question.',
    ],
    'fields' => [
        'name' => 'Nom',
        'description' => 'Description',
        'is_active' => 'Actif',
        'question_text' => 'Texte de la question',
        'is_required' => 'Obligatoire',
        'type' => 'Type de liste de contrôle',
        'type_column' => 'Type',
        'question_nl' => 'Question (néerlandais)',
        'allow_yes' => 'Oui',
        'allow_no' => 'Non',
        'allow_na' => 'N/A',
        'order' => 'Ordre',
        'questions_count' => 'Nombre de questions',
        'created_at' => 'Créée le',
        'updated_at' => 'Dernière modification',
    ],
    'types' => [
        'inspection' => 'Inspection de chantier (VCA)',
        'incident' => 'Rapport d\'incident',
    ],
    'actions' => [
        'add_question' => 'Ajouter une question',
    ],
    'validation' => [
        'at_least_one_answer' => 'Au moins une réponse doit être autorisée.',
    ],
];
