<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\CommercialPreferenceScope;
use Modules\Opportunities\Enums\CommercialPreferenceValueType;
use Modules\Opportunities\Filament\Resources\CommercialPreferenceResource;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\CreateCommercialPreference;
use Modules\Opportunities\Filament\Resources\CommercialPreferences\Pages\EditCommercialPreference;
use Modules\Opportunities\Models\CommercialPreference;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-415 Work Unit 2 — CommercialPreferenceResource is the module's
 * second Filament surface. RBAC matches OpportunityResource; unlike it,
 * this resource offers real Create/Edit (CommercialPreference is mutable
 * config, not append-only history) but never a delete action.
 */
class CommercialPreferenceResourceTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_super_admin_and_admin_can_access(): void
    {
        foreach (['super_admin', 'admin'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->assertTrue(CommercialPreferenceResource::canAccess(), "{$role} should be able to access CommercialPreferenceResource.");
        }
    }

    public function test_other_internal_roles_and_anonymous_users_are_denied(): void
    {
        foreach (['viewer', 'financial_manager', 'hr_manager', 'project_manager', 'technician', 'client'] as $role) {
            $this->actingAs($this->userWithRole($role));

            $this->assertFalse(CommercialPreferenceResource::canAccess(), "{$role} should NOT be able to access CommercialPreferenceResource.");
        }

        auth()->logout();
        $this->assertFalse(CommercialPreferenceResource::canAccess());
    }

    public function test_the_resource_offers_no_delete_action(): void
    {
        $this->assertFalse(CommercialPreferenceResource::canDelete(CommercialPreference::factory()->make()));
        $this->assertFalse(CommercialPreferenceResource::canDeleteAny());
    }

    public function test_creating_with_an_invalid_country_shows_a_field_error(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        Livewire::test(CreateCommercialPreference::class)
            ->fillForm([
                'scope' => CommercialPreferenceScope::Global->value,
                'declared_value' => 'BEL',
                'disposition' => CommercialPreferenceDisposition::Preferred->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['declared_value']);

        $this->assertSame(0, CommercialPreference::count());
    }

    public function test_creating_with_a_valid_country_persists_one_row_with_fixed_dimension(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin);

        Livewire::test(CreateCommercialPreference::class)
            ->fillForm([
                'scope' => CommercialPreferenceScope::Global->value,
                'declared_value' => 'be',
                'disposition' => CommercialPreferenceDisposition::Preferred->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, CommercialPreference::count());
        $preference = CommercialPreference::first();
        $this->assertSame(CommercialPreferenceDimension::GeographyCountry, $preference->dimension);
        $this->assertSame(CommercialPreferenceValueType::IsoCountryCode, $preference->value_type);
        $this->assertSame('BE', $preference->declared_value);
        $this->assertFalse($preference->is_active);
        $this->assertSame($admin->id, $preference->created_by_user_id);
        $this->assertSame($admin->id, $preference->updated_by_user_id);
    }

    public function test_editing_the_active_toggle_round_trips_archived_at(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin);
        $preference = CommercialPreference::factory()->create([
            'is_active' => false,
            'archived_at' => now(),
        ]);

        Livewire::test(EditCommercialPreference::class, ['record' => $preference->getKey()])
            ->fillForm([
                'scope' => $preference->scope->value,
                'declared_value' => $preference->declared_value,
                'disposition' => $preference->disposition->value,
                'is_active' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $preference->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertNull($fresh->archived_at);
        $this->assertSame($admin->id, $fresh->updated_by_user_id);
    }

    public function test_declaring_a_duplicate_shows_a_field_error(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        CommercialPreference::factory()->create([
            'scope' => CommercialPreferenceScope::Global,
            'declared_value' => 'FR',
            'disposition' => CommercialPreferenceDisposition::Excluded,
            'is_active' => true,
        ]);

        Livewire::test(CreateCommercialPreference::class)
            ->fillForm([
                'scope' => CommercialPreferenceScope::Global->value,
                'declared_value' => 'fr',
                'disposition' => CommercialPreferenceDisposition::Excluded->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['declared_value']);

        $this->assertSame(1, CommercialPreference::count());
    }
}
