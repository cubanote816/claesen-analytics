<?php

declare(strict_types=1);

namespace Modules\Intelligence\Console\Commands;

use Illuminate\Console\Command;
use Modules\Intelligence\Services\AiBalanceService;

/**
 * CLA-738: estimated balance per AI provider in EUR (credit or budget entered
 * by hand, minus measured spend).
 */
class AiBalanceCommand extends Command
{
    protected $signature = 'intelligence:ai-balance
                            {--organization= : Only count the spend of this organization id}';

    protected $description = 'Show the estimated money available per AI provider, in EUR';

    public function handle(AiBalanceService $service): int
    {
        $organization = $this->option('organization');
        $summary = $service->summary(null, $organization === null || $organization === '' ? null : (int) $organization);

        $incomplete = false;
        $rows = [];

        foreach ($summary as $provider => $row) {
            $incomplete = $incomplete || $row['incomplete'];

            $rows[] = [
                $provider.($row['incomplete'] ? '*' : ''),
                $row['mode'],
                $row['spend_month_eur'] ?? '-',
                $row['spend_total_eur'] ?? '-',
                $row['budget_or_credit_eur'] ?? '-',
                $row['available_eur'] ?? '-',
                $row['unpriced_calls'],
                $row['next_expiry'] ?? '-',
            ];
        }

        $this->table(
            ['Provider', 'Mode', 'Spend this month (EUR)', 'Total spend (EUR)', 'Credit/Budget (EUR)', 'Available (EUR)', 'Unpriced calls', 'Next expiry'],
            $rows,
        );

        if ($incomplete) {
            $this->line('* Incomplete: some calls have no estimated cost, so the spend is understated.');
        }

        return self::SUCCESS;
    }
}
