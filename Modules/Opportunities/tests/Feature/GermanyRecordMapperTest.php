<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\GermanyRecordMapper;
use Tests\TestCase;

/**
 * CLA-426 Work Unit 2 — GermanyRecordMapper maps real German OCDS records
 * (verified live, 2026-09-19) directly into the CLA-410 foundation
 * entities, using the real field paths this source actually populates
 * (tender.items[].classification.id for CPV, buyer.identifier.id for
 * buyer identity) rather than TenderNed's field paths, which this source
 * never populates. Never persists the raw record. Idempotent on re-run.
 */
class GermanyRecordMapperTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/germany';

    /**
     * @return array<int, array<string, mixed>>
     */
    private function records(): array
    {
        $lines = file(self::FIXTURES.'/germany-2024-sample.jsonl', FILE_IGNORE_NEW_LINES);

        return array_map(static fn (string $line): array => json_decode($line, true), $lines);
    }

    private function source(): OpportunitySource
    {
        return OpportunitySource::firstOrCreate(
            ['namespace' => 'germany'],
            ['name' => 'Germany (BeschA / öffentlichevergabe.de)', 'is_enabled' => true]
        );
    }

    public function test_cpv_is_collected_from_tender_items_not_a_tender_level_field(): void
    {
        $record = $this->records()[0];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame(['45311000'], $notice->cpv_codes);
    }

    public function test_buyer_is_resolved_from_identifier_id_even_without_a_top_level_buyer_id(): void
    {
        $record = $this->records()[2];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertNotNull($notice->buyer);
        $this->assertSame('ORG-0001', $notice->buyer->external_buyer_id);
        $this->assertSame(
            'Bundesagentur für Arbeit Regionales Einkaufszentrum Bayern (mit Zuständigkeit für Bayern und Sachsen)',
            $notice->buyer->display_name,
        );
    }

    public function test_a_cpv_suffix_is_normalized(): void
    {
        $record = $this->records()[3];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame(['45210000'], $notice->cpv_codes);
    }

    public function test_a_record_without_a_country_field_leaves_country_code_null(): void
    {
        $record = $this->records()[3];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertNull($notice->country_code);
    }

    public function test_a_real_award_with_a_supplier_resolves_complete_and_a_value(): void
    {
        $record = $this->records()[4];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame(OpportunityStatus::Complete, $notice->normalized_status);
        $this->assertSame('228318.0000', $notice->value_amount);
        $this->assertSame('EUR', $notice->value_currency);
    }

    public function test_an_award_without_a_supplier_never_resolves_active_or_complete(): void
    {
        $record = $this->records()[1];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame(OpportunityStatus::Unknown, $notice->normalized_status);
        $this->assertNull($notice->value_amount);
    }

    public function test_a_record_without_any_award_resolves_unknown_never_active(): void
    {
        $record = $this->records()[0];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame(OpportunityStatus::Unknown, $notice->normalized_status);
    }

    public function test_submission_deadline_is_always_null_for_this_source(): void
    {
        foreach ($this->records() as $record) {
            $notice = (new GermanyRecordMapper($this->source()))->map($record);

            $this->assertNull($notice->submission_deadline_at);
        }
    }

    public function test_a_record_without_documents_gets_an_empty_string_evidence_locator(): void
    {
        $record = $this->records()[5];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame('', $notice->evidence_locator);
    }

    public function test_a_record_with_documents_uses_the_first_document_url(): void
    {
        $record = $this->records()[0];
        $notice = (new GermanyRecordMapper($this->source()))->map($record);

        $this->assertSame('https://www.evergabe-online.de/tenderdocuments.html?id=608876', $notice->evidence_locator);
    }

    public function test_reprocessing_the_same_record_does_not_duplicate_anything(): void
    {
        $mapper = new GermanyRecordMapper($this->source());
        $record = $this->records()[0];

        $mapper->map($record);
        $mapper->map($record);

        $this->assertSame(1, Opportunity::count());
        $this->assertSame(1, OpportunityNotice::count());
    }

    public function test_no_raw_payload_column_exists_on_notices_or_opportunities(): void
    {
        foreach (['opportunities_opportunities', 'opportunities_notices'] as $table) {
            $columns = collect(DB::select("SHOW COLUMNS FROM {$table}"))->pluck('Field');

            foreach (['raw_payload', 'payload', 'raw_response', 'raw_json'] as $forbidden) {
                $this->assertFalse($columns->contains($forbidden), "{$table} unexpectedly has a {$forbidden} column");
            }
        }
    }
}
