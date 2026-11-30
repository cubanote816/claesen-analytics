<?php

// CLA-713: hot leads page.
return [
    'navigation_label' => 'Hot leads',
    'title' => 'Hot leads',
    'subheading' => 'Prospects who reacted to our campaigns and have not been contacted since. Highest score first.',
    'columns' => [
        'club' => 'Club',
        'sport' => 'Sport',
        'region' => 'Region',
        'score' => 'Score',
        'reasons' => 'Why',
        'last_activity' => 'Last activity',
        'last_contact' => 'Last contact',
        'never' => 'Never',
    ],
    'filters' => [
        'min_score' => 'Minimum score',
        'sport' => 'Sport',
        'region' => 'Region',
    ],
    'empty' => [
        'heading' => 'No hot leads',
        'description' => 'Every engaged prospect has been contacted, or no score has been calculated yet.',
    ],
];
