<?php

// CLA-746 (F5): tägliche KI-Warnung für super_admin-Benutzer. Beträge in EUR; es wird nie Text des Anbieters angezeigt.
return [
    'title' => 'KI-Warnungen',
    'action' => 'KI-Nutzung & Kosten öffnen',
    'lines' => [
        'budget_80' => ':provider: :percent% des Budgets sind verbraucht (€:spend von €:budget).',
        'budget_100' => ':provider: Das Budget ist aufgebraucht (€:spend von €:budget, :percent%).',
        'credit_expiring' => ':provider: Das Guthaben läuft am :date ab (in :days Tagen).',
        'insufficient_credit' => ':provider: :count Aufrufe sind in den letzten 24 Stunden fehlgeschlagen: unzureichendes Guthaben.',
        'credentials_failing' => ':provider: :count Aufrufe sind in den letzten 24 Stunden fehlgeschlagen, weil die Zugangsdaten nicht verfügbar sind.',
    ],
    'mail' => [
        'subject' => '[:company] KI-Warnungen',
        'greeting' => 'Hallo :name,',
        'intro' => 'Diese KI-Punkte erfordern Ihre Aufmerksamkeit:',
        'salutation' => 'Claesen Outdoor Lighting Platform',
    ],
];
