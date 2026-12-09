<?php

// Manual suppression list page.
return [
    'navigation_label' => 'Sperrliste',
    'title' => 'Sperrliste',
    'subheading' => 'Adressen, an die keine Kampagne versendet.',
    'columns' => [
        'email' => 'E-Mail',
        'reason' => 'Grund',
        'campaign' => 'Kampagne',
        'notes' => 'Notizen',
        'suppressed_at' => 'Gesperrt am',
        'suppressed_by' => 'Gesperrt von',
    ],
    'empty' => [
        'heading' => 'Keine gesperrten Adressen',
        'description' => 'Gesperrte Adressen erscheinen hier.',
    ],
    'actions' => [
        'suppress' => 'Adresse sperren',
    ],
    'form' => [
        'email' => 'E-Mail',
        'reason' => 'Grund',
        'campaign' => 'Ursprungskampagne (optional)',
        'notes' => 'Notizen',
    ],
    'notifications' => [
        'suppressed' => 'Adresse gesperrt',
        'downgrade_blocked' => 'Sperre unverändert',
        'downgrade_blocked_body' => 'Eine dauerhafte Sperre kann nicht auf einen nicht dauerhaften Grund geändert werden.',
    ],
];
