<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Support\TedBuyerCountries;
use Tests\TestCase;

/**
 * CLA-608 — the TED ingestion filter for Claesen's market. Before this the
 * two TED jobs asked TED for notices from anywhere: roughly two thirds of
 * what the module stored was a country Claesen does not work in.
 */
class TedBuyerCountriesTest extends TestCase
{
    public function test_the_market_is_the_three_countries_claesen_works_in(): void
    {
        $this->assertSame(['BEL', 'NLD', 'DEU'], TedBuyerCountries::CODES);
    }

    public function test_the_query_uses_iso_alpha_3_because_that_is_teds_filter(): void
    {
        // Not the alpha-2 spelling of the country_code column (CLA-583):
        // TED filters on alpha-3. Confusing the two would silently match
        // nothing.
        $query = TedBuyerCountries::expertQuery();

        $this->assertSame('buyer-country IN (BEL NLD DEU)', $query);
        $this->assertStringNotContainsString('BE ', $query.' ');
    }
}
