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
    'actions' => [
        'ai_summary' => 'Résumé IA',
    ],
    'panel' => [
        'title' => 'Résumé IA pour :club',
        'disclaimer' => 'Généré par l\'IA à partir des données d\'engagement. Vérifiez-le avant de l\'utiliser : rien n\'est envoyé ni enregistré.',
        'summary' => 'Pourquoi ce prospect',
        'next_step' => 'Prochaine étape suggérée',
        'email' => 'Brouillon de mail de suivi',
        'subject' => 'Objet',
        'copy' => 'Copier le mail',
        'copied' => 'Copié',
        'close' => 'Fermer',
    ],
    'notifications' => [
        'ai_failed' => 'Le résumé IA n\'a pas pu être créé',
        'ai_failed_body' => 'Réessayez plus tard, ou vérifiez le fournisseur sur l\'écran Fournisseurs d\'IA.',
    ],
    'empty' => [
        'heading' => 'Aucun prospect chaud',
        'description' => 'Tous les prospects intéressés ont été contactés, ou aucun score n\'a encore été calculé.',
    ],
];
