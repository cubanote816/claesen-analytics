<?php

declare(strict_types=1);

namespace Modules\Prospects\Support;

/**
 * CLA-621 (OPP-030) — which language a prospect is written to in.
 *
 * The campaign email is not sent in the system's language: `ExecuteCampaignJob`,
 * `UnsubscribeController` and `PreferencesController` all render in the
 * prospect's. So a prospect with no language gets **Dutch**, which for a German
 * contractor is the wrong language in the market that matters most.
 *
 * The user's rule, in their words: *"cada prospecto debe recibir su correo en su
 * idioma"*.
 */
final class ProspectLanguage
{
    /**
     * The languages a prospect can be written to in, and the four the panel
     * offers.
     *
     * @var array<int, string>
     */
    public const LANGUAGES = ['nl', 'fr', 'en', 'de'];

    /**
     * The starting value for a country.
     *
     * Only the declared market is determinate: Claesen works in BE, NL and DE.
     * **Belgium is bilingual and the country code cannot decide it** — Flemish is
     * the working language and the larger half of the market, so it is the
     * starting value and not a verdict: the promotion form always shows it before
     * anything is written.
     *
     * Anything else falls back to the working language on purpose. Guessing a
     * language for a country nobody has stated an opinion about would be
     * inventing a rule, and the field is required and visible in the form.
     */
    public static function fromCountry(?string $countryCode): string
    {
        return match (strtoupper(trim((string) $countryCode))) {
            'DE' => 'de',
            'FR' => 'fr',
            'NL', 'BE' => 'nl',
            default => 'nl',
        };
    }

    /**
     * What actually gets written: a language someone chose, and if that is
     * empty or unknown, the one the country implies.
     *
     * Normalising here rather than at each call site keeps a bad value from
     * reaching `Prospect::language` — a two-character column with no constraint,
     * which would happily store a language nobody can read.
     */
    public static function normalise(?string $language, ?string $countryCode = null): string
    {
        $candidate = strtolower(trim((string) $language));

        return in_array($candidate, self::LANGUAGES, true)
            ? $candidate
            : self::fromCountry($countryCode);
    }

    /**
     * The select options, built from the same list.
     *
     * One source and not two: the language list is exactly the kind of thing that
     * drifts, and it is already spread across a form, the public unsubscribe page
     * and the campaign email. Adding `de` should be one edit, not four.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::LANGUAGES as $language) {
            $options[$language] = __("prospects::resource.options.languages.{$language}");
        }

        return $options;
    }
}
