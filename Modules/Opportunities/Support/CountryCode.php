<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * Normalises a notice's country to ISO 3166-1 alpha-2 at ingestion (CLA-583).
 *
 * Sources disagree on format, verified live: TED and öffentlichevergabe.de
 * publish alpha-3 ("DEU", "FRA"), TenderNed publishes alpha-2 ("NL"). The
 * enrichment design (CLA-540) deliberately stored each source's own format
 * and deferred conversion until "a real excluded-country rule" made it
 * matter. CLA-582 supplied that evidence: `ExcludedCountryRule` compares
 * against `CommercialPreference`, which a DB CHECK restricts to alpha-2, so
 * all 100 real notices ingested so far resolve to `unknown` and the country
 * filter cannot match anything. Alpha-2 is therefore the canonical format
 * from ingestion onward.
 *
 * An unmappable value is returned upper-cased but otherwise untouched rather
 * than nulled or guessed. That degrades to exactly the previous behaviour —
 * the rule reports `unknown` with an explanatory evidence string — instead of
 * fabricating a country or silently discarding a real one.
 *
 * The table covers Europe (EU, EFTA, UK, the Balkans, eastern neighbours and
 * the micro-states), which is the realistic universe of the connectors in
 * place. A country outside it degrades safely as described above.
 */
final class CountryCode
{
    /** @var array<string, string> */
    private const ALPHA3_TO_ALPHA2 = [
        // EU-27
        'AUT' => 'AT', 'BEL' => 'BE', 'BGR' => 'BG', 'HRV' => 'HR', 'CYP' => 'CY',
        'CZE' => 'CZ', 'DNK' => 'DK', 'EST' => 'EE', 'FIN' => 'FI', 'FRA' => 'FR',
        'DEU' => 'DE', 'GRC' => 'GR', 'HUN' => 'HU', 'IRL' => 'IE', 'ITA' => 'IT',
        'LVA' => 'LV', 'LTU' => 'LT', 'LUX' => 'LU', 'MLT' => 'MT', 'NLD' => 'NL',
        'POL' => 'PL', 'PRT' => 'PT', 'ROU' => 'RO', 'SVK' => 'SK', 'SVN' => 'SI',
        'ESP' => 'ES', 'SWE' => 'SE',

        // EFTA and the United Kingdom
        'ISL' => 'IS', 'LIE' => 'LI', 'NOR' => 'NO', 'CHE' => 'CH', 'GBR' => 'GB',

        // Candidate countries, western Balkans and eastern neighbours
        'ALB' => 'AL', 'BIH' => 'BA', 'MKD' => 'MK', 'MNE' => 'ME', 'SRB' => 'RS',
        'TUR' => 'TR', 'UKR' => 'UA', 'MDA' => 'MD', 'GEO' => 'GE', 'ARM' => 'AM',
        'AZE' => 'AZ', 'BLR' => 'BY', 'RUS' => 'RU', 'XKX' => 'XK',

        // European micro-states
        'AND' => 'AD', 'MCO' => 'MC', 'SMR' => 'SM', 'VAT' => 'VA',
    ];

    public static function toAlpha2(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $normalised = strtoupper(trim($code));

        if ($normalised === '') {
            return null;
        }

        return self::ALPHA3_TO_ALPHA2[$normalised] ?? $normalised;
    }
}
