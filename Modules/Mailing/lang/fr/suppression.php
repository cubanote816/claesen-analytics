<?php

// Manual suppression list page.
return [
    'navigation_label' => 'Liste de suppression',
    'title' => 'Liste de suppression',
    'subheading' => 'Adresses auxquelles aucune campagne n\'enverra de message.',
    'columns' => [
        'email' => 'E-mail',
        'reason' => 'Motif',
        'campaign' => 'Campagne',
        'notes' => 'Notes',
        'suppressed_at' => 'Supprimée le',
        'suppressed_by' => 'Supprimée par',
    ],
    'empty' => [
        'heading' => 'Aucune adresse supprimée',
        'description' => 'Les adresses supprimées apparaîtront ici.',
    ],
    'actions' => [
        'suppress' => 'Supprimer l\'adresse',
    ],
    'form' => [
        'email' => 'E-mail',
        'reason' => 'Motif',
        'campaign' => 'Campagne d\'origine (facultatif)',
        'notes' => 'Notes',
    ],
    'notifications' => [
        'suppressed' => 'Adresse supprimée',
        'downgrade_blocked' => 'Suppression inchangée',
        'downgrade_blocked_body' => 'Une suppression permanente ne peut pas être remplacée par un motif non permanent.',
    ],
];
