<?php

declare(strict_types=1);

namespace Modules\Opportunities\Support;

/**
 * CLA-618 (OPP-027) — the public page of a notice, so a stored contract can be
 * checked against its source instead of taken on trust.
 *
 * The user's argument, in their words: "el link de dónde salió eso le daría
 * confianza y credibilidad al sistema". A publication number nobody can look up
 * is a claim; a link is evidence.
 *
 * Verified live on 2026-09-27 — the same notice returns HTTP 200 in all four
 * languages the panel offers:
 *
 *   nl → "417413-2026 - Resultaat - TED"      en → "417413-2026 - Result - TED"
 *   fr → "417413-2026 - Résultats - TED"      de → "417413-2026 - Ergebnis - TED"
 *
 * (TED answers 202 with an empty page to curl's default User-Agent. That is an
 * anti-bot response, not a broken link — worth knowing before anyone "fixes" a
 * link that was never wrong.)
 *
 * A TED fact, so it lives with the other source facts (`TedCpvScope`,
 * `TedBuyerCountries`, `TedWorksScope`) and not with the screens that show it.
 */
final class TedNoticeUrl
{
    /**
     * The languages TED serves notice pages in, which happen to be the four the
     * panel offers.
     */
    public const LANGUAGES = ['nl', 'en', 'fr', 'de'];

    public static function detail(string $publicationNumber, ?string $locale = null): string
    {
        return sprintf(
            'https://ted.europa.eu/%s/notice/-/detail/%s',
            self::language($locale),
            $publicationNumber,
        );
    }

    /**
     * An unsupported language falls back to English rather than building a URL
     * that 404s: a link that does not open is worse than a link in the wrong
     * language.
     */
    public static function language(?string $locale = null): string
    {
        $language = strtolower(substr($locale ?? app()->getLocale(), 0, 2));

        return in_array($language, self::LANGUAGES, true) ? $language : 'en';
    }
}
