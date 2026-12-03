<?php

// CLA-713: hot leads page.
return [
    'navigation_label' => 'Hot leads',
    'title' => 'Hot leads',
    'subheading' => 'Prospecten die op onze campagnes reageerden en sindsdien niet gecontacteerd zijn. Hoogste score eerst.',
    'columns' => [
        'club' => 'Club',
        'sport' => 'Sport',
        'region' => 'Regio',
        'score' => 'Score',
        'reasons' => 'Waarom',
        'last_activity' => 'Laatste activiteit',
        'last_contact' => 'Laatste contact',
        'never' => 'Nooit',
    ],
    'filters' => [
        'min_score' => 'Minimale score',
        'sport' => 'Sport',
        'region' => 'Regio',
    ],
    'actions' => [
        'ai_summary' => 'AI-samenvatting',
    ],
    'panel' => [
        'title' => 'AI-samenvatting voor :club',
        'disclaimer' => 'Door AI gemaakt op basis van de engagementgegevens. Controleer het voor je het gebruikt: er wordt niets verstuurd of bewaard.',
        'summary' => 'Waarom deze lead',
        'next_step' => 'Voorgestelde volgende stap',
        'email' => 'Ontwerp van opvolgmail',
        'subject' => 'Onderwerp',
        'copy' => 'Mail kopiëren',
        'copied' => 'Gekopieerd',
        'close' => 'Sluiten',
    ],
    'notifications' => [
        'ai_failed' => 'De AI-samenvatting kon niet worden gemaakt',
        'ai_failed_body' => 'Probeer het later opnieuw, of controleer de provider op het scherm AI-providers.',
    ],
    'empty' => [
        'heading' => 'Geen hot leads',
        'description' => 'Alle geïnteresseerde prospecten zijn gecontacteerd, of er is nog geen score berekend.',
    ],
];
