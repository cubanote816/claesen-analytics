<?php

// CLA-713: hot leads page.
return [
    'navigation_label' => 'Heiße Leads',
    'title' => 'Heiße Leads',
    'subheading' => 'Interessenten, die auf unsere Kampagnen reagiert haben und seitdem nicht kontaktiert wurden. Höchste Punktzahl zuerst.',
    'columns' => [
        'club' => 'Verein',
        'sport' => 'Sport',
        'region' => 'Region',
        'score' => 'Punktzahl',
        'reasons' => 'Warum',
        'last_activity' => 'Letzte Aktivität',
        'last_contact' => 'Letzter Kontakt',
        'never' => 'Nie',
    ],
    'filters' => [
        'min_score' => 'Mindestpunktzahl',
        'sport' => 'Sport',
        'region' => 'Region',
    ],
    'actions' => [
        'ai_summary' => 'KI-Zusammenfassung',
    ],
    'panel' => [
        'title' => 'KI-Zusammenfassung für :club',
        'disclaimer' => 'Von der KI aus den Engagement-Daten erstellt. Prüfen Sie sie vor der Verwendung: Es wird nichts gesendet oder gespeichert.',
        'summary' => 'Warum dieser Lead',
        'next_step' => 'Vorgeschlagener nächster Schritt',
        'email' => 'Entwurf der Folge-E-Mail',
        'subject' => 'Betreff',
        'copy' => 'E-Mail kopieren',
        'copied' => 'Kopiert',
        'close' => 'Schließen',
    ],
    'notifications' => [
        'ai_failed' => 'Die KI-Zusammenfassung konnte nicht erstellt werden',
        'ai_failed_body' => 'Versuchen Sie es später erneut, oder prüfen Sie den Anbieter auf dem Bildschirm KI-Anbieter.',
    ],
    'empty' => [
        'heading' => 'Keine heißen Leads',
        'description' => 'Alle interessierten Interessenten wurden kontaktiert, oder es wurde noch keine Punktzahl berechnet.',
    ],
];
