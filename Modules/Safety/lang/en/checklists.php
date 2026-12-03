<?php

return [
    'navigation' => 'Checklists',
    'model_label' => 'Checklist',
    'plural_model_label' => 'Checklists',
    'sections' => [
        'general' => 'General Information',
        'questions' => 'Questions',
        'allowed_answers' => 'Allowed answers',
        'allowed_answers_hint' => 'Select which answers are available for this question.',
    ],
    'fields' => [
        'name' => 'Name',
        'description' => 'Description',
        'is_active' => 'Is Active',
        'question_text' => 'Question Text',
        'is_required' => 'Required',
        'type' => 'Checklist type',
        'type_column' => 'Type',
        'question_nl' => 'Question (Dutch)',
        'allow_yes' => 'Yes',
        'allow_no' => 'No',
        'allow_na' => 'N/A',
        'order' => 'Order',
        'questions_count' => 'Number of questions',
        'created_at' => 'Created at',
        'updated_at' => 'Last changed',
    ],
    'types' => [
        'inspection' => 'Site inspection (VCA)',
        'incident' => 'Incident report',
    ],
    'actions' => [
        'add_question' => 'Add question',
    ],
    'validation' => [
        'at_least_one_answer' => 'At least one answer must be allowed.',
    ],
];
