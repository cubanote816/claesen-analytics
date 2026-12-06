<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\CommercialPreferenceScope;
use Modules\Opportunities\Enums\CommercialPreferenceValueType;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Services\CommercialPreferenceService;
use Tests\TestCase;

/**
 * CLA-415 Work Unit 1 — CommercialPreferenceService is the only writer
 * this ticket adds. Validates country shape and duplicate declarations
 * (including against archived rows -- the DB's own unique index doesn't
 * exempt them either) ahead of the DB CHECK/unique-index backstop.
 */
class CommercialPreferenceServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): CommercialPreferenceService
    {
        return app(CommercialPreferenceService::class);
    }

    public function test_create_populates_all_four_audit_columns(): void
    {
        $actor = User::factory()->create();

        $preference = $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'be',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
        ]);

        $this->assertSame($actor->id, $preference->created_by_user_id);
        $this->assertSame($actor->id, $preference->created_by_user_id_snapshot);
        $this->assertSame($actor->id, $preference->updated_by_user_id);
        $this->assertSame($actor->id, $preference->updated_by_user_id_snapshot);
        $this->assertSame('BE', $preference->declared_value);
        $this->assertSame(CommercialPreferenceDimension::GeographyCountry, $preference->dimension);
        $this->assertSame(CommercialPreferenceValueType::IsoCountryCode, $preference->value_type);
    }

    public function test_create_defaults_to_inactive(): void
    {
        $actor = User::factory()->create();

        $preference = $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'NL',
            'disposition' => CommercialPreferenceDisposition::Excluded->value,
        ]);

        $this->assertFalse($preference->is_active);
        $this->assertNotNull($preference->archived_at);
    }

    public function test_create_rejects_a_malformed_country_code(): void
    {
        $actor = User::factory()->create();

        foreach (['b', 'BEL', '12', 'B3'] as $invalid) {
            try {
                $this->service()->create($actor, [
                    'scope' => CommercialPreferenceScope::Global->value,
                    'declared_value' => $invalid,
                    'disposition' => CommercialPreferenceDisposition::Preferred->value,
                ]);
                $this->fail("Expected ValidationException for '{$invalid}'.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('declared_value', $exception->errors());
            }
        }

        $this->assertSame(0, CommercialPreference::count());
    }

    public function test_create_rejects_a_duplicate_active_declaration(): void
    {
        $actor = User::factory()->create();
        $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'DE',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'de',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
        ]);
    }

    public function test_create_rejects_a_duplicate_declaration_even_when_archived(): void
    {
        $actor = User::factory()->create();
        $archived = $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'FR',
            'disposition' => CommercialPreferenceDisposition::Excluded->value,
            'is_active' => false,
        ]);
        $this->assertFalse($archived->is_active);

        $this->expectException(ValidationException::class);

        $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'FR',
            'disposition' => CommercialPreferenceDisposition::Excluded->value,
        ]);
    }

    public function test_update_changes_only_updated_by(): void
    {
        $creator = User::factory()->create();
        $editor = User::factory()->create();
        $preference = $this->service()->create($creator, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'ES',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
        ]);

        $updated = $this->service()->update($preference, $editor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'ES',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
            'is_active' => true,
        ]);

        $this->assertSame($creator->id, $updated->created_by_user_id_snapshot);
        $this->assertSame($editor->id, $updated->updated_by_user_id_snapshot);
        $this->assertTrue($updated->is_active);
        $this->assertNull($updated->archived_at);
    }

    public function test_archive_and_activate_round_trip_the_same_row(): void
    {
        $actor = User::factory()->create();
        $preference = $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'AT',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
            'is_active' => true,
        ]);
        $originalId = $preference->id;

        $archived = $this->service()->archive($preference, $actor);
        $this->assertSame($originalId, $archived->id);
        $this->assertFalse($archived->is_active);
        $this->assertNotNull($archived->archived_at);

        $reactivated = $this->service()->activate($archived, $actor);
        $this->assertSame($originalId, $reactivated->id);
        $this->assertTrue($reactivated->is_active);
        $this->assertNull($reactivated->archived_at);
        $this->assertSame(1, CommercialPreference::count());
    }

    public function test_a_non_be_nl_de_eu_country_is_accepted(): void
    {
        $actor = User::factory()->create();

        $preference = $this->service()->create($actor, [
            'scope' => CommercialPreferenceScope::Global->value,
            'declared_value' => 'LU',
            'disposition' => CommercialPreferenceDisposition::Preferred->value,
        ]);

        $this->assertSame('LU', $preference->declared_value);
    }
}
