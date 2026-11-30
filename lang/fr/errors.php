<?php

// CLA-748 — copy for the error pages in resources/views/errors.
return [
    'product' => 'Backoffice',
    'company' => 'Claesen Verlichting',

    'not_found' => [
        'title' => 'Page introuvable · Claesen Backoffice',
        'eyebrow' => 'Erreur 404',
        'heading' => 'Rien à éclairer ici.',
        'lead' => 'Cette page n\'existe pas ou n\'est plus disponible. L\'enregistrement a peut-être été supprimé, ou le lien que vous avez suivi est obsolète.',
        'requested' => 'Adresse demandée',
        'dashboard' => 'Aller au tableau de bord',
        'back' => 'Retour',
        'reference' => 'Référence',
    ],

    'maintenance' => [
        'title' => 'Maintenance en cours · Claesen Backoffice',
        'badge' => 'Maintenance',
        'eyebrow' => 'Maintenance planifiée',
        'heading' => 'La lumière revient dans quelques minutes.',
        'lead' => 'Nous installons une mise à jour du backoffice. Votre travail enregistré est en sécurité, et cette page rouvre le backoffice d\'elle-même dès qu\'il est prêt.',
        'started' => 'Commencée',
        'next_check' => 'Prochaine vérification automatique',
        'check_every' => 'Cette page vérifie automatiquement toutes les :seconds secondes.',
        'check_now' => 'Vérifier maintenant',
        'unsaved' => 'Les modifications non enregistrées d\'un formulaire devront peut-être être saisies à nouveau.',
    ],
];
