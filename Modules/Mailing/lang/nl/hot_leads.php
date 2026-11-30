<?php

// CLA-713: hot leads page.
return [
    'navigation_label' => 'Hot leads',
    'title' => 'Hot leads',
    'subheading' => 'Prospecten die op onze campagnes reageerden en sindsdien niet gecontacteerd zijn. Hoogste score eerst.',
    'columns' => [
        'club' => 'Club',
        'sport' => 'Sport',
        'region' => 'Regio',
        'score' => 'Score',
        'reasons' => 'Waarom',
        'last_activity' => 'Laatste activiteit',
        'last_contact' => 'Laatste contact',
        'never' => 'Nooit',
    ],
    'filters' => [
        'min_score' => 'Minimale score',
        'sport' => 'Sport',
        'region' => 'Regio',
    ],
    'empty' => [
        'heading' => 'Geen hot leads',
        'description' => 'Alle geïnteresseerde prospecten zijn gecontacteerd, of er is nog geen score berekend.',
    ],
];
