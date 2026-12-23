<?php

// KNX-78: the Magazijn section of the Bertels panel (fr).
return [
    'stock' => [
        'navigation_label' => 'Stock',
        'model_label' => 'produit',
        'plural_model_label' => 'Stock',
        'product' => 'Produit',
        'count' => 'Comptage',
        'not_counted' => 'Non compté',
    ],
    'fields' => [
        'barcode' => 'Code-barres',
        'reference' => 'Référence',
        'name' => 'Désignation',
        'brand' => 'Marque',
        'warehouse' => 'Entrepôt',
        'location' => 'Emplacement',
        'other_locations' => 'Aussi à',
        'unit' => 'Unité',
        'quantity' => 'Quantité',
        'counted_by' => 'Compté par',
        'counted_at' => 'Compté le',
    ],
    'filters' => [
        'status' => 'Statut',
        'counted' => 'Compté',
        'pending' => 'Pas encore compté',
    ],
    'history' => [
        'heading' => 'Historique des comptages',
        'when' => 'Quand',
        'previous' => 'Précédent',
        'new' => 'Nouveau',
        'user' => 'Utilisateur',
    ],
    'actions' => [
        'export' => 'Exporter',
        'export_submit' => 'Télécharger',
        'correct_count' => 'Corriger le comptage',
        'correct_count_submit' => 'Enregistrer le comptage',
        'sync_now' => 'Synchroniser maintenant',
    ],
    'export' => [
        'scope' => 'Quels produits',
        'counted' => 'Produits comptés uniquement',
        'all' => 'Tous les produits actifs',
    ],
    'sync' => [
        'title' => 'Synchronisation CAFCA',
        'navigation_label' => 'Synchronisation CAFCA',
        'description' => 'L\'entrepôt copie les produits de CAFCA toutes les heures (6 h–19 h). La copie ne modifie jamais les comptages.',
        'recent_runs' => 'Dernières exécutions',
        'never' => 'Aucune synchronisation n\'a encore été exécutée.',
        'busy_tooltip' => 'Une synchronisation est déjà en cours. Réessayez quand elle sera terminée.',
        'columns' => [
            'status' => 'Statut',
            'started_at' => 'Démarrée',
            'finished_at' => 'Terminée',
            'products_read' => 'Produits lus',
            'products_deactivated' => 'Désactivés',
            'error' => 'Erreur',
        ],
        'status' => [
            'running' => 'En cours',
            'ok' => 'OK',
            'partial' => 'Partielle',
            'failed' => 'Échec',
        ],
    ],
    'notifications' => [
        'stock_changed_title' => 'Quelqu\'un a compté ce produit entre-temps',
        'stock_changed_body' => 'Rien n\'a été enregistré. Fermez cette fenêtre, vérifiez le nouveau comptage et corrigez-le à nouveau si nécessaire.',
        'count_saved_title' => 'Comptage enregistré',
        'sync_busy_title' => 'Une synchronisation est déjà en cours',
        'sync_queued_title' => 'Synchronisation mise en file',
        'sync_queued_body' => 'La synchronisation démarre sous peu. Rechargez la page pour voir le résultat.',
    ],
    // KNX-82: the archived Inventaris sheets.
    'archive' => [
        'navigation_label' => 'Archives',
        'model_label' => 'ligne archivée',
        'plural_model_label' => 'Archives',
        'fields' => [
            'year' => 'Année',
            'sheet_row' => 'Ligne de la feuille',
            'block' => 'Bloc',
            'position' => 'Emplacement',
            'unit_price' => 'Prix unitaire',
            'total' => 'Total',
            'matched' => 'Correspond à un produit',
        ],
        'blocks' => [
            'cafca' => 'CAFCA',
            'outside' => 'Hors CAFCA',
        ],
        'matched' => [
            'all' => 'Tous',
            'yes' => 'Associé',
            'no' => 'Non associé',
        ],
        'actions' => [
            'export' => 'Exporter les archives',
        ],
    ],
];
