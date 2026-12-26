<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Unit;

use InvalidArgumentException;
use Modules\Prospects\Support\WinnerIdentity;
use Tests\TestCase;

/**
 * CLA-612 (OPP-022) — the deduplication key, tested against the real strings
 * measured on 100 live TED awards rather than invented ones.
 */
class WinnerIdentityTest extends TestCase
{
    public function test_a_clean_identifier_becomes_a_country_scoped_key(): void
    {
        // The identifier already carries its country, so the key does not
        // repeat it.
        $this->assertSame('id:DE293317752', WinnerIdentity::key('DE293317752', 'VORNDRAN', 'DE'));
        $this->assertSame('DE293317752', WinnerIdentity::normaliseIdentifier('DE293317752'));
    }

    public function test_an_alpha_3_country_is_rejected_rather_than_silently_splitting_the_lead(): void
    {
        // 'DEU' and 'DE' would build two different keys for one company, so
        // the caller's mistake has to fail loudly instead of duplicating.
        $this->expectException(InvalidArgumentException::class);

        WinnerIdentity::key('24913230538', 'Acme', 'DEU');
    }

    public function test_a_labelled_identifier_is_unwrapped_and_spaces_removed(): void
    {
        // 'USt.-ID-Nr.: DE 815 357 197' is a real value seen in production.
        $this->assertSame('DE815357197', WinnerIdentity::normaliseIdentifier('USt.-ID-Nr.: DE 815 357 197'));
    }

    public function test_an_identifier_without_a_country_is_scoped_by_the_award_country(): void
    {
        // '24913230538' carries no country, so the same digits in another
        // country must not collide with it.
        $de = WinnerIdentity::key('24913230538', 'Acme', 'DE');
        $fr = WinnerIdentity::key('24913230538', 'Acme', 'FR');

        $this->assertNotSame($de, $fr);
        $this->assertSame('id:DE:24913230538', $de);
    }

    public function test_a_commercial_register_string_is_kept_as_an_opaque_key(): void
    {
        $this->assertSame('HRB120544OSNABRÜCK', WinnerIdentity::normaliseIdentifier('HRB 120544 Osnabrück'));
    }

    public function test_the_not_specified_sentinel_is_treated_as_no_identifier(): void
    {
        // Without this, every company that answered "keine Angabe" would
        // collapse into one lead holding thousands of unrelated projects.
        $this->assertNull(WinnerIdentity::normaliseIdentifier('keine Angabe'));
        $this->assertSame('name:ACME GMBH|DE', WinnerIdentity::key('keine Angabe', 'Acme GmbH', 'DE'));
    }

    public function test_empty_and_placeholder_values_are_rejected(): void
    {
        foreach ([null, '', '   ', '-', '--', 'N/A', 'unknown', 'abc'] as $value) {
            $this->assertNull(WinnerIdentity::normaliseIdentifier($value), 'Should reject: '.var_export($value, true));
        }
    }

    public function test_two_companies_that_both_said_not_specified_do_not_merge(): void
    {
        $a = WinnerIdentity::key('keine Angabe', 'Alpha Bau GmbH', 'DE');
        $b = WinnerIdentity::key('keine Angabe', 'Beta Elektro GmbH', 'DE');

        $this->assertNotSame($a, $b);
    }

    public function test_the_name_fallback_normalises_case_and_whitespace(): void
    {
        $this->assertSame(
            WinnerIdentity::key(null, 'Ramboll   Deutschland    GmbH', 'de'),
            WinnerIdentity::key(null, 'RAMBOLL DEUTSCHLAND GMBH', 'DE'),
        );
    }

    public function test_legal_suffixes_are_not_stripped_because_they_mark_different_entities(): void
    {
        $gmbh = WinnerIdentity::key(null, 'Ramboll Deutschland GmbH', 'DE');
        $kg = WinnerIdentity::key(null, 'Ramboll Deutschland GmbH & Co. KG', 'DE');

        $this->assertNotSame($gmbh, $kg);
    }
}
