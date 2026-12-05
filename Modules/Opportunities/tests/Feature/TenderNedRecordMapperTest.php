<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\TenderNedRecordMapper;
use Tests\TestCase;

/**
 * CLA-413 Work Unit 2 — the TenderNed record mapper writes directly into the
 * CLA-410 foundation entities. No raw payload is ever persisted; unknown
 * values stay null; re-processing the same record is a no-op.
 */
class TenderNedRecordMapperTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/tenderned';

    /**
     * @return array<int, array<string, mixed>>
     */
    private function records(): array
    {
        $lines = file(self::FIXTURES.'/tenderned-2016-sample.jsonl', FILE_IGNORE_NEW_LINES);

        return array_map(static fn (string $line): array => json_decode($line, true), $lines);
    }

    private function source(): OpportunitySource
    {
        return OpportunitySource::factory()->create(['namespace' => 'tenderned']);
    }

    public function test_a_full_record_with_an_award_maps_to_the_foundation_entities(): void
    {
        $record = $this->records()[0];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertSame(1, Opportunity::count());
        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(1, Buyer::count());

        $this->assertSame('ocds-1l04xe-100100', $result->external_notice_id);
        $this->assertSame('ocds-1l04xe-100100', $result->ocid);
        $this->assertSame('Vervanging straatverlichting centrum', $result->title);
        $this->assertSame('185000.0000', (string) $result->value_amount);
        $this->assertSame('EUR', $result->value_currency);
        $this->assertNotNull($result->buyer_id);
        $this->assertSame('41111111', $result->buyer->external_buyer_id);
        $this->assertSame('Gemeente Voorbeeld', $result->buyer->display_name);
    }

    public function test_country_code_cpv_codes_and_deadline_map_from_verified_fields(): void
    {
        $record = $this->records()[0];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertSame('NL', $result->country_code);
        $this->assertSame(['45316110'], $result->cpv_codes);
        $this->assertSame('2025-02-05 10:00:00', $result->submission_deadline_at->format('Y-m-d H:i:s'));
    }

    public function test_a_record_without_a_buyer_role_party_leaves_country_code_null(): void
    {
        $record = $this->records()[3];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertNull($result->country_code);
    }

    public function test_a_record_without_a_deadline_leaves_it_null(): void
    {
        $record = $this->records()[1];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertNull($result->submission_deadline_at);
    }

    public function test_a_record_without_an_award_leaves_value_fields_null(): void
    {
        $record = $this->records()[1];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertNull($result->value_amount);
        $this->assertNull($result->value_currency);
        $this->assertNull($result->winner_name);
    }

    public function test_winner_name_is_captured_from_the_same_award_as_the_value(): void
    {
        $record = $this->records()[0];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertSame('Lichtinstallaties BV', $result->winner_name);
    }

    public function test_a_record_without_a_buyer_role_party_leaves_the_buyer_unset(): void
    {
        $record = $this->records()[3];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertNull($result->buyer_id);
        $this->assertSame(0, Buyer::count());
    }

    public function test_evidence_locator_is_populated_and_bounded(): void
    {
        $record = $this->records()[0];
        $mapper = new TenderNedRecordMapper($this->source());

        $result = $mapper->map($record);

        $this->assertSame('https://www.tenderned.nl/tenderned-tap/aankondigingen/500001', $result->evidence_locator);
        $this->assertLessThanOrEqual(1024, strlen($result->evidence_locator));
    }

    public function test_reprocessing_the_same_record_does_not_duplicate_anything(): void
    {
        $record = $this->records()[0];
        $mapper = new TenderNedRecordMapper($this->source());

        $mapper->map($record);
        $mapper->map($record);

        $this->assertSame(1, Opportunity::count());
        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(1, Buyer::count());
    }

    public function test_no_raw_payload_column_exists_on_notices_or_opportunities(): void
    {
        foreach (['opportunities_notices', 'opportunities_opportunities'] as $table) {
            $columns = collect(DB::select("SHOW COLUMNS FROM {$table}"))->pluck('Field');

            foreach (['raw_payload', 'payload', 'raw_response', 'raw_json'] as $forbidden) {
                $this->assertFalse($columns->contains($forbidden), "{$table} unexpectedly has a {$forbidden} column");
            }
        }
    }

    public function test_a_mapped_record_cannot_be_mutated_afterward(): void
    {
        $record = $this->records()[0];
        $result = (new TenderNedRecordMapper($this->source()))->map($record);

        $this->expectException(LogicException::class);

        $result->update(['title' => 'Mutated title']);
    }
}
