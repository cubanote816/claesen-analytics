<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Support\TedCpvScope;
use Tests\TestCase;

/**
 * CLA-608 — pins the semantics of the module's declared CPV scope, because
 * TED's own query semantics differ from the literal list and that difference
 * is now a decision rather than an accident (see the class docblock).
 *
 * No database: this is pure list behaviour.
 */
class TedCpvScopeTest extends TestCase
{
    public function test_the_declared_scope_is_the_verified_set_of_nineteen_codes(): void
    {
        $this->assertCount(19, TedCpvScope::CODES);
        $this->assertSame(TedCpvScope::CODES, array_values(array_unique(TedCpvScope::CODES)));
    }

    public function test_core_and_adjacent_partition_the_declared_scope_exactly(): void
    {
        // CLA-747: the scoring tiers split the scope; they never widen or narrow it.
        $union = array_merge(TedCpvScope::CORE, TedCpvScope::ADJACENT);
        sort($union);
        $codes = TedCpvScope::CODES;
        sort($codes);

        $this->assertSame($codes, $union);
        $this->assertSame([], array_values(array_intersect(TedCpvScope::CORE, TedCpvScope::ADJACENT)));
    }

    public function test_the_core_tier_is_the_lighting_family(): void
    {
        $this->assertSame([
            '34928500', '34928510', '34928520', '34928530',
            '31527200', '31500000',
            '45316000', '45316100', '45316110',
            '50232100',
        ], TedCpvScope::CORE);
    }

    public function test_lighting_equipment_replaced_the_whole_electrical_division(): void
    {
        // Audited live 2026-09-26: 31000000 is all of CPV division 31, so it
        // pulled transformers, batteries and electrical machinery in alongside
        // lighting. 31500000 keeps the lighting and drops the rest.
        $this->assertContains('31500000', TedCpvScope::CODES);
        $this->assertNotContains('31000000', TedCpvScope::CODES);
    }

    public function test_matching_is_exact_against_the_literal_list(): void
    {
        $this->assertTrue(TedCpvScope::matches('45316110'));
        $this->assertTrue(TedCpvScope::matches('31500000'));
        $this->assertTrue(TedCpvScope::matches('45212230'));
    }

    public function test_a_descendant_code_that_ted_returns_is_not_a_literal_match(): void
    {
        // The asymmetry is deliberate: TED's server-side filter returns
        // 45311200 for a 45310000 query, but the literal scope does not
        // contain it, so the notice is ingested and then scored as outside
        // the declared scope. Pinning this here means changing either side
        // has to be a decision, not a silent edit.
        $this->assertFalse(TedCpvScope::matches('45311200'));
        $this->assertFalse(TedCpvScope::matches('31643000'));
        $this->assertFalse(TedCpvScope::matches('34991000'));
    }

    public function test_a_trailing_check_digit_suffix_is_ignored(): void
    {
        $this->assertTrue(TedCpvScope::matches('45316110-9'));
        $this->assertSame('45316110', TedCpvScope::normalize('45316110-9'));
        $this->assertSame('45316110', TedCpvScope::normalize('45316110'));
    }

    public function test_the_expert_query_asks_for_every_declared_code_disjunctively(): void
    {
        $query = TedCpvScope::expertQuery();

        $this->assertStringStartsWith('(', $query);
        $this->assertStringEndsWith(')', $query);

        foreach (TedCpvScope::CODES as $code) {
            $this->assertStringContainsString("classification-cpv={$code}", $query);
        }

        $this->assertStringNotContainsString('classification-cpv=31000000', $query);
    }
}
