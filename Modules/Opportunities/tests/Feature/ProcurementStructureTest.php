<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityLot;
use Modules\Opportunities\Models\OpportunityLotRevision;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 3 — a procurement process retains multiple immutable
 * notices/revisions and independently addressable lots without collapsing
 * identity or overwriting earlier evidence.
 */
class ProcurementStructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_opportunity_can_have_multiple_notices(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-a']);
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-b']);

        $this->assertCount(2, $opportunity->notices()->get());
    }

    public function test_a_new_revision_does_not_overwrite_the_earlier_notice(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $first = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-1',
            'external_revision_id' => null,
            'title' => 'Original title',
        ]);

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-1',
            'external_revision_id' => 'rev-2',
            'title' => 'Revised title',
        ]);

        $this->assertSame('Original title', $first->fresh()->title);
    }

    public function test_duplicate_revision_within_the_same_notice_context_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-1',
            'external_revision_id' => 'rev-1',
        ]);

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-1',
            'external_revision_id' => 'rev-1',
        ]);
    }

    public function test_two_notices_without_a_revision_id_for_the_same_notice_are_rejected(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-1',
            'external_revision_id' => null,
        ]);

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'external_notice_id' => 'notice-1',
            'external_revision_id' => null,
        ]);
    }

    public function test_notice_must_belong_to_a_source_consistent_opportunity(): void
    {
        $sourceA = OpportunitySource::factory()->create();
        $sourceB = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($sourceA, 'source')->create();

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()->for($sourceB, 'source')->for($opportunity)->create();
    }

    public function test_notice_buyer_must_be_source_consistent(): void
    {
        $sourceA = OpportunitySource::factory()->create();
        $sourceB = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($sourceA, 'source')->create();
        $buyer = Buyer::factory()->for($sourceB, 'source')->create();

        $this->expectException(QueryException::class);

        OpportunityNotice::factory()->for($sourceA, 'source')->for($opportunity)->create(['buyer_id' => $buyer->id]);
    }

    public function test_notice_without_a_reliable_buyer_leaves_the_buyer_unknown(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(['buyer_id' => null]);

        $this->assertNull($notice->buyer_id);
    }

    public function test_duplicate_notice_titles_do_not_merge(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunityA = Opportunity::factory()->for($source, 'source')->create();
        $opportunityB = Opportunity::factory()->for($source, 'source')->create();

        $noticeA = OpportunityNotice::factory()->for($source, 'source')->for($opportunityA)->create(['title' => 'Shared Title']);
        $noticeB = OpportunityNotice::factory()->for($source, 'source')->for($opportunityB)->create(['title' => 'Shared Title']);

        $this->assertNotSame($noticeA->id, $noticeB->id);
        $this->assertSame('Shared Title', $noticeB->title);
    }

    public function test_opportunity_can_have_multiple_lots(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create(['external_lot_id' => 'lot-1']);
        OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create(['external_lot_id' => 'lot-2']);

        $this->assertCount(2, $opportunity->lots()->get());
    }

    public function test_duplicate_lot_id_within_the_same_source_and_opportunity_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create(['external_lot_id' => 'lot-1']);

        $this->expectException(QueryException::class);

        OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create(['external_lot_id' => 'lot-1']);
    }

    public function test_same_lot_id_across_different_opportunities_is_accepted(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunityA = Opportunity::factory()->for($source, 'source')->create();
        $opportunityB = Opportunity::factory()->for($source, 'source')->create();

        $lotA = OpportunityLot::factory()->for($source, 'source')->for($opportunityA)->create(['external_lot_id' => 'lot-1']);
        $lotB = OpportunityLot::factory()->for($source, 'source')->for($opportunityB)->create(['external_lot_id' => 'lot-1']);

        $this->assertNotSame($lotA->id, $lotB->id);
    }

    public function test_lot_must_belong_to_a_source_consistent_opportunity(): void
    {
        $sourceA = OpportunitySource::factory()->create();
        $sourceB = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($sourceA, 'source')->create();

        $this->expectException(QueryException::class);

        OpportunityLot::factory()->for($sourceB, 'source')->for($opportunity)->create();
    }

    public function test_lot_identity_columns_are_immutable_after_creation(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $lot = OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create(['external_lot_id' => 'lot-1']);

        $this->expectException(LogicException::class);

        $lot->external_lot_id = 'lot-changed';
        $lot->save();
    }

    public function test_lot_revision_belongs_to_a_lot_and_notice_of_the_same_opportunity(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $lot = OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();

        $revision = OpportunityLotRevision::factory()
            ->for($opportunity)
            ->for($lot, 'lot')
            ->for($notice, 'notice')
            ->create();

        $this->assertSame($lot->id, $revision->opportunity_lot_id);
        $this->assertSame($notice->id, $revision->opportunity_notice_id);
    }

    public function test_lot_revision_rejects_a_lot_from_a_different_opportunity(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunityA = Opportunity::factory()->for($source, 'source')->create();
        $opportunityB = Opportunity::factory()->for($source, 'source')->create();
        $lotFromB = OpportunityLot::factory()->for($source, 'source')->for($opportunityB)->create();
        $noticeFromA = OpportunityNotice::factory()->for($source, 'source')->for($opportunityA)->create();

        $this->expectException(QueryException::class);

        OpportunityLotRevision::factory()
            ->for($opportunityA)
            ->for($lotFromB, 'lot')
            ->for($noticeFromA, 'notice')
            ->create();
    }

    public function test_lot_revision_rejects_a_notice_from_a_different_opportunity(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunityA = Opportunity::factory()->for($source, 'source')->create();
        $opportunityB = Opportunity::factory()->for($source, 'source')->create();
        $lotFromA = OpportunityLot::factory()->for($source, 'source')->for($opportunityA)->create();
        $noticeFromB = OpportunityNotice::factory()->for($source, 'source')->for($opportunityB)->create();

        $this->expectException(QueryException::class);

        OpportunityLotRevision::factory()
            ->for($opportunityA)
            ->for($lotFromA, 'lot')
            ->for($noticeFromB, 'notice')
            ->create();
    }

    public function test_a_lot_can_have_a_new_revision_for_each_notice(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $lot = OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create();
        $noticeOne = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-1']);
        $noticeTwo = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create(['external_notice_id' => 'notice-2']);

        OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($noticeOne, 'notice')->create(['title' => 'First snapshot']);
        OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($noticeTwo, 'notice')->create(['title' => 'Second snapshot']);

        $this->assertCount(2, $lot->revisions()->get());
    }

    public function test_duplicate_lot_revision_for_the_same_notice_and_lot_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $lot = OpportunityLot::factory()->for($source, 'source')->for($opportunity)->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();

        OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($notice, 'notice')->create();

        $this->expectException(QueryException::class);

        OpportunityLotRevision::factory()->for($opportunity)->for($lot, 'lot')->for($notice, 'notice')->create();
    }
}
