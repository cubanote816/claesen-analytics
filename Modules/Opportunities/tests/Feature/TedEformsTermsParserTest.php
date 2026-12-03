<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Modules\Opportunities\Services\TedEformsTermsParser;
use Tests\TestCase;

/**
 * CLA-565 (OPP-103a) — the eForms terms parser reads structured tendering
 * terms out of a real TED notice XML. Every expectation below was observed
 * in the committed fixtures, which are unmodified real 2025 BE/DE lighting
 * notices. No network access, no database, no LLM.
 */
class TedEformsTermsParserTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/ted-eforms';

    /**
     * @return array<string, mixed>
     */
    private function parse(string $publicationNumber): array
    {
        return (new TedEformsTermsParser)->parse(
            file_get_contents(self::FIXTURES."/{$publicationNumber}.xml")
        );
    }

    public function test_an_absent_guarantee_element_is_unknown_not_false(): void
    {
        $terms = $this->parse('5863-2025');

        $this->assertNull($terms['tender_guarantee_required']);
    }

    public function test_an_explicit_guarantee_value_is_preserved_in_both_directions(): void
    {
        $this->assertFalse($this->parse('27268-2025')['tender_guarantee_required']);
        $this->assertTrue($this->parse('16021-2025')['tender_guarantee_required']);
    }

    public function test_a_notice_without_award_criteria_yields_an_empty_list_not_an_error(): void
    {
        $terms = $this->parse('16021-2025');

        $this->assertSame([], $terms['award_criteria']);
        $this->assertSame('restricted', $terms['procedure_code']);
    }

    public function test_many_requirement_codes_with_one_description_never_borrow_it_from_siblings(): void
    {
        $requirements = $this->parse('5863-2025')['tenderer_requirements'];

        $this->assertCount(23, $requirements);

        $described = array_values(array_filter(
            $requirements,
            static fn (array $requirement): bool => $requirement['description'] !== null
        ));

        $this->assertCount(1, $described);
    }

    public function test_requirement_codes_without_any_description_all_stay_null(): void
    {
        $requirements = $this->parse('16021-2025')['tenderer_requirements'];

        $this->assertCount(2, $requirements);

        foreach ($requirements as $requirement) {
            $this->assertNull($requirement['description']);
        }
    }

    public function test_requirements_keep_their_own_list_name_and_are_not_merged_across_categories(): void
    {
        $requirements = $this->parse('5863-2025')['tenderer_requirements'];

        $listNames = array_values(array_unique(array_column($requirements, 'list_name')));

        sort($listNames);

        $this->assertSame(
            ['exclusion-ground', 'missing-info-submission', 'reserved-procurement'],
            $listNames
        );
    }

    public function test_a_document_reference_without_a_uri_is_kept_with_a_null_uri(): void
    {
        $references = $this->parse('15802-2025')['document_references'];

        $this->assertContains(
            ['document_type' => 'non-restricted-document', 'uri' => null],
            $references
        );
    }

    public function test_a_real_document_url_is_captured_verbatim(): void
    {
        $references = $this->parse('5863-2025')['document_references'];

        $this->assertSame(
            'https://www.vergabe24.de/vergabeunterlagen/54321-Tender-19426599730-545af46d3e16a7e2',
            $references[0]['uri']
        );
    }

    public function test_a_buyer_pointer_to_the_tender_documents_is_stored_verbatim(): void
    {
        $requirements = $this->parse('15074-2025')['tenderer_requirements'];

        $descriptions = array_column($requirements, 'description');

        $this->assertContains('Zie selectieleidraad in bijlage.', $descriptions);
    }

    public function test_repeated_lot_level_criteria_collapse_to_one_while_lot_count_stays_visible(): void
    {
        $terms = $this->parse('15802-2025');

        $this->assertSame(3, $terms['lot_count']);
        $this->assertCount(1, $terms['award_criteria']);
    }

    public function test_an_award_criterion_weight_always_travels_with_the_code_that_gives_it_meaning(): void
    {
        $ordinal = $this->parse('15802-2025')['award_criteria'][0];
        $points = $this->parse('27268-2025')['award_criteria'][0];
        $percentage = $this->parse('5863-2025')['award_criteria'][0];

        $this->assertSame(['1', 'ord-imp'], [$ordinal['weight_value'], $ordinal['weight_code']]);
        $this->assertSame(['100', 'poi-exa'], [$points['weight_value'], $points['weight_code']]);
        $this->assertSame(['100.00', 'per-exa'], [$percentage['weight_value'], $percentage['weight_code']]);
    }

    public function test_a_criterion_without_a_weight_keeps_both_weight_fields_null(): void
    {
        $criterion = $this->parse('15074-2025')['award_criteria'][0];

        $this->assertSame('price', $criterion['type']);
        $this->assertNull($criterion['weight_value']);
        $this->assertNull($criterion['weight_code']);
    }

    public function test_bilingual_submission_languages_are_both_kept_without_duplicates(): void
    {
        $terms = $this->parse('16021-2025');

        $this->assertSame(['NLD', 'FRA'], $terms['submission_languages']);
        $this->assertSame('FRA', $terms['notice_language']);
    }

    public function test_procedure_codes_are_read_from_the_procedure_type_list(): void
    {
        $this->assertSame('open', $this->parse('5863-2025')['procedure_code']);
        $this->assertSame('restricted', $this->parse('16021-2025')['procedure_code']);
        $this->assertSame('neg-w-call', $this->parse('15074-2025')['procedure_code']);
    }

    public function test_the_source_hash_is_stable_for_identical_input(): void
    {
        $first = $this->parse('27268-2025')['source_sha256'];
        $second = $this->parse('27268-2025')['source_sha256'];

        $this->assertSame($first, $second);
        $this->assertSame(64, strlen($first));
    }
}
