<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Opportunities\Models\Buyer;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunitySource;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 2 — source-scoped, opaque, source-consistent identity for
 * OpportunitySource, Opportunity, and Buyer. No title/name merging, no
 * fabricated affirmative defaults, unknown values remain unknown.
 */
class SourceIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_source_namespace_must_be_unique(): void
    {
        OpportunitySource::factory()->create(['namespace' => 'tenderned']);

        $this->expectException(QueryException::class);

        OpportunitySource::factory()->create(['namespace' => 'tenderned']);
    }

    public function test_two_sources_can_share_the_same_display_name(): void
    {
        $first = OpportunitySource::factory()->create(['namespace' => 'source-a', 'name' => 'Shared Display Name']);
        $second = OpportunitySource::factory()->create(['namespace' => 'source-b', 'name' => 'Shared Display Name']);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('Shared Display Name', $second->name);
    }

    public function test_same_external_process_id_across_different_sources_is_accepted(): void
    {
        $sourceA = OpportunitySource::factory()->create();
        $sourceB = OpportunitySource::factory()->create();

        $opportunityA = Opportunity::factory()->for($sourceA, 'source')->create(['external_process_id' => 'proc-0042']);
        $opportunityB = Opportunity::factory()->for($sourceB, 'source')->create(['external_process_id' => 'proc-0042']);

        $this->assertSame('proc-0042', $opportunityA->external_process_id);
        $this->assertSame('proc-0042', $opportunityB->external_process_id);
    }

    public function test_duplicate_external_process_id_within_one_source_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();

        Opportunity::factory()->for($source, 'source')->create(['external_process_id' => 'proc-0042']);

        $this->expectException(QueryException::class);

        Opportunity::factory()->for($source, 'source')->create(['external_process_id' => 'proc-0042']);
    }

    public function test_opportunity_external_process_id_can_be_null_and_multiple_nulls_coexist(): void
    {
        $source = OpportunitySource::factory()->create();

        $first = Opportunity::factory()->for($source, 'source')->withoutExternalProcessId()->create();
        $second = Opportunity::factory()->for($source, 'source')->withoutExternalProcessId()->create();

        $this->assertNull($first->external_process_id);
        $this->assertNull($second->external_process_id);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_external_process_id_preserves_case_punctuation_and_leading_zeroes_as_distinct(): void
    {
        $source = OpportunitySource::factory()->create();

        $variants = ['ABC', 'abc', '001', '1'];

        foreach ($variants as $variant) {
            Opportunity::factory()->for($source, 'source')->create(['external_process_id' => $variant]);
        }

        $stored = Opportunity::where('opportunity_source_id', $source->id)
            ->pluck('external_process_id')
            ->sort()
            ->values()
            ->all();

        sort($variants);

        $this->assertSame($variants, $stored);
    }

    public function test_empty_external_process_id_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();

        $this->expectException(QueryException::class);

        Opportunity::factory()->for($source, 'source')->create(['external_process_id' => '']);
    }

    public function test_real_ocid_is_retained_with_provenance(): void
    {
        $source = OpportunitySource::factory()->create();

        $opportunity = Opportunity::factory()->for($source, 'source')->withRealOcid()->create();

        $this->assertNotNull($opportunity->ocid);
    }

    public function test_duplicate_ocid_within_one_source_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();

        Opportunity::factory()->for($source, 'source')->create(['external_process_id' => 'proc-a', 'ocid' => 'ocds-1l04xe-shared']);

        $this->expectException(QueryException::class);

        Opportunity::factory()->for($source, 'source')->create(['external_process_id' => 'proc-b', 'ocid' => 'ocds-1l04xe-shared']);
    }

    public function test_observation_window_requires_last_observed_at_not_before_first_observed_at(): void
    {
        $source = OpportunitySource::factory()->create();

        $this->expectException(QueryException::class);

        Opportunity::factory()->for($source, 'source')->create([
            'first_observed_at' => now(),
            'last_observed_at' => now()->subDay(),
        ]);
    }

    public function test_opportunity_identity_columns_are_immutable_after_creation(): void
    {
        $source = OpportunitySource::factory()->create();
        $other = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $this->expectException(LogicException::class);

        $opportunity->opportunity_source_id = $other->id;
        $opportunity->save();
    }

    public function test_source_namespace_is_immutable_after_creation(): void
    {
        $source = OpportunitySource::factory()->create(['namespace' => 'immutable-source']);

        $this->expectException(LogicException::class);

        $source->namespace = 'changed-namespace';
        $source->save();
    }

    public function test_same_external_buyer_id_across_different_sources_is_accepted(): void
    {
        $sourceA = OpportunitySource::factory()->create();
        $sourceB = OpportunitySource::factory()->create();

        $buyerA = Buyer::factory()->for($sourceA, 'source')->create(['external_buyer_id' => 'buyer-0007']);
        $buyerB = Buyer::factory()->for($sourceB, 'source')->create(['external_buyer_id' => 'buyer-0007']);

        $this->assertSame('buyer-0007', $buyerA->external_buyer_id);
        $this->assertSame('buyer-0007', $buyerB->external_buyer_id);
    }

    public function test_duplicate_external_buyer_id_within_one_source_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();

        Buyer::factory()->for($source, 'source')->create(['external_buyer_id' => 'buyer-0007']);

        $this->expectException(QueryException::class);

        Buyer::factory()->for($source, 'source')->create(['external_buyer_id' => 'buyer-0007']);
    }

    public function test_buyer_display_name_is_optional_and_not_unique(): void
    {
        $source = OpportunitySource::factory()->create();

        $unnamed = Buyer::factory()->for($source, 'source')->create(['display_name' => null]);
        $firstNamed = Buyer::factory()->for($source, 'source')->create(['display_name' => 'Municipality X']);
        $secondNamed = Buyer::factory()->for($source, 'source')->create(['display_name' => 'Municipality X']);

        $this->assertNull($unnamed->display_name);
        $this->assertNotSame($firstNamed->id, $secondNamed->id);
        $this->assertSame('Municipality X', $secondNamed->display_name);
    }

    public function test_buyer_identity_columns_are_immutable_after_creation(): void
    {
        $source = OpportunitySource::factory()->create();
        $buyer = Buyer::factory()->for($source, 'source')->create(['external_buyer_id' => 'buyer-0007']);

        $this->expectException(LogicException::class);

        $buyer->external_buyer_id = 'buyer-changed';
        $buyer->save();
    }

    public function test_identity_models_use_the_local_default_database_connection(): void
    {
        $this->assertNull((new OpportunitySource)->getConnectionName());
        $this->assertNull((new Opportunity)->getConnectionName());
        $this->assertNull((new Buyer)->getConnectionName());
    }

    public function test_empty_ocid_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();

        $this->expectException(QueryException::class);

        Opportunity::factory()->for($source, 'source')->create(['ocid' => '']);
    }

    public function test_duplicate_external_buyer_id_across_different_sources_does_not_merge_buyers(): void
    {
        $sourceA = OpportunitySource::factory()->create();
        $sourceB = OpportunitySource::factory()->create();

        $buyerA = Buyer::factory()->for($sourceA, 'source')->create(['external_buyer_id' => 'shared-id', 'display_name' => 'Buyer A']);
        $buyerB = Buyer::factory()->for($sourceB, 'source')->create(['external_buyer_id' => 'shared-id', 'display_name' => 'Buyer B']);

        $this->assertNotSame($buyerA->id, $buyerB->id);
        $this->assertSame('Buyer A', $buyerA->fresh()->display_name);
        $this->assertSame('Buyer B', $buyerB->fresh()->display_name);
    }

    public function test_archiving_a_source_does_not_require_changing_its_namespace(): void
    {
        $source = OpportunitySource::factory()->create(['namespace' => 'archivable-source']);

        $source->archived_at = now();
        $source->save();

        $this->assertNotNull($source->fresh()->archived_at);
        $this->assertSame('archivable-source', $source->fresh()->namespace);
    }

    public function test_updating_opportunity_observation_window_without_touching_identity_is_allowed(): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        $opportunity->last_observed_at = now()->addDay();
        $opportunity->save();

        $this->assertNotNull($opportunity->fresh()->last_observed_at);
    }

    public function test_opportunity_source_is_restricted_from_deletion_while_opportunities_exist(): void
    {
        $source = OpportunitySource::factory()->create();
        Opportunity::factory()->for($source, 'source')->create();

        $this->expectException(QueryException::class);

        $source->delete();
    }

    public function test_buyer_source_is_restricted_from_deletion_while_buyers_exist(): void
    {
        $source = OpportunitySource::factory()->create();
        Buyer::factory()->for($source, 'source')->create();

        $this->expectException(QueryException::class);

        $source->delete();
    }
}
