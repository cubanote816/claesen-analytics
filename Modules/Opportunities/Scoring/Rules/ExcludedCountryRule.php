<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring\Rules;

use Modules\Opportunities\Scoring\EvaluationInput;

/**
 * Eliminates only when the notice's country is declared `excluded` in an
 * active commercial preference. A null country never eliminates.
 *
 * Known data-format gap (documented, not silently papered over — see
 * CLA-540): TED sources ISO alpha-3 country codes (e.g. "FRA"), while
 * CommercialPreference only ever stores alpha-2 (enforced by a DB CHECK). A
 * 3-letter code can therefore never equal a declared preference; this rule
 * reports that case as `unknown` with an explanatory evidence string rather
 * than silently treating it as a pass.
 */
final class ExcludedCountryRule implements HardFilterRule
{
    private const RULE = 'excluded_country';

    public function evaluate(EvaluationInput $input): array
    {
        $country = $input->notice->country_code;

        if ($country === null) {
            return [HardFilterOutcome::unknown(self::RULE, 'notice.country_code is null')];
        }

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            return [HardFilterOutcome::unknown(
                self::RULE,
                "country_code '{$country}' is not ISO alpha-2; commercial preferences only declare alpha-2 codes"
            )];
        }

        if (in_array($country, $input->excludedCountries, true)) {
            return [HardFilterOutcome::fail(
                self::RULE,
                "{$country} is declared excluded by an active commercial preference"
            )];
        }

        return [HardFilterOutcome::pass(self::RULE)];
    }
}
