<?php

return [
    // Notification titles, keyed by `kind` (KNX-54). The summary is built from the
    // row's own data at the call site; the title is the line the inbox shows.
    'device_registered' => 'Nouvel appareil enregistré',
    'board_created' => 'Nouveau tableau électrique signalé',
    'module_added' => 'Nouveau module signalé',
    'module_changed' => 'Module modifié',
    'address_conflict' => 'Conflit d’adresse signalé',
    'intent_changed' => 'Intention modifiée',
    'issue_reported' => 'Incident signalé',
    'malfunction_reported' => 'Panne signalée',
    'malfunction_status_changed' => 'Panne mise à jour',
    'visit_closed' => 'Visite clôturée',
];
