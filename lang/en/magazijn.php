<?php

// KNX-78: the Magazijn section of the Bertels panel (en).
return [
    'stock' => [
        'navigation_label' => 'Stock',
        'model_label' => 'product',
        'plural_model_label' => 'Stock',
        'product' => 'Product',
        'count' => 'Count',
        'not_counted' => 'Not counted',
    ],
    'fields' => [
        'barcode' => 'Barcode',
        'reference' => 'Reference',
        'name' => 'Description',
        'brand' => 'Brand',
        'warehouse' => 'Warehouse',
        'location' => 'Location',
        'other_locations' => 'Also at',
        'unit' => 'Unit',
        'quantity' => 'Quantity',
        'counted_by' => 'Counted by',
        'counted_at' => 'Counted on',
    ],
    'filters' => [
        'status' => 'Status',
        'counted' => 'Counted',
        'pending' => 'Not counted yet',
    ],
    'history' => [
        'heading' => 'History of counts',
        'when' => 'When',
        'previous' => 'Previous',
        'new' => 'New',
        'user' => 'User',
    ],
    'actions' => [
        'export' => 'Export',
        'export_submit' => 'Download',
        'correct_count' => 'Correct count',
        'correct_count_submit' => 'Save count',
        'sync_now' => 'Sync now',
    ],
    'export' => [
        'scope' => 'Which products',
        'counted' => 'Counted products only',
        'all' => 'All active products',
    ],
    'sync' => [
        'title' => 'CAFCA sync',
        'navigation_label' => 'CAFCA sync',
        'description' => 'The warehouse copies the products of CAFCA every hour (6:00–19:00). Stock counts are never changed by the copy.',
        'recent_runs' => 'Latest runs',
        'never' => 'No sync has run yet.',
        'busy_tooltip' => 'A sync is already running. Try again when it has finished.',
        'columns' => [
            'status' => 'Status',
            'started_at' => 'Started',
            'finished_at' => 'Finished',
            'products_read' => 'Products read',
            'products_deactivated' => 'Deactivated',
            'error' => 'Error',
        ],
        'status' => [
            'running' => 'Running',
            'ok' => 'OK',
            'partial' => 'Partial',
            'failed' => 'Failed',
        ],
    ],
    'notifications' => [
        'stock_changed_title' => 'Somebody counted this product meanwhile',
        'stock_changed_body' => 'Nothing was saved. Close this window, check the new count and correct it again if needed.',
        'count_saved_title' => 'Count saved',
        'sync_busy_title' => 'A sync is already running',
        'sync_queued_title' => 'Sync queued',
        'sync_queued_body' => 'The sync starts shortly. Reload the page to see the result.',
    ],
    // KNX-82: the archived Inventaris sheets.
    'archive' => [
        'navigation_label' => 'Archive',
        'model_label' => 'archived line',
        'plural_model_label' => 'Archive',
        'fields' => [
            'year' => 'Year',
            'sheet_row' => 'Sheet row',
            'block' => 'Block',
            'position' => 'Position',
            'unit_price' => 'Unit price',
            'total' => 'Total',
            'matched' => 'Matches a product',
        ],
        'blocks' => [
            'cafca' => 'CAFCA',
            'outside' => 'Outside CAFCA',
        ],
        'matched' => [
            'all' => 'All',
            'yes' => 'Matched',
            'no' => 'Not matched',
        ],
        'actions' => [
            'export' => 'Export archive',
        ],
    ],
];
