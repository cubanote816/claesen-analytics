<?php

// CLA-713: hot leads page.
return [
    'navigation_label' => 'Prospects chauds',
    'title' => 'Prospects chauds',
    'subheading' => 'Prospects qui ont réagi à nos campagnes et n\'ont pas été contactés depuis. Score le plus élevé en premier.',
    'columns' => [
        'club' => 'Club',
        'sport' => 'Sport',
        'region' => 'Région',
        'score' => 'Score',
        'reasons' => 'Pourquoi',
        'last_activity' => 'Dernière activité',
        'last_contact' => 'Dernier contact',
        'never' => 'Jamais',
    ],
    'filters' => [
        'min_score' => 'Score minimum',
        'sport' => 'Sport',
        'region' => 'Région',
    ],
    'empty' => [
        'heading' => 'Aucun prospect chaud',
        'description' => 'Tous les prospects intéressés ont été contactés, ou aucun score n\'a encore été calculé.',
    ],
];
