<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Support\CountryCode;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-583 — notices are normalised to ISO 3166-1 alpha-2 at ingestion so a
 * single canonical format reaches the scoring rules. CommercialPreference
 * only ever stores alpha-2 (DB CHECK), so an unconverted alpha-3 code could
 * never match an excluded country.
 */
class CountryCodeTest extends TestCase
{
    /**
     * Every alpha-3 code observed in the 100 real notices ingested during
     * CLA-570/582, with its count in that batch. If any of these stopped
     * converting, the country filter would silently go blind on real data.
     *
     * @return array<string, array{string, string}>
     */
    public static function observedInRealData(): array
    {
        return [
            'DEU (26 notices)' => ['DEU', 'DE'],
            'FRA (20 notices)' => ['FRA', 'FR'],
            'AUT (7 notices)' => ['AUT', 'AT'],
            'NLD (6 notices)' => ['NLD', 'NL'],
            'LTU (5 notices)' => ['LTU', 'LT'],
            'POL (5 notices)' => ['POL', 'PL'],
            'NOR (4 notices)' => ['NOR', 'NO'],
            'SWE (4 notices)' => ['SWE', 'SE'],
            'IRL (4 notices)' => ['IRL', 'IE'],
            'ITA (4 notices)' => ['ITA', 'IT'],
            'DNK (3 notices)' => ['DNK', 'DK'],
            'PRT (3 notices)' => ['PRT', 'PT'],
            'ESP (2 notices)' => ['ESP', 'ES'],
            'BGR (2 notices)' => ['BGR', 'BG'],
            'BEL (1 notice)' => ['BEL', 'BE'],
            'GBR (1 notice)' => ['GBR', 'GB'],
            'SVK (1 notice)' => ['SVK', 'SK'],
            'MLT (1 notice)' => ['MLT', 'MT'],
            'GRC (1 notice)' => ['GRC', 'GR'],
        ];
    }

    #[DataProvider('observedInRealData')]
    public function test_every_alpha3_seen_in_real_data_converts(string $alpha3, string $expected): void
    {
        $this->assertSame($expected, CountryCode::toAlpha2($alpha3));
    }

    public function test_every_eu_member_state_converts(): void
    {
        $members = [
            'AUT' => 'AT', 'BEL' => 'BE', 'BGR' => 'BG', 'HRV' => 'HR', 'CYP' => 'CY',
            'CZE' => 'CZ', 'DNK' => 'DK', 'EST' => 'EE', 'FIN' => 'FI', 'FRA' => 'FR',
            'DEU' => 'DE', 'GRC' => 'GR', 'HUN' => 'HU', 'IRL' => 'IE', 'ITA' => 'IT',
            'LVA' => 'LV', 'LTU' => 'LT', 'LUX' => 'LU', 'MLT' => 'MT', 'NLD' => 'NL',
            'POL' => 'PL', 'PRT' => 'PT', 'ROU' => 'RO', 'SVK' => 'SK', 'SVN' => 'SI',
            'ESP' => 'ES', 'SWE' => 'SE',
        ];

        foreach ($members as $alpha3 => $alpha2) {
            $this->assertSame($alpha2, CountryCode::toAlpha2($alpha3), "EU member {$alpha3}");
        }
    }

    public function test_an_alpha2_code_passes_through_unchanged(): void
    {
        $this->assertSame('NL', CountryCode::toAlpha2('NL'));
        $this->assertSame('BE', CountryCode::toAlpha2('be'));
    }

    public function test_null_and_blank_stay_null(): void
    {
        $this->assertNull(CountryCode::toAlpha2(null));
        $this->assertNull(CountryCode::toAlpha2(''));
        $this->assertNull(CountryCode::toAlpha2('   '));
    }

    /**
     * An unmappable value keeps its original (upper-cased) form rather than
     * becoming null or a guessed code: that degrades to exactly the pre-CLA-583
     * behaviour, where ExcludedCountryRule reports `unknown` with evidence,
     * instead of inventing a country or silently dropping a real one.
     */
    public function test_an_unmappable_code_is_preserved_not_guessed(): void
    {
        $this->assertSame('XYZ', CountryCode::toAlpha2('XYZ'));
        $this->assertSame('BELGIUM', CountryCode::toAlpha2('Belgium'));
    }
}
