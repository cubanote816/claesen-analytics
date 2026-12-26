<?php

// CLA-748 — copy for the error pages in resources/views/errors.
return [
    'product' => 'Backoffice',
    'company' => 'Claesen Verlichting',

    'not_found' => [
        'title' => 'Page not found · Claesen Backoffice',
        'eyebrow' => 'Error 404',
        'heading' => 'Nothing to light up here.',
        'lead' => 'This page doesn\'t exist or is no longer available. The record may have been deleted, or the link you followed is out of date.',
        'requested' => 'Requested address',
        'dashboard' => 'Go to dashboard',
        'back' => 'Go back',
        'reference' => 'Reference',
    ],

    'maintenance' => [
        'title' => 'Maintenance in progress · Claesen Backoffice',
        'badge' => 'Maintenance',
        'eyebrow' => 'Scheduled maintenance',
        'heading' => 'Lights back on in a few minutes.',
        'lead' => 'We\'re installing an update to the backoffice. Your saved work is safe, and this page reopens the backoffice by itself as soon as it\'s ready.',
        'started' => 'Started',
        'next_check' => 'Next automatic check',
        'check_every' => 'This page checks again automatically every :seconds seconds.',
        'check_now' => 'Check again now',
        'unsaved' => 'Unsaved form changes may need to be entered again.',
    ],
];
