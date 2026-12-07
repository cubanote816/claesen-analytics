<?php

declare(strict_types=1);

namespace Modules\Prospects\Support;

use InvalidArgumentException;

/**
 * Builds the deduplication key for the company that won a contract (CLA-612).
 *
 * TED publishes `winner-identifier` on the award, but it is not usable as a key
 * as it stands. Measured on 100 real BE/NL/DE awards (2026-09-27): present 90 %
 * of the time, and of those only **64 % in a clean form**:
 *
 *     'DE293317752'                   clean
 *     'USt.-ID-Nr.: DE 815 357 197'   label plus spaces
 *     '24913230538'                   digits only, no country
 *     'HRB 120544 Osnabrück'          commercial register plus a city
 *     'keine Angabe'                  a sentinel meaning "not specified"
 *
 * So the key is the normalised identifier when usable, and the normalised
 * company name otherwise. The asymmetry is deliberate and worth stating:
 * **a missed merge is cheaper than a wrong merge.** One company spelled two
 * ways becoming two leads is annoying; two unrelated companies sharing a lead
 * would attribute one company's projects to the other.
 *
 * The `keine Angabe` case is why sentinels are filtered instead of trusted:
 * without that, every company that answered "not specified" would collapse into
 * a single lead holding thousands of unrelated projects.
 */
final class WinnerIdentity
{
    /**
     * Values that mean "no identifier", not an identifier. Compared after
     * whitespace has been collapsed and the value upper-cased.
     *
     * @var list<string>
     */
    private const SENTINELS = [
        'KEINEANGABE',
        'KEINEANGABEN',
        'KEINEEINTRAGUNG',
        'NICHTANGEGEBEN',
        'NOTSPECIFIED',
        'NOTAVAILABLE',
        'UNKNOWN',
        'NONE',
        'N/A',
    ];

    /** Label prefixes seen in real payloads, e.g. "USt.-ID-Nr.:". */
    private const LABEL_PATTERN = '/^[A-Za-zÄÖÜäöüß.\- ]{2,24}:\s*/u';

    /**
     * An identifier that already carries its own country prefix, e.g.
     * 'DE293317752'. Its country is then redundant in the key.
     */
    private const PREFIXED_IDENTIFIER_PATTERN = '/^[A-Z]{2}[0-9]/';

    /**
     * @param  ?string  $countryCode  Canonical ISO 3166-1 alpha-2, as written by
     *                                the ingestion (`CountryCode::toAlpha2()` on
     *                                the Opportunities side, CLA-583/CLA-608). An
     *                                alpha-3 value is rejected rather than
     *                                accepted: 'DEU' and 'DE' would produce two
     *                                different keys for the same company, and the
     *                                lead would silently split in two.
     */
    public static function key(?string $identifier, ?string $name, ?string $countryCode): string
    {
        $country = mb_strtoupper(trim((string) $countryCode));

        if ($country !== '' && preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new InvalidArgumentException(
                "Country must be ISO 3166-1 alpha-2 or empty, got [{$countryCode}]."
            );
        }

        $normalised = self::normaliseIdentifier($identifier);

        if ($normalised !== null) {
            // No country when the identifier already carries one; otherwise the
            // country is part of the key, because identifiers without a country
            // prefix exist ('24913230538') and the same digits could belong to
            // a company somewhere else.
            if (preg_match(self::PREFIXED_IDENTIFIER_PATTERN, $normalised) === 1) {
                return 'id:'.$normalised;
            }

            return 'id:'.($country !== '' ? $country : 'XX').':'.$normalised;
        }

        return 'name:'.self::normaliseName((string) $name).'|'.$country;
    }

    public static function normaliseIdentifier(?string $identifier): ?string
    {
        if ($identifier === null) {
            return null;
        }

        $value = trim($identifier);

        // A payload may carry more than one label prefix; strip them all.
        while (preg_match(self::LABEL_PATTERN, $value) === 1) {
            $value = (string) preg_replace(self::LABEL_PATTERN, '', $value, 1);
        }

        // 'DE 815 357 197' -> 'DE815357197': the spaces are typography, not data.
        $value = mb_strtoupper((string) preg_replace('/\s+/u', '', $value));

        if (mb_strlen($value) < 4 || in_array($value, self::SENTINELS, true)) {
            return null;
        }

        return $value;
    }

    public static function normaliseName(string $name): string
    {
        // Legal suffixes are deliberately NOT stripped: 'Ramboll Deutschland
        // GmbH' and 'Ramboll Deutschland GmbH & Co. KG' are different legal
        // entities, and merging them would be exactly the wrong merge this
        // class is written to avoid.
        return (string) preg_replace('/\s+/u', ' ', mb_strtoupper(trim($name)));
    }
}
