<?php

// Manual suppression list page.
return [
    'navigation_label' => 'Suppression list',
    'title' => 'Suppression list',
    'subheading' => 'Addresses that no campaign will send to.',
    'columns' => [
        'email' => 'Email',
        'reason' => 'Reason',
        'campaign' => 'Campaign',
        'notes' => 'Notes',
        'suppressed_at' => 'Suppressed at',
        'suppressed_by' => 'Suppressed by',
    ],
    'empty' => [
        'heading' => 'No suppressed addresses',
        'description' => 'Suppressed addresses will appear here.',
    ],
    'actions' => [
        'suppress' => 'Suppress address',
    ],
    'form' => [
        'email' => 'Email',
        'reason' => 'Reason',
        'campaign' => 'Source campaign (optional)',
        'notes' => 'Notes',
    ],
    'notifications' => [
        'suppressed' => 'Address suppressed',
        'downgrade_blocked' => 'Suppression not changed',
        'downgrade_blocked_body' => 'A permanent suppression cannot be changed to a non-permanent reason.',
    ],
];
