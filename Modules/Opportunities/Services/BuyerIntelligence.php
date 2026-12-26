<?php

declare(strict_types=1);

namespace Modules\Opportunities\Services;

use Illuminate\Support\Collection;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Support\BuyerIntelligenceSummary;

/**
 * Aggregates one Buyer's OpportunityNotice history: notice count, CPV
 * frequency, typical value per currency (never blended across
 * currencies), and a raw source-status breakdown. Read-only, no writes,
 * no cross-source deduplication (CLA-422 explicitly defers that to a
 * separate future ticket -- Buyer stays exactly as CLA-410 identifies it,
 * one row per source).
 */
class BuyerIntelligence
{
    public function summarize(Buyer $buyer): BuyerIntelligenceSummary
    {
        $notices = $buyer->notices;

        return new BuyerIntelligenceSummary(
            noticeCount: $notices->count(),
            topCpvCodes: $this->cpvFrequency($notices),
            typicalValueByCurrency: $this->typicalValueByCurrency($notices),
            sourceStatusBreakdown: $this->sourceStatusBreakdown($notices),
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

    /**
     * @param  Collection<int, OpportunityNotice>  $notices
     * @return array<string, int>
     */
    private function sourceStatusBreakdown($notices): array
    {
        $counts = [];

        foreach ($notices as $notice) {
            if ($notice->source_status === null) {
                continue;
            }

            $counts[$notice->source_status] = ($counts[$notice->source_status] ?? 0) + 1;
        }

        arsort($counts);

        return $counts;
    }
}
