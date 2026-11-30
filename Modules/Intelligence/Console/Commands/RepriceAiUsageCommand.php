<?php

declare(strict_types=1);

namespace Modules\Intelligence\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiCostCalculator;

/**
 * CLA-730: fills (or with --all recomputes) `ai_usage_events.estimated_cost`,
 * pricing each row at its own created_at.
 */
class RepriceAiUsageCommand extends Command
{
    protected $signature = 'intelligence:ai-usage-reprice
                            {--all : Recompute every row, not only those without a cost}
                            {--from= : Only rows created on or after this date (YYYY-MM-DD)}';

    protected $description = 'Fill or recompute the estimated cost of AI usage rows from the price catalog';

    public function handle(AiCostCalculator $calculator): int
    {
        $query = AiUsageEvent::query();

        if (! $this->option('all')) {
            $query->whereNull('estimated_cost');
        }

        if ($this->option('from')) {
            $query->where('created_at', '>=', Carbon::parse((string) $this->option('from'))->startOfDay());
        }

        $priced = 0;
        $unpriced = 0;

        $query->chunkById(500, function ($events) use ($calculator, &$priced, &$unpriced): void {
            foreach ($events as $event) {
                $cost = $calculator->estimate(
                    $event->provider,
                    $event->model,
                    $event->input_tokens,
                    $event->output_tokens,
                    $event->cached_input_tokens,
                    $event->cache_write_tokens,
                    (bool) $event->cache_hit,
                    $event->created_at,
                );

                if ($cost === null) {
                    $unpriced++;

                    continue;
                }

                AiUsageEvent::query()->whereKey($event->getKey())->update(['estimated_cost' => $cost]);
                $priced++;
            }
        });

        $this->info("{$priced} rows priced, {$unpriced} rows without a price");

        return self::SUCCESS;
    }
}
