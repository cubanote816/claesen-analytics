<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Modules\Opportunities\Services\TedNoticeMapper;
use Tests\TestCase;

/**
 * CLA-412 Work Unit 2 — the TED notice mapper writes directly into the
 * CLA-410 foundation entities. No raw payload is ever persisted; unknown
 * values stay null, never fabricated or coerced to zero; re-processing the
 * same notice is a no-op.
 */
class TedNoticeMapperTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURES = __DIR__.'/../Fixtures/ted';

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(self::FIXTURES."/{$name}.json"), true);
    }

    private function source(): OpportunitySource
    {
        return OpportunitySource::factory()->create(['namespace' => 'ted']);
    }

    public function test_a_full_notice_fixture_maps_to_the_foundation_entities(): void
    {
        $notice = $this->fixture('search-success')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertSame(1, Opportunity::count());
        $this->assertSame(1, OpportunityNotice::count());
        $this->assertSame(1, Buyer::count());

        $this->assertSame('331891-2016', $result->external_notice_id);
        $this->assertSame('United Kingdom-Birkenhead: Street-lighting columns', $result->title);
        $this->assertSame('245000.0000', (string) $result->value_amount);
        $this->assertSame('EUR', $result->value_currency);
        $this->assertNotNull($result->buyer_id);
        $this->assertSame('GB-LGO-11223344', $result->buyer->external_buyer_id);
        $this->assertSame('Wirral Borough Council', $result->buyer->display_name);
    }

    public function test_an_award_notice_populates_the_winner_name_from_the_same_payload(): void
    {
        $notice = $this->fixture('search-awards')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertSame('418276-2026', $result->external_notice_id);
        $this->assertSame('Klaver Infratechniek B.V.', $result->winner_name);
        $this->assertSame('Gemeente Velsen', $result->buyer->display_name);
        $this->assertSame(OpportunityStatus::Complete, $result->normalized_status);
    }

    public function test_the_winner_identifier_is_stored_exactly_as_published(): void
    {
        // Not normalised here on purpose: normalising is WinnerIdentity's job on
        // the Prospects side, and normalising in two places is how the two
        // drift apart.
        $notice = $this->fixture('search-works-awards')['notices'][2];
        $mapper = new TedNoticeMapper($this->source());

        $this->assertSame('DE293317752', $mapper->map($notice)->winner_identifier);
    }

    public function test_a_messy_winner_identifier_is_kept_verbatim_not_cleaned(): void
    {
        // '5363 Paderborn' is a real commercial-register value with a city in
        // it. Storing it as published keeps the mess auditable.
        $notice = $this->fixture('search-works-awards')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $this->assertSame('5363 Paderborn', $mapper->map($notice)->winner_identifier);
    }

    public function test_a_competition_notice_leaves_the_winner_name_null(): void
    {
        $notice = $this->fixture('search-success')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertNull($result->winner_name);
    }

    public function test_a_notice_without_total_value_leaves_value_fields_null(): void
    {
        $notice = $this->fixture('search-success')['notices'][1];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertNull($result->value_amount);
        $this->assertNull($result->value_currency);
    }

    public function test_a_notice_without_buyer_identifier_leaves_the_buyer_unset(): void
    {
        $notice = $this->fixture('search-success')['notices'][1];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertNull($result->buyer_id);
        $this->assertSame(0, Buyer::count());
    }

    public function test_a_notice_without_a_recognized_form_type_maps_to_unknown_status(): void
    {
        $notice = $this->fixture('search-success')['notices'][1];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertSame(OpportunityStatus::Unknown, $result->normalized_status);
    }

    public function test_country_code_cpv_codes_and_deadline_map_from_verified_fields(): void
    {
        $notice = $this->fixture('search-success')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        // TED publishes alpha-3 ("GBR"); normalised to alpha-2 at ingestion
        // since CLA-583 so it can match CommercialPreference, which a DB
        // CHECK restricts to alpha-2.
        $this->assertSame('GB', $result->country_code);

        // The bug CLA-583 fixed was not a wrong value but an unmatchable
        // shape: ExcludedCountryRule can only ever eliminate when the stored
        // code satisfies the very regex that CHECK enforces.
        $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', (string) $result->country_code);
        $this->assertSame(['34928510'], $result->cpv_codes);
        $this->assertSame('2025-02-05 10:00:00', $result->submission_deadline_at->format('Y-m-d H:i:s'));
    }

    public function test_duplicated_cpv_codes_across_lots_are_deduplicated(): void
    {
        $notice = $this->fixture('search-success')['notices'][1];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertSame(['34928500', '34928510', '50232100'], $result->cpv_codes);
    }

    public function test_a_notice_without_deadline_fields_leaves_it_null(): void
    {
        $notice = $this->fixture('search-success')['notices'][1];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertNull($result->submission_deadline_at);
    }

    public function test_a_deadline_where_both_date_and_time_carry_their_own_z_suffix_still_parses(): void
    {
        // Real TED record (16780-2024, fetched live 2026-09-19): both
        // deadline-receipt-tender-date-lot ("2029-01-23Z") and
        // deadline-receipt-tender-time-lot ("11:00:00Z") already carry a
        // trailing UTC "Z" marker. Naively concatenating them as
        // "{date}T{time}" produces the invalid "2029-01-23ZT11:00:00Z" and
        // throws -- found against a real batch of 50 2026-09-19, 11/50
        // (22%) failed this way (CLA-571).
        $notice = $this->fixture('search-z-suffix-deadline')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertSame('2029-01-23 11:00:00', $result->submission_deadline_at->format('Y-m-d H:i:s'));
    }

    public function test_multiple_lots_use_the_earliest_deadline(): void
    {
        $notice = $this->fixture('search-success')['notices'][2];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        // Lot 0: 2025-03-01T09:00:00+01:00 (paired time).
        // Lot 1: 2025-02-15, no paired time -> defaults to 00:00:00+01:00
        // (that date's own offset), which is earlier than lot 0.
        $this->assertSame('2025-02-15 00:00:00', $result->submission_deadline_at->format('Y-m-d H:i:s'));
    }

    public function test_evidence_locator_is_populated_and_bounded(): void
    {
        $notice = $this->fixture('search-success')['notices'][0];
        $mapper = new TedNoticeMapper($this->source());

        $result = $mapper->map($notice);

        $this->assertSame('https://ted.europa.eu/en/notice/331891-2016/html', $result->evidence_locator);
        $this->assertLessThanOrEqual(1024, strlen($result->evidence_locator));
    }

    public function test_reprocessing_the_same_notice_does_not_duplicate_anything(): void
    {
        $notice = $this->fixture('search-success')['notices'][0];
        $source = $this->source();
        $mapper = new TedNoticeMapper($source);

        $mapper->map($notice);
        $mapper->map($notice);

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

    public function test_a_mapped_notice_cannot_be_mutated_afterward(): void
    {
        $notice = $this->fixture('search-success')['notices'][0];
        $result = (new TedNoticeMapper($this->source()))->map($notice);

        $this->expectException(LogicException::class);

        $result->update(['title' => 'Mutated title']);
    }
}
