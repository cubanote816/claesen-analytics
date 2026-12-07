<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Modules\Opportunities\Enums\CapabilityStatus;
use Modules\Opportunities\Models\CapabilityRegistryEntry;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Models\DigestRecipient;
use Modules\Opportunities\Models\OpportunitySource;
use Tests\TestCase;

/**
 * CLA-410 Work Unit 6 — declarative capability registry, bounded commercial
 * preferences, and inactive/unconfirmed digest recipients. No scoring, no
 * arbitrary rules, no seeded or active recipients, no delivery side effect.
 */
class DeclarativeConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_capability_registry_key_is_unique(): void
    {
        CapabilityRegistryEntry::factory()->create(['key' => 'grid-lighting-design']);

        $this->expectException(QueryException::class);

        CapabilityRegistryEntry::factory()->create(['key' => 'grid-lighting-design']);
    }

    public function test_capability_registry_entry_defaults_to_draft(): void
    {
        $entry = CapabilityRegistryEntry::factory()->create();

        $this->assertSame(CapabilityStatus::Draft, $entry->status);
    }

    public function test_capability_registry_active_state_is_explicit(): void
    {
        $entry = CapabilityRegistryEntry::factory()->active()->create();

        $this->assertSame(CapabilityStatus::Active, $entry->status);
    }

    public function test_capability_registry_status_is_limited_to_known_values(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_capability_registry_entries')->insert([
            'key' => 'unknown-status-entry',
            'name' => 'Unknown status entry',
            'status' => 'evaluating',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_preference_global_scope_requires_a_null_source(): void
    {
        $source = OpportunitySource::factory()->create();

        $this->expectException(QueryException::class);

        CommercialPreference::factory()->global()->create(['opportunity_source_id' => $source->id]);
    }

    public function test_preference_source_scope_requires_a_non_null_source(): void
    {
        $this->expectException(QueryException::class);

        CommercialPreference::factory()->sourceScoped(OpportunitySource::factory()->create())->create(['opportunity_source_id' => null]);
    }

    public function test_preference_dimension_and_value_type_must_be_paired_correctly(): void
    {
        $this->expectException(QueryException::class);

        CommercialPreference::factory()->geography()->create(['value_type' => 'internal_category_code']);
    }

    public function test_preference_country_code_must_be_two_uppercase_letters(): void
    {
        $this->expectException(QueryException::class);

        CommercialPreference::factory()->geography()->create(['declared_value' => 'be']);
    }

    public function test_preference_country_code_rejects_three_letters(): void
    {
        $this->expectException(QueryException::class);

        CommercialPreference::factory()->geography()->create(['declared_value' => 'BEL']);
    }

    public function test_preference_category_code_accepts_a_bounded_ascii_slug(): void
    {
        $preference = CommercialPreference::factory()->category()->create(['declared_value' => 'outdoor_lighting-1']);

        $this->assertSame('outdoor_lighting-1', $preference->declared_value);
    }

    public function test_preference_declared_value_rejects_expression_or_sql_content(): void
    {
        $this->expectException(QueryException::class);

        CommercialPreference::factory()->category()->create(['declared_value' => "1=1 OR '--"]);
    }

    public function test_preference_defaults_to_inactive(): void
    {
        $preference = CommercialPreference::factory()->create();

        $this->assertFalse($preference->is_active);
    }

    public function test_global_preference_duplicate_declaration_is_rejected(): void
    {
        CommercialPreference::factory()->global()->geography()->create(['declared_value' => 'BE']);

        $this->expectException(QueryException::class);

        CommercialPreference::factory()->global()->geography()->create(['declared_value' => 'BE']);
    }

    public function test_source_scoped_preference_duplicate_within_same_source_is_rejected(): void
    {
        $source = OpportunitySource::factory()->create();

        CommercialPreference::factory()->sourceScoped($source)->geography()->create(['declared_value' => 'BE']);

        $this->expectException(QueryException::class);

        CommercialPreference::factory()->sourceScoped($source)->geography()->create(['declared_value' => 'BE']);
    }

    public function test_same_declared_value_can_coexist_for_global_and_a_specific_source(): void
    {
        $source = OpportunitySource::factory()->create();

        $global = CommercialPreference::factory()->global()->geography()->create(['declared_value' => 'BE']);
        $scoped = CommercialPreference::factory()->sourceScoped($source)->geography()->create(['declared_value' => 'BE']);

        $this->assertNotSame($global->id, $scoped->id);
    }

    public function test_preference_scope_is_limited_to_known_values(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_commercial_preferences')->insert([
            'scope' => 'regional',
            'opportunity_source_id' => null,
            'dimension' => 'geography_country',
            'value_type' => 'iso_country_code',
            'declared_value' => 'BE',
            'disposition' => 'preferred',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_preference_disposition_is_limited_to_known_values(): void
    {
        $this->expectException(QueryException::class);

        DB::table('opportunities_commercial_preferences')->insert([
            'scope' => 'global',
            'opportunity_source_id' => null,
            'dimension' => 'geography_country',
            'value_type' => 'iso_country_code',
            'declared_value' => 'BE',
            'disposition' => 'maybe',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_digest_recipient_defaults_to_inactive_and_unconfirmed(): void
    {
        $recipient = DigestRecipient::factory()->create();

        $this->assertFalse($recipient->is_active);
        $this->assertNull($recipient->confirmed_at);
    }

    public function test_digest_recipient_confirmation_time_and_actor_must_both_be_present_or_both_absent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DigestRecipient::factory()->create(['confirmed_at' => now(), 'confirmed_by_user_id' => null]);
    }

    public function test_active_recipient_must_be_confirmed_and_identifiable(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DigestRecipient::factory()->create([
            'is_active' => true,
            'confirmed_at' => null,
            'confirmed_by_user_id' => null,
            'user_id' => null,
            'delivery_email' => null,
        ]);
    }

    public function test_digest_recipient_personal_details_round_trip_through_encryption(): void
    {
        $recipient = DigestRecipient::factory()->create([
            'display_name' => 'Reviewer Example',
            'delivery_email' => 'reviewer@example.test',
        ]);

        $fresh = $recipient->fresh();
        $this->assertSame('Reviewer Example', $fresh->display_name);
        $this->assertSame('reviewer@example.test', $fresh->delivery_email);

        $rawColumn = DB::table('opportunities_digest_recipients')->where('id', $recipient->id)->value('delivery_email');
        $this->assertStringNotContainsString('reviewer@example.test', (string) $rawColumn);
    }

    public function test_confirmed_state_alone_does_not_activate_a_recipient(): void
    {
        $recipient = DigestRecipient::factory()->confirmed()->create();

        $this->assertFalse($recipient->is_active);
        $this->assertNotNull($recipient->confirmed_at);
    }

    public function test_active_confirmed_state_is_explicit_and_identifiable(): void
    {
        $recipient = DigestRecipient::factory()->activeConfirmed()->create();

        $this->assertTrue($recipient->is_active);
        $this->assertNotNull($recipient->confirmed_at);
        $this->assertTrue($recipient->user_id !== null || $recipient->delivery_email !== null);
    }

    public function test_zero_recipients_are_active_by_default_across_a_batch(): void
    {
        DigestRecipient::factory()->count(5)->create();

        $this->assertSame(0, DigestRecipient::where('is_active', true)->count());
    }

    public function test_creating_configuration_records_produces_no_delivery_side_effect(): void
    {
        Mail::fake();
        Queue::fake();

        CapabilityRegistryEntry::factory()->create();
        CommercialPreference::factory()->create();
        DigestRecipient::factory()->activeConfirmed()->create();

        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }
}
