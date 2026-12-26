<?php

declare(strict_types=1);

namespace Modules\Mailing\Console;

use Illuminate\Console\Command;
use Modules\Mailing\Services\EngagementScoringService;

/** CLA-712: recompute the engagement score of every prospect (also scheduled daily at 06:00). */
class ScoreEngagementCommand extends Command
{
    protected $signature = 'mailing:score-engagement';

    protected $description = 'Recompute the deterministic engagement score of every prospect that received a campaign (CLA-712)';

    public function handle(EngagementScoringService $service): int
    {
        $totals = $service->recompute();

        $this->info("Scored {$totals['scored']} prospects, excluded {$totals['excluded']}, removed {$totals['removed']}.");

        return self::SUCCESS;
    }
}
