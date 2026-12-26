<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Support\TedNoticeUrl;
use Tests\TestCase;

/**
 * CLA-618 (OPP-027) — the link that makes a stored contract checkable.
 *
 * The URL shape and the four supported languages were verified live against
 * TED before this class was written: the same notice returns HTTP 200 with
 * "417413-2026 - Resultaat - TED" (nl), "- Result" (en), "- Résultats" (fr) and
 * "- Ergebnis" (de).
 */
class TedNoticeUrlTest extends TestCase
{
    public function test_it_builds_the_detail_url_of_a_notice(): void
    {
        $this->assertSame(
            'https://ted.europa.eu/nl/notice/-/detail/417413-2026',
            TedNoticeUrl::detail('417413-2026', 'nl'),
        );
    }

    public function test_it_speaks_all_four_languages_the_panel_offers(): void
    {
        foreach (['nl', 'en', 'fr', 'de'] as $language) {
            $this->assertSame(
                "https://ted.europa.eu/{$language}/notice/-/detail/417413-2026",
                TedNoticeUrl::detail('417413-2026', $language),
            );
        }
    }

    public function test_it_follows_the_application_locale_by_default(): void
    {
        app()->setLocale('fr');

        $this->assertStringStartsWith(
            'https://ted.europa.eu/fr/',
            TedNoticeUrl::detail('417413-2026'),
        );
    }

    public function test_a_regional_locale_uses_its_language(): void
    {
        $this->assertSame('nl', TedNoticeUrl::language('nl_BE'));
        $this->assertSame('de', TedNoticeUrl::language('de_DE'));
    }

    public function test_an_unsupported_language_falls_back_to_english(): void
    {
        // A link that does not open is worse than a link in the wrong language.
        $this->assertSame('en', TedNoticeUrl::language('es'));
        $this->assertSame('en', TedNoticeUrl::language('xx_YY'));
    }
}
