<?php

// CLA-746 (F5): alerte IA quotidienne pour les utilisateurs super_admin. Montants en EUR ; aucun texte du fournisseur n'est jamais affiché.
return [
    'title' => 'Alertes IA',
    'action' => 'Ouvrir Utilisation et coûts IA',
    'lines' => [
        'budget_80' => ':provider : :percent% du budget est utilisé (:spend € sur :budget €).',
        'budget_100' => ':provider : le budget est épuisé (:spend € sur :budget €, :percent%).',
        'credit_expiring' => ':provider : le crédit expire le :date (dans :days jours).',
        'insufficient_credit' => ':provider : :count appels ont échoué au cours des dernières 24 heures : crédit insuffisant.',
        'credentials_failing' => ':provider : :count appels ont échoué au cours des dernières 24 heures car les identifiants ne sont pas disponibles.',
    ],
    'mail' => [
        'subject' => '[:company] Alertes IA',
        'greeting' => 'Bonjour :name,',
        'intro' => 'Ces points IA requièrent votre attention :',
        'salutation' => 'Claesen Outdoor Lighting Platform',
    ],
];
