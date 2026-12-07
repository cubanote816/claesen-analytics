<?php

declare(strict_types=1);

namespace Modules\Prospects\Services;

use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\WorksAward;
use Modules\Prospects\Models\WorksLeadProject;
use Modules\Prospects\Support\WorksAwardFacts;

/**
 * CLA-612 (OPP-022) — builds works leads from the awarded contracts the
 * Opportunities module marked as works awards.
 *
 * The marker is the whole point. Which awards are works awards cannot be worked
 * out from what is stored — a literal CPV match finds 33 of dev's 299 award
 * notices and a prefix rule mixes in 30 lighting ones — so the connector that
 * fetched them records it and this importer trusts that record instead of
 * guessing.
 *
 * Reads across modules on purpose, the same way Mailing reads Prospects. There
 * is no foreign key: the lead's history is a snapshot that must survive
 * Opportunities rolling its own migrations back.
 */
final class WorksLeadImporter
{
    public function __construct(private readonly WorksLeadRegistry $registry) {}

    /**
     * @return array{leads: int, skipped_without_winner: int}
     */
    public function import(int $chunkSize = 200): array
    {
        $leads = 0;
        $skipped = 0;

        WorksAward::query()
            ->with(['notice.buyer'])
            ->orderBy('id')
            ->chunkById($chunkSize, function ($awards) use (&$leads, &$skipped): void {
                // CLA-622 — an award that already produced a lead does not need to
                // produce it again. Without this, every run re-records every
                // marker ever written: harmless, because the registry is
                // idempotent, but the work grows with the history while the
                // answer stops changing.
                $known = WorksLeadProject::query()
                    ->whereIn(
                        'publication_number',
                        $awards->map(fn (WorksAward $award): ?string => $award->notice?->external_notice_id)
                            ->filter()
                            ->map(fn ($number): string => (string) $number)
                            ->all(),
                    )
                    ->pluck('publication_number')
                    ->all();

                foreach ($awards as $award) {
                    $notice = $award->notice;

                    // No winner, no company, no lead. Measured at ~13% of award
                    // notices (CLA-606, CLA-607): TED simply does not always
                    // publish one. Counted rather than hidden.
                    if (! $notice instanceof OpportunityNotice || $notice->winner_name === null) {
                        $skipped++;

                        continue;
                    }

                    if (in_array((string) $notice->external_notice_id, $known, true)) {
                        continue;
                    }

                    $this->registry->record($this->factsFrom($notice));
                    $leads++;
                }
            });

        return ['leads' => $leads, 'skipped_without_winner' => $skipped];
    }

    private function factsFrom(OpportunityNotice $notice): WorksAwardFacts
    {
        return new WorksAwardFacts(
            publicationNumber: (string) $notice->external_notice_id,
            winnerName: (string) $notice->winner_name,
            winnerIdentifier: $notice->winner_identifier,
            countryCode: $notice->country_code,
            title: $notice->title,
            buyerName: $notice->buyer?->display_name,
            valueAmount: $notice->value_amount !== null ? (string) $notice->value_amount : null,
            valueCurrency: $notice->value_currency,
            publishedAt: $notice->published_at,
            cpvCodes: $notice->cpv_codes,
            observedAt: $notice->observed_at,
        );
    }
}
