<?php

declare(strict_types=1);

namespace Modules\Prospects\Services;

use Illuminate\Support\Facades\DB;
use Modules\Prospects\Models\WorksLead;
use Modules\Prospects\Models\WorksLeadProject;
use Modules\Prospects\Support\WinnerIdentity;
use Modules\Prospects\Support\WorksAwardFacts;

/**
 * CLA-612 (OPP-022) — turns awarded contracts into leads, grouped by the
 * company that won them.
 *
 * Idempotent: recording the same award twice returns the same lead and does not
 * duplicate the project. The lead is created on first sight; afterwards only
 * its `last_seen_at` moves, because a company's identity does not change when
 * it wins something else.
 *
 * It takes **facts, not notices**. See WorksAwardFacts: which awards count as
 * works awards cannot be decided from the stored data (a literal CPV match
 * finds 33 of 299 in dev; a prefix rule mixes in 30 lighting awards), so that
 * decision stays with the caller and this class stays testable.
 */
final class WorksLeadRegistry
{
    public function record(WorksAwardFacts $facts): WorksLead
    {
        $key = WinnerIdentity::key($facts->winnerIdentifier, $facts->winnerName, $facts->countryCode);
        $observedAt = $facts->observedAt ?? now();

        return DB::transaction(function () use ($facts, $key, $observedAt): WorksLead {
            $lead = WorksLead::query()
                ->where('company_key', $key)
                ->lockForUpdate()
                ->first();

            if ($lead === null) {
                $lead = WorksLead::create([
                    'company_key' => $key,
                    'company_name' => $facts->winnerName,
                    'company_identifier' => WinnerIdentity::normaliseIdentifier($facts->winnerIdentifier),
                    'country_code' => $facts->countryCode,
                    'first_seen_at' => $observedAt,
                    'last_seen_at' => $observedAt,
                ]);
            } else {
                $lead->update(['last_seen_at' => $observedAt]);
            }

            // Model-level rather than through the relation: `publication_number`
            // is unique on its own, so an award already recorded — under any
            // lead — is returned instead of colliding with the index. A winner
            // does not change retroactively.
            WorksLeadProject::query()->firstOrCreate(
                ['publication_number' => $facts->publicationNumber],
                [
                    'works_lead_id' => $lead->id,
                    'title' => $facts->title,
                    'buyer_name' => $facts->buyerName,
                    'value_amount' => $facts->valueAmount,
                    'value_currency' => $facts->valueCurrency,
                    'published_at' => $facts->publishedAt,
                    'cpv_codes' => $facts->cpvCodes,
                    'observed_at' => $observedAt,
                ]
            );

            return $lead;
        });
    }
}
