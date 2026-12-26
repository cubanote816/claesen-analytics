<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Support\Collection;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Support\CompetitorIntelligenceSummary;

/**
 * Aggregates the win history of one raw winner_name across
 * OpportunityNotice rows: win count, CPV frequency, and typical value per
 * currency (never blended across currencies). Read-only, no writes, no
 * cross-source competitor identity (CLA-423 -- winner_name is exactly the
 * raw string TenderNedRecordMapper persisted, deduplication deferred to a
 * separate future ticket, same reasoning as CLA-422's Buyer dedup cut).
 */
class CompetitorIntelligence
{
    public function summarize(string $winnerName): CompetitorIntelligenceSummary
    {
        $notices = OpportunityNotice::query()->where('winner_name', $winnerName)->get();

        return new CompetitorIntelligenceSummary(
            winCount: $notices->count(),
            topCpvCodes: $this->cpvFrequency($notices),
            typicalValueByCurrency: $this->typicalValueByCurrency($notices),
        );
    }

    /**
     * @param  Collection<int, OpportunityNotice>  $notices
     * @return array<string, int>
     */
    private function cpvFrequency($notices): array
    {
        $counts = [];

        foreach ($notices as $notice) {
            foreach ($notice->cpv_codes ?? [] as $code) {
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }

        arsort($counts);

        return $counts;
    }

    /**
     * @param  Collection<int, OpportunityNotice>  $notices
     * @return array<string, string>
     */
    private function typicalValueByCurrency($notices): array
    {
        $byCurrency = [];

        foreach ($notices as $notice) {
            if ($notice->value_amount === null || $notice->value_currency === null) {
                continue;
            }

            $byCurrency[$notice->value_currency][] = (float) $notice->value_amount;
        }

        $medians = [];

        foreach ($byCurrency as $currency => $amounts) {
            $medians[$currency] = sprintf('%.4f', $this->median($amounts));
        }

        return $medians;
    }

    /**
     * @param  list<float>  $amounts
     */
    private function median(array $amounts): float
    {
        sort($amounts);
        $count = count($amounts);
        $middle = intdiv($count, 2);

        if ($count % 2 === 0) {
            return ($amounts[$middle - 1] + $amounts[$middle]) / 2;
        }

        return $amounts[$middle];
    }
}
