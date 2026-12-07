<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * The buyer countries Claesen works in, as TED spells them (CLA-608).
 *
 * The TED ingestion had no country filter at all: `buyer-country` was
 * requested as a field but never used as a filter, so roughly two thirds of
 * everything ingested was somewhere Claesen does not operate. Measured
 * 2026-09-26 over award notices inside the CPV scope, since 2026-01-01:
 * Belgium 18, Netherlands 51, Germany 942 -- 1,011 in market against 3,047
 * worldwide.
 *
 * That breakdown is also worth knowing on its own: the declared market is
 * 93% Germany, and Belgium alone yields 18 notices in nine months, which is
 * the same story CLA-591 told from the won-work side.
 *
 * TED's `buyer-country` filter uses ISO 3166-1 alpha-3 ("BEL", "DEU"), unlike
 * the `country_code` column, which CLA-583 normalises to alpha-2 on the way
 * in. This is the ingestion-side spelling; do not confuse the two.
 *
 * Deliberately a sibling of TedCpvScope rather than a config value: the
 * market is a fact about the business, not an environment setting, and an
 * environment-specific market would make ingestion non-reproducible. Changing
 * it is a one-line, tested change.
 */
final class TedBuyerCountries
{
    public const CODES = ['BEL', 'NLD', 'DEU'];

    public static function expertQuery(): string
    {
        return 'buyer-country IN ('.implode(' ', self::CODES).')';
    }
}
