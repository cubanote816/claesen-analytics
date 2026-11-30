<?php

// CLA-713: hot leads page.
return [
    'navigation_label' => 'Heiße Leads',
    'title' => 'Heiße Leads',
    'subheading' => 'Interessenten, die auf unsere Kampagnen reagiert haben und seitdem nicht kontaktiert wurden. Höchste Punktzahl zuerst.',
    'columns' => [
        'club' => 'Verein',
        'sport' => 'Sport',
        'region' => 'Region',
        'score' => 'Punktzahl',
        'reasons' => 'Warum',
        'last_activity' => 'Letzte Aktivität',
        'last_contact' => 'Letzter Kontakt',
        'never' => 'Nie',
    ],
    'filters' => [
        'min_score' => 'Mindestpunktzahl',
        'sport' => 'Sport',
        'region' => 'Region',
    ],
    'empty' => [
        'heading' => 'Keine heißen Leads',
        'description' => 'Alle interessierten Interessenten wurden kontaktiert, oder es wurde noch keine Punktzahl berechnet.',
    ],
];
