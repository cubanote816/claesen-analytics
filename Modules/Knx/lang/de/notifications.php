<?php

return [
    // Notification titles, keyed by `kind` (KNX-54). The summary is built from the
    // row's own data at the call site; the title is the line the inbox shows.
    'device_registered' => 'Neues Gerät registriert',
    'board_created' => 'Neuer Verteilerkasten gemeldet',
    'module_added' => 'Neues Modul gemeldet',
    'module_changed' => 'Modul geändert',
    'address_conflict' => 'Adresskonflikt gemeldet',
    'intent_changed' => 'Absicht geändert',
    'issue_reported' => 'Vorfall gemeldet',
    'malfunction_reported' => 'Störung gemeldet',
    'malfunction_status_changed' => 'Störung aktualisiert',
    'visit_closed' => 'Besuch abgeschlossen',
];
