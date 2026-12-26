<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Support\CountryCode;

/**
 * CLA-608 — backfills the alpha-3 country codes CLA-583 left behind.
 *
 * CLA-583 made alpha-2 canonical at ingestion and stated there was no
 * backfill, because `OpportunityNotice` is append-only. That is true for
 * Eloquent -- `GuardsAppendOnlyRecords` throws on update/delete -- but not
 * for the schema, and leaving it had a real cost: the notices ingested before
 * CLA-583 keep an alpha-3 code that `CommercialPreference` (alpha-2 only, by
 * CHECK) can never match, so the very defect CLA-583 fixed still returned
 * `unknown` for them. CLA-583 itself was that defect, so leaving a slice of
 * it alive would have closed the ticket without closing the bug.
 *
 * This rewrites an encoding, not an observation: the notice, its source and
 * the country it was published in are unchanged.
 *
 * It calls CountryCode::toAlpha2() rather than duplicating a ~50-entry map,
 * so this migration and the ingestion path cannot drift apart. That is a
 * deliberate exception to the "migrations are self-contained" habit of this
 * directory, which until now held only schema DDL. A value the helper cannot
 * map is left exactly as it is, same as at ingestion.
 *
 * down() is a deliberate no-op: the reverse mapping is not knowable in
 * general, and restoring an inconsistent encoding is not something anyone
 * wants back.
 */
return new class extends Migration
{
    public function up(): void
    {
        $codes = DB::table('opportunities_notices')
            ->whereNotNull('country_code')
            ->distinct()
            ->pluck('country_code');

        foreach ($codes as $code) {
            $code = (string) $code;
            $alpha2 = CountryCode::toAlpha2($code);

            if ($alpha2 === null || $alpha2 === $code) {
                continue;
            }

            DB::table('opportunities_notices')
                ->where('country_code', $code)
                ->update(['country_code' => $alpha2]);
        }
    }

    public function down(): void
    {
        // Deliberate no-op -- see the class docblock.
    }
};
