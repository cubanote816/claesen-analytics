<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

/**
 * CLA-912 — the reason codes that put a complex in «To review» (groups C and E of the ERP signals), as stored in
 * `fo_complexes.sports_facility_review_reason`. They are the reason codes ComplexSportsSignalClassifier gives to
 * those two groups; the text shown to the office comes from the language files.
 */
final class SportsReviewReason
{
    /** Group C: every ERP project linked to the complex is non-sports. */
    public const ONLY_NON_SPORTS_AT_COMPLEX = 'only_non_sports_projects_at_complex';

    /** Group E: every ERP project of the client is non-sports. */
    public const CLIENT_ONLY_NON_SPORTS = 'client_only_non_sports_projects';

    public const ALL = [self::ONLY_NON_SPORTS_AT_COMPLEX, self::CLIENT_ONLY_NON_SPORTS];

    /** The text of a code in the current language; an unknown code is shown as it is. */
    public static function label(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        $key = "fieldops::resource.complexes.review_reason.{$code}";
        $text = __($key);

        return $text === $key ? $code : $text;
    }
}
