<?php

return [
    // A malfunction has a validated cycle (KNX-56); this is the 422 when a step is skipped.
    'transition_invalid' => 'Cette transition de panne n’est pas autorisée (:from → :to).',
    'status_not_for_lifecycle' => 'Ce statut ne correspond pas à ce type de conflit.',
];
