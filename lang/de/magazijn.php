<?php

// KNX-78: the Magazijn section of the Bertels panel (de).
return [
    'stock' => [
        'navigation_label' => 'Bestand',
        'model_label' => 'Produkt',
        'plural_model_label' => 'Bestand',
        'product' => 'Produkt',
        'count' => 'Zählung',
        'not_counted' => 'Nicht gezählt',
    ],
    'fields' => [
        'barcode' => 'Barcode',
        'reference' => 'Referenz',
        'name' => 'Bezeichnung',
        'brand' => 'Marke',
        'warehouse' => 'Lager',
        'location' => 'Lagerplatz',
        'other_locations' => 'Auch bei',
        'unit' => 'Einheit',
        'quantity' => 'Menge',
        'counted_by' => 'Gezählt von',
        'counted_at' => 'Gezählt am',
    ],
    'filters' => [
        'status' => 'Status',
        'counted' => 'Gezählt',
        'pending' => 'Noch nicht gezählt',
    ],
    'history' => [
        'heading' => 'Verlauf der Zählungen',
        'when' => 'Wann',
        'previous' => 'Vorher',
        'new' => 'Neu',
        'user' => 'Benutzer',
    ],
    'actions' => [
        'export' => 'Exportieren',
        'export_submit' => 'Herunterladen',
        'correct_count' => 'Zählung korrigieren',
        'correct_count_submit' => 'Zählung speichern',
        'sync_now' => 'Jetzt synchronisieren',
    ],
    'export' => [
        'scope' => 'Welche Produkte',
        'counted' => 'Nur gezählte Produkte',
        'all' => 'Alle aktiven Produkte',
    ],
    'sync' => [
        'title' => 'CAFCA-Synchronisierung',
        'navigation_label' => 'CAFCA-Synchronisierung',
        'description' => 'Das Lager kopiert die Produkte aus CAFCA jede Stunde (6:00–19:00). Die Kopie ändert nie die Zählungen.',
        'recent_runs' => 'Letzte Läufe',
        'never' => 'Es wurde noch keine Synchronisierung ausgeführt.',
        'busy_tooltip' => 'Eine Synchronisierung läuft bereits. Versuchen Sie es erneut, wenn sie fertig ist.',
        'columns' => [
            'status' => 'Status',
            'started_at' => 'Gestartet',
            'finished_at' => 'Beendet',
            'products_read' => 'Gelesene Produkte',
            'products_deactivated' => 'Deaktiviert',
            'error' => 'Fehler',
        ],
        'status' => [
            'running' => 'Läuft',
            'ok' => 'OK',
            'partial' => 'Teilweise',
            'failed' => 'Fehlgeschlagen',
        ],
    ],
    'notifications' => [
        'stock_changed_title' => 'Jemand hat dieses Produkt inzwischen gezählt',
        'stock_changed_body' => 'Es wurde nichts gespeichert. Schließen Sie dieses Fenster, prüfen Sie die neue Zählung und korrigieren Sie sie bei Bedarf erneut.',
        'count_saved_title' => 'Zählung gespeichert',
        'sync_busy_title' => 'Eine Synchronisierung läuft bereits',
        'sync_queued_title' => 'Synchronisierung eingereiht',
        'sync_queued_body' => 'Die Synchronisierung startet in Kürze. Laden Sie die Seite neu, um das Ergebnis zu sehen.',
    ],
    // KNX-82: the archived Inventaris sheets.
    'archive' => [
        'navigation_label' => 'Archiv',
        'model_label' => 'Archivzeile',
        'plural_model_label' => 'Archiv',
        'fields' => [
            'year' => 'Jahr',
            'sheet_row' => 'Zeile im Blatt',
            'block' => 'Block',
            'position' => 'Position',
            'unit_price' => 'Einzelpreis',
            'total' => 'Gesamt',
            'matched' => 'Entspricht einem Produkt',
        ],
        'blocks' => [
            'cafca' => 'CAFCA',
            'outside' => 'Außerhalb CAFCA',
        ],
        'matched' => [
            'all' => 'Alle',
            'yes' => 'Zugeordnet',
            'no' => 'Nicht zugeordnet',
        ],
        'actions' => [
            'export' => 'Archiv exportieren',
        ],
    ],
];
