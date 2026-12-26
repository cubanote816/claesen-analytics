<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Opportunities\Models\CommercialPreference;
use Tests\TestCase;

/**
 * CLA-415 Work Unit 1 — CommercialPreference gains audit columns
 * (created_by/updated_by + permanent snapshots, same pattern as
 * Feedback.actor_user_id/actor_user_id_snapshot). Nullable throughout so
 * existing raw-insert fixtures (DeclarativeConfigurationTest) keep working
 * unmodified.
 */
class CommercialPreferenceAuditColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_columns_are_nullable(): void
    {
        $preference = CommercialPreference::factory()->create();

        $this->assertNull($preference->created_by_user_id);
        $this->assertNull($preference->created_by_user_id_snapshot);
        $this->assertNull($preference->updated_by_user_id);
        $this->assertNull($preference->updated_by_user_id_snapshot);
    }

    public function test_audit_columns_populate_and_survive_actor_deletion(): void
    {
        $actor = User::factory()->create();

        $preference = CommercialPreference::factory()->create([
            'created_by_user_id' => $actor->id,
            'created_by_user_id_snapshot' => $actor->id,
            'updated_by_user_id' => $actor->id,
            'updated_by_user_id_snapshot' => $actor->id,
        ]);

        $actor->delete();
        $fresh = $preference->fresh();

        $this->assertNull($fresh->created_by_user_id);
        $this->assertNull($fresh->updated_by_user_id);
        $this->assertSame($actor->id, $fresh->created_by_user_id_snapshot);
        $this->assertSame($actor->id, $fresh->updated_by_user_id_snapshot);
    }

    public function test_created_by_and_updated_by_relations_resolve(): void
    {
        $actor = User::factory()->create();
        $preference = CommercialPreference::factory()->create([
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $this->assertSame($actor->id, $preference->createdBy->id);
        $this->assertSame($actor->id, $preference->updatedBy->id);
    }
}
