<?php

// CLA-746 (F5): daily AI alert for super_admin users. Amounts are EUR; no provider text is ever shown.
return [
    'title' => 'AI alerts',
    'action' => 'Open AI Usage & Costs',
    'lines' => [
        'budget_80' => ':provider: :percent% of the budget is used (€:spend of €:budget).',
        'budget_100' => ':provider: the budget is used up (€:spend of €:budget, :percent%).',
        'credit_expiring' => ':provider: credit expires on :date (in :days days).',
        'insufficient_credit' => ':provider: :count calls failed in the last 24 hours: insufficient credit.',
        'credentials_failing' => ':provider: :count calls failed in the last 24 hours because the credentials are not available.',
    ],
    'mail' => [
        'subject' => '[:company] AI alerts',
        'greeting' => 'Hello :name,',
        'intro' => 'These AI items need your attention:',
        'salutation' => 'Claesen Outdoor Lighting Platform',
    ],
];
