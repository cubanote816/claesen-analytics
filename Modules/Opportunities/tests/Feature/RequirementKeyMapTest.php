<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Scoring\Extraction\RequirementKeyMap;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 2 — closed, multilingual synonym table from extracted
 * free-text requirements to capability-registry keys. Unmapped text stays
 * unmapped (a review flag in the evaluator, never elimination or a guess).
 */
class RequirementKeyMapTest extends TestCase
{
    /**
     * @return list<array{0: string, 1: ?string}>
     */
    public static function requirementProvider(): array
    {
        return [
            ['VCA*', 'vca_certification'],
            ['geldig VCA-certificaat', 'vca_certification'],
            ["chiffre d'affaires minimum", 'financial_capacity'],
            ['Umsatz der letzten drei Jahre', 'financial_capacity'],
            ['annual turnover', 'financial_capacity'],
            ['drie vergelijkbare referenties', 'comparable_references_count'],
            ['liste de références', 'comparable_references_count'],
            ['Referenzen der letzten Jahre', 'comparable_references_count'],
            ['professional insurance policy', 'insurance_policies'],
            ['verzekering aansprakelijkheid', 'insurance_policies'],
            ['assurance responsabilité civile', 'insurance_policies'],
            ['Betriebshaftpflichtversicherung mit Versicherung', 'insurance_policies'],
            ['ISO 9001 quality management', null],
            ['ondertekende offerte', null],
        ];
    }

    #[DataProvider('requirementProvider')]
    public function test_resolve_maps_known_synonyms_and_ignores_unknown_text(string $requirement, ?string $expected): void
    {
        $this->assertSame($expected, RequirementKeyMap::resolve($requirement));
    }

    public function test_resolve_is_case_insensitive(): void
    {
        $this->assertSame('vca_certification', RequirementKeyMap::resolve('VALID VCA CERTIFICATE REQUIRED'));
    }
}
