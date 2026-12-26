<?php

// Manual suppression list page.
return [
    'navigation_label' => 'Blokkeerlijst',
    'title' => 'Blokkeerlijst',
    'subheading' => 'Adressen waarnaar geen enkele campagne verstuurt.',
    'columns' => [
        'email' => 'E-mail',
        'reason' => 'Reden',
        'campaign' => 'Campagne',
        'notes' => 'Notities',
        'suppressed_at' => 'Geblokkeerd op',
        'suppressed_by' => 'Geblokkeerd door',
    ],
    'empty' => [
        'heading' => 'Geen geblokkeerde adressen',
        'description' => 'Geblokkeerde adressen verschijnen hier.',
    ],
    'actions' => [
        'suppress' => 'Adres blokkeren',
    ],
    'form' => [
        'email' => 'E-mail',
        'reason' => 'Reden',
        'campaign' => 'Bronkampagne (optioneel)',
        'notes' => 'Notities',
    ],
    'notifications' => [
        'suppressed' => 'Adres geblokkeerd',
        'downgrade_blocked' => 'Blokkering niet gewijzigd',
        'downgrade_blocked_body' => 'Een permanente blokkering kan niet naar een niet-permanente reden worden gewijzigd.',
    ],
];
