<?php

// CLA-746 (F5): dagelijkse AI-melding voor super_admin-gebruikers. Bedragen in EUR; nooit tekst van de provider.
return [
    'title' => 'AI-meldingen',
    'action' => 'Open AI Usage & Costs',
    'lines' => [
        'budget_80' => ':provider: :percent% van het budget is gebruikt (€:spend van €:budget).',
        'budget_100' => ':provider: het budget is op (€:spend van €:budget, :percent%).',
        'credit_expiring' => ':provider: tegoed vervalt op :date (over :days dagen).',
        'insufficient_credit' => ':provider: :count aanroepen mislukten in de afgelopen 24 uur: onvoldoende tegoed.',
        'credentials_failing' => ':provider: :count aanroepen mislukten in de afgelopen 24 uur omdat de inloggegevens niet beschikbaar zijn.',
    ],
    'mail' => [
        'subject' => '[:company] AI-meldingen',
        'greeting' => 'Hallo :name,',
        'intro' => 'Deze AI-punten vragen uw aandacht:',
        'salutation' => 'Claesen Outdoor Lighting Platform',
    ],
];
