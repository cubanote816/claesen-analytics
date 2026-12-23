<?php

// KNX-78: the Magazijn section of the Bertels panel (nl).
return [
    'stock' => [
        'navigation_label' => 'Voorraad',
        'model_label' => 'product',
        'plural_model_label' => 'Voorraad',
        'product' => 'Product',
        'count' => 'Telling',
        'not_counted' => 'Niet geteld',
    ],
    'fields' => [
        'barcode' => 'Barcode',
        'reference' => 'Referentie',
        'name' => 'Omschrijving',
        'brand' => 'Merk',
        'warehouse' => 'Magazijn',
        'location' => 'Locatie',
        'other_locations' => 'Ook op',
        'unit' => 'Eenheid',
        'quantity' => 'Aantal',
        'counted_by' => 'Geteld door',
        'counted_at' => 'Geteld op',
    ],
    'filters' => [
        'status' => 'Status',
        'counted' => 'Geteld',
        'pending' => 'Nog niet geteld',
    ],
    'history' => [
        'heading' => 'Geschiedenis van tellingen',
        'when' => 'Wanneer',
        'previous' => 'Vorige',
        'new' => 'Nieuw',
        'user' => 'Gebruiker',
    ],
    'actions' => [
        'export' => 'Exporteren',
        'export_submit' => 'Downloaden',
        'correct_count' => 'Telling corrigeren',
        'correct_count_submit' => 'Telling opslaan',
        'sync_now' => 'Nu synchroniseren',
    ],
    'export' => [
        'scope' => 'Welke producten',
        'counted' => 'Alleen getelde producten',
        'all' => 'Alle actieve producten',
    ],
    'sync' => [
        'title' => 'CAFCA-synchronisatie',
        'navigation_label' => 'CAFCA-synchronisatie',
        'description' => 'Het magazijn kopieert elk uur (6:00–19:00) de producten uit CAFCA. De voorraadtellingen worden door de kopie nooit gewijzigd.',
        'recent_runs' => 'Laatste uitvoeringen',
        'never' => 'Er is nog geen synchronisatie uitgevoerd.',
        'busy_tooltip' => 'Er loopt al een synchronisatie. Probeer opnieuw als ze klaar is.',
        'columns' => [
            'status' => 'Status',
            'started_at' => 'Gestart',
            'finished_at' => 'Klaar',
            'products_read' => 'Producten gelezen',
            'products_deactivated' => 'Gedeactiveerd',
            'error' => 'Fout',
        ],
        'status' => [
            'running' => 'Bezig',
            'ok' => 'OK',
            'partial' => 'Gedeeltelijk',
            'failed' => 'Mislukt',
        ],
    ],
    'notifications' => [
        'stock_changed_title' => 'Iemand heeft dit product ondertussen geteld',
        'stock_changed_body' => 'Er is niets opgeslagen. Sluit dit venster, bekijk de nieuwe telling en corrigeer ze indien nodig opnieuw.',
        'count_saved_title' => 'Telling opgeslagen',
        'sync_busy_title' => 'Er loopt al een synchronisatie',
        'sync_queued_title' => 'Synchronisatie in de wachtrij',
        'sync_queued_body' => 'De synchronisatie start zo meteen. Laad de pagina opnieuw om het resultaat te zien.',
    ],
    // KNX-82: the archived Inventaris sheets.
    'archive' => [
        'navigation_label' => 'Archief',
        'model_label' => 'archieflijn',
        'plural_model_label' => 'Archief',
        'fields' => [
            'year' => 'Jaar',
            'sheet_row' => 'Rij in blad',
            'block' => 'Blok',
            'position' => 'Positie',
            'unit_price' => 'Eenheidsprijs',
            'total' => 'Totaal',
            'matched' => 'Komt overeen met een product',
        ],
        'blocks' => [
            'cafca' => 'CAFCA',
            'outside' => 'Buiten CAFCA',
        ],
        'matched' => [
            'all' => 'Alle',
            'yes' => 'Gekoppeld',
            'no' => 'Niet gekoppeld',
        ],
        'actions' => [
            'export' => 'Archief exporteren',
        ],
    ],
];
