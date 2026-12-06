<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Support\TedWorksScope;
use Tests\TestCase;

/**
 * CLA-610 (OPP-021) — pins the measured CPV scope of the works and design
 * awards whose winner is a potential client. The list is a measurement, so
 * these tests exist to make changing it a decision rather than an edit.
 */
class TedWorksScopeTest extends TestCase
{
    public function test_the_scope_is_the_six_measured_codes(): void
    {
        $this->assertSame(
            ['45100000', '45210000', '45220000', '45400000', '71200000', '71300000'],
            TedWorksScope::CODES,
        );
        $this->assertSame(TedWorksScope::CODES, array_values(array_unique(TedWorksScope::CODES)));
    }

    public function test_the_whole_construction_division_is_deliberately_excluded(): void
    {
        // Measured at a unique contribution of 3,226 and rejected anyway: it
        // drags in the electrical codes TedCpvScope already ingests for a
        // different purpose, plus civil works that are not buildings.
        $this->assertNotContains('45000000', TedWorksScope::CODES);
    }

    public function test_the_design_children_are_deliberately_excluded(): void
    {
        // Measured at a unique contribution of zero against the full set:
        // another query clause and nothing else.
        $this->assertNotContains('71220000', TedWorksScope::CODES);
        $this->assertNotContains('71320000', TedWorksScope::CODES);
    }

    public function test_matching_is_exact_against_the_literal_list(): void
    {
        $this->assertTrue(TedWorksScope::matches('45210000'));
        $this->assertTrue(TedWorksScope::matches('71300000'));
        // A code TED would return for a 45400000 query, and still not a
        // literal match -- same deliberate asymmetry as TedCpvScope.
        $this->assertFalse(TedWorksScope::matches('71240000'));
        $this->assertFalse(TedWorksScope::matches('45421100'));
    }

    public function test_a_trailing_check_digit_suffix_is_ignored(): void
    {
        $this->assertTrue(TedWorksScope::matches('45210000-2'));
    }

    public function test_the_expert_query_asks_for_every_declared_code_disjunctively(): void
    {
        $query = TedWorksScope::expertQuery();

        $this->assertStringStartsWith('(', $query);
        $this->assertStringEndsWith(')', $query);

        foreach (TedWorksScope::CODES as $code) {
            $this->assertStringContainsString("classification-cpv={$code}", $query);
        }
    }
}
