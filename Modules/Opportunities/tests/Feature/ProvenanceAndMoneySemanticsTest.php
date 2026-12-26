<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityLot;
use Modules\Opportunities\Models\OpportunityLotRevision;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 3 — provenance, evidence, distinct timestamps, and money
 * semantics for notices and lot revisions. Unknown never becomes zero, and
 * earlier evidence is never overwritten by a later revision.
 */
class ProvenanceAndMoneySemanticsTest extends TestCase
{
    use RefreshDatabase;

    private function makeOpportunity(): Opportunity
    {
        $source = OpportunitySource::factory()->create();

        return Opportunity::factory()->for($source, 'source')->create();
    }

    public function test_notice_preserves_distinct_source_and_application_timestamps(): void
    {
        $opportunity = $this->makeOpportunity();
        $publishedAt = now()->subDays(10)->startOfSecond();
        $revisedAt = now()->subDays(2)->startOfSecond();
        $observedAt = now()->subDay()->startOfSecond();

        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create([
                'published_at' => $publishedAt,
                'revised_at' => $revisedAt,
                'observed_at' => $observedAt,
            ]);

        $this->assertTrue($notice->published_at->equalTo($publishedAt));
        $this->assertTrue($notice->revised_at->equalTo($revisedAt));
        $this->assertTrue($notice->observed_at->equalTo($observedAt));
        $this->assertNotNull($notice->created_at);
        $this->assertFalse($notice->created_at->equalTo($publishedAt));
    }

    public function test_unknown_value_amount_remains_null_not_zero(): void
    {
        $opportunity = $this->makeOpportunity();

        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->unknownValue()
            ->create();

        $this->assertNull($notice->value_amount);
    }

    public function test_known_zero_value_amount_is_distinct_from_unknown(): void
    {
        $opportunity = $this->makeOpportunity();

        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->knownZeroValue()
            ->create();

        $this->assertNotNull($notice->value_amount);
        $this->assertSame('0.0000', $notice->value_amount);
    }

    public function test_known_nonzero_value_amount_and_currency_are_retained(): void
    {
        $opportunity = $this->makeOpportunity();

        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->knownValue()
            ->create(['value_amount' => '125000.5000', 'value_currency' => 'EUR']);

        $this->assertSame('125000.5000', $notice->value_amount);
        $this->assertSame('EUR', $notice->value_currency);
    }

    public function test_amount_without_currency_remains_incomplete_not_zero(): void
    {
        $opportunity = $this->makeOpportunity();

        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->withoutCurrency()
            ->create(['value_amount' => '9000.0000']);

        $this->assertSame('9000.0000', $notice->value_amount);
        $this->assertNull($notice->value_currency);
    }

    public function test_negative_value_amount_is_rejected(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(['value_amount' => '-1.0000']);
    }

    public function test_invalid_currency_shape_is_rejected(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(['value_amount' => '100.0000', 'value_currency' => 'eur']);
    }

    public function test_revised_at_must_not_precede_published_at(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create([
                'published_at' => now(),
                'revised_at' => now()->subDay(),
            ]);
    }

    public function test_evidence_locator_is_required_on_a_notice(): void
    {
        $opportunity = $this->makeOpportunity();

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(['evidence_locator' => null]);
    }

    public function test_evidence_sha256_is_optional_and_stores_the_digest_when_provided(): void
    {
        $opportunity = $this->makeOpportunity();
        $digest = hash('sha256', 'evidence-body');

        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(['evidence_sha256' => $digest]);

        $this->assertSame($digest, $notice->evidence_sha256);
    }

    public function test_earlier_notice_evidence_survives_a_later_revision(): void
    {
        $opportunity = $this->makeOpportunity();

        $earlier = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create([
                'external_notice_id' => 'notice-1',
                'external_revision_id' => null,
                'evidence_locator' => 'https://example.test/evidence/original',
                'evidence_sha256' => hash('sha256', 'original'),
            ]);

        OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create([
                'external_notice_id' => 'notice-1',
                'external_revision_id' => 'rev-2',
                'evidence_locator' => 'https://example.test/evidence/revised',
                'evidence_sha256' => hash('sha256', 'revised'),
            ]);

        $fresh = $earlier->fresh();
        $this->assertSame('https://example.test/evidence/original', $fresh->evidence_locator);
        $this->assertSame(hash('sha256', 'original'), $fresh->evidence_sha256);
    }

    public function test_notice_normalized_status_defaults_to_unknown_when_omitted(): void
    {
        $opportunity = $this->makeOpportunity();

        $noticeId = DB::table('opportunities_notices')->insertGetId([
            'opportunity_id' => $opportunity->id,
            'opportunity_source_id' => $opportunity->opportunity_source_id,
            'external_notice_id' => 'notice-no-status',
            'observed_at' => now(),
            'evidence_locator' => 'https://example.test/evidence/no-status',
            'created_at' => now(),
        ]);

        $notice = OpportunityNotice::find($noticeId);

        $this->assertSame(OpportunityStatus::Unknown, $notice->normalized_status);
    }

    public function test_notice_cannot_be_updated_after_creation(): void
    {
        $opportunity = $this->makeOpportunity();
        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create();

        $this->expectException(LogicException::class);

        $notice->title = 'Changed after the fact';
        $notice->save();
    }

    public function test_notice_cannot_be_deleted(): void
    {
        $opportunity = $this->makeOpportunity();
        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create();

        $this->expectException(LogicException::class);

        $notice->delete();
    }

    public function test_lot_revision_unknown_zero_and_incomplete_money_states_are_distinct(): void
    {
        $opportunity = $this->makeOpportunity();
        $lot = OpportunityLot::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $noticeOne = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-money-1']);
        $noticeTwo = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-money-2']);
        $noticeThree = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-money-3']);

        $unknown = OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($noticeOne, 'notice')->unknownValue()->create();
        $zero = OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($noticeTwo, 'notice')->knownZeroValue()->create();
        $incomplete = OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($noticeThree, 'notice')->knownValue()->withoutCurrency()->create();

        $this->assertNull($unknown->value_amount);
        $this->assertSame('0.0000', $zero->value_amount);
        $this->assertNotNull($incomplete->value_amount);
        $this->assertNull($incomplete->value_currency);
    }

    public function test_lot_revision_preserves_notice_provenance_without_duplicating_evidence(): void
    {
        $opportunity = $this->makeOpportunity();
        $lot = OpportunityLot::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create(['evidence_locator' => 'https://example.test/evidence/lot-source']);

        $revision = OpportunityLotRevision::factory()
            ->for($opportunity)
            ->for($lot, 'lot')
            ->for($notice, 'notice')
            ->knownValue()
            ->create(['value_amount' => '4200.0000', 'value_currency' => 'EUR']);

        $this->assertSame('4200.0000', $revision->value_amount);
        $this->assertSame('EUR', $revision->value_currency);
        $this->assertSame('https://example.test/evidence/lot-source', $revision->notice->evidence_locator);
    }

    public function test_lot_revision_negative_value_amount_is_rejected(): void
    {
        $opportunity = $this->makeOpportunity();
        $lot = OpportunityLot::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $notice = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create();

        $this->expectException(QueryException::class);

        OpportunityLotRevision::factory()
            ->for($opportunity)
            ->for($lot, 'lot')
            ->for($notice, 'notice')
            ->create(['value_amount' => '-50.0000']);
    }

    public function test_lot_revision_cannot_be_updated_after_creation(): void
    {
        $opportunity = $this->makeOpportunity();
        $lot = OpportunityLot::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $notice = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $revision = OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($notice, 'notice')->create();

        $this->expectException(LogicException::class);

        $revision->title = 'Changed after the fact';
        $revision->save();
    }

    public function test_lot_revision_cannot_be_deleted(): void
    {
        $opportunity = $this->makeOpportunity();
        $lot = OpportunityLot::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $notice = OpportunityNotice::factory()->for($opportunity->source, 'source')->for($opportunity)->create();
        $revision = OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($notice, 'notice')->create();

        $this->expectException(LogicException::class);

        $revision->delete();
    }

    public function test_no_full_source_payload_columns_exist_on_notice(): void
    {
        $opportunity = $this->makeOpportunity();
        $notice = OpportunityNotice::factory()
            ->for($opportunity->source, 'source')
            ->for($opportunity)
            ->create();

        $this->assertArrayNotHasKey('payload', $notice->getAttributes());
        $this->assertArrayNotHasKey('raw_document', $notice->getAttributes());
        $this->assertArrayNotHasKey('html', $notice->getAttributes());
    }
}
