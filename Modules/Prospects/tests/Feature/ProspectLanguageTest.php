<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Modules\Prospects\Support\ProspectLanguage;
use Tests\TestCase;

/**
 * CLA-621 (OPP-030) — the rule the user stated: *"cada prospecto debe recibir su
 * correo en su idioma"*.
 *
 * The campaign email and the public unsubscribe page render in the prospect's
 * language, not the system's, and the fallback for a missing one is Dutch — the
 * wrong language for a German contractor, in the market that matters most.
 */
class ProspectLanguageTest extends TestCase
{
    public function test_the_declared_market_has_a_determinate_language(): void
    {
        $this->assertSame('de', ProspectLanguage::fromCountry('DE'));
        $this->assertSame('nl', ProspectLanguage::fromCountry('NL'));
        $this->assertSame('fr', ProspectLanguage::fromCountry('FR'));
    }

    public function test_belgium_falls_back_to_the_working_language(): void
    {
        // Belgium is bilingual and the country code cannot decide it. Flemish is
        // the working language and the larger half of the market, so it is the
        // starting value — the promotion form always shows the field before
        // anything is written, so it is a default and not a verdict.
        $this->assertSame('nl', ProspectLanguage::fromCountry('BE'));
    }

    public function test_an_unknown_country_does_not_invent_a_language(): void
    {
        $this->assertSame('nl', ProspectLanguage::fromCountry(null));
        $this->assertSame('nl', ProspectLanguage::fromCountry(''));
        $this->assertSame('nl', ProspectLanguage::fromCountry('ZZ'));
    }

    public function test_a_chosen_language_wins_over_the_country(): void
    {
        // A Belgian company could be either language, and a country's default
        // can simply be wrong for a particular company, so what the person picks
        // in the form is what counts.
        $this->assertSame('fr', ProspectLanguage::normalise('fr', 'DE'));
        $this->assertSame('fr', ProspectLanguage::normalise('fr', 'BE'));
        $this->assertSame('de', ProspectLanguage::normalise('de', 'BE'));
    }

    public function test_an_unknown_language_falls_back_to_the_country(): void
    {
        // `Prospect::language` is a two-character column with no constraint, so
        // it would happily store a language nobody can read.
        $this->assertSame('de', ProspectLanguage::normalise('xx', 'DE'));
        $this->assertSame('de', ProspectLanguage::normalise(null, 'DE'));
        $this->assertSame('de', ProspectLanguage::normalise('', 'DE'));
    }

    public function test_the_case_of_the_country_does_not_matter(): void
    {
        $this->assertSame('de', ProspectLanguage::fromCountry('de'));
        $this->assertSame('de', ProspectLanguage::fromCountry(' de '));
    }

    public function test_every_derivable_language_is_selectable_and_translated(): void
    {
        $options = ProspectLanguage::options();

        foreach (ProspectLanguage::LANGUAGES as $language) {
            $this->assertArrayHasKey($language, $options, "{$language} is a language but has no select option.");

            $this->assertNotSame(
                "prospects::resource.options.languages.{$language}",
                $options[$language],
                "The {$language} option renders a raw key instead of a language name.",
            );
        }

        // And whatever a country implies has to be one of them, or the promoter
        // would write a language the form cannot offer.
        foreach (['DE', 'NL', 'BE', 'FR', 'ZZ', null] as $country) {
            $this->assertContains(
                ProspectLanguage::fromCountry($country),
                ProspectLanguage::LANGUAGES,
                'A country implies a language that is not in the list.',
            );
        }
    }
}
