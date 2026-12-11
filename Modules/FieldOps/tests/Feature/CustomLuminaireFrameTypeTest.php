<?php

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\LuminaireFrameType;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomLuminaireFrameTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_requires_auth(): void
    {
        $this->postJson('/api/v1/fieldops/luminaire-frame-types/custom', [])->assertUnauthorized();
    }

    public function test_store_creates_custom_frame_type(): void
    {
        Storage::fake('public');
        // CLA-813 (B1f): the endpoint now requires fieldops.create.
        $user = $this->userWithRole(null, ['fieldops.create']);

        $response = $this->actingAs($user)
            ->post('/api/v1/fieldops/luminaire-frame-types/custom', [
                'name'  => 'Custom frame from photo',
                'photo' => UploadedFile::fake()->image('frame.jpg'),
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Custom frame from photo');

        $this->assertDatabaseHas('fo_luminaire_frame_types', [
            'name'                => 'Custom frame from photo',
            'created_by_user_id'  => $user->id,
        ]);

        // CLA-444 — must be a relative path (resolved client-side by
        // resolveApiAssetUrl), never an absolute URL baked from this
        // server's own APP_URL at write time.
        $image = $response->json('data.image');
        $this->assertNotNull($image);
        $this->assertStringStartsWith('/storage/', $image);
    }

    public function test_store_requires_name_and_photo(): void
    {
        // CLA-813 (B1f): authorization now runs before validation.
        $user = $this->userWithRole(null, ['fieldops.create']);

        $this->actingAs($user)
            ->postJson('/api/v1/fieldops/luminaire-frame-types/custom', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'photo']);
    }

    private function userWithRole(?string $role, array $permissions = []): User
    {
        $user = User::factory()->create();

        if ($role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user->assignRole($role);
        }

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user;
    }

    public function test_viewer_cannot_create_a_custom_frame_type(): void
    {
        Storage::fake('public');
        $viewer = $this->userWithRole('viewer', ['fieldops.view-all-clients']);
        $before = LuminaireFrameType::count();

        $this->actingAs($viewer)
            ->post('/api/v1/fieldops/luminaire-frame-types/custom', [
                'name' => 'Viewer frame',
                'photo' => UploadedFile::fake()->image('frame.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertSame($before, LuminaireFrameType::count());
        $this->assertDatabaseMissing('fo_luminaire_frame_types', ['name' => 'Viewer frame']);
        $this->assertSame([], Storage::disk('public')->allFiles('luminaire-frame-types'));
    }

    public function test_technician_with_create_permission_can_create_a_custom_frame_type(): void
    {
        Storage::fake('public');
        $technician = $this->userWithRole('technician', ['fieldops.create']);

        $this->actingAs($technician)
            ->post('/api/v1/fieldops/luminaire-frame-types/custom', [
                'name' => 'Technician frame',
                'photo' => UploadedFile::fake()->image('frame.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Technician frame');

        $this->assertDatabaseHas('fo_luminaire_frame_types', [
            'name' => 'Technician frame',
            'created_by_user_id' => $technician->id,
        ]);
    }

    public function test_project_manager_and_admin_with_create_permission_get_201(): void
    {
        Storage::fake('public');

        foreach (['project_manager', 'admin'] as $role) {
            $user = $this->userWithRole($role, ['fieldops.create']);

            $this->actingAs($user)
                ->post('/api/v1/fieldops/luminaire-frame-types/custom', [
                    'name' => "Frame by {$role}",
                    'photo' => UploadedFile::fake()->image('frame.jpg'),
                ], ['Accept' => 'application/json'])
                ->assertCreated()
                ->assertJsonPath('data.name', "Frame by {$role}");

            $this->assertDatabaseHas('fo_luminaire_frame_types', [
                'name' => "Frame by {$role}",
                'created_by_user_id' => $user->id,
            ]);
        }
    }

    public function test_roles_without_create_permission_get_403_and_nothing_is_created(): void
    {
        Storage::fake('public');
        $before = LuminaireFrameType::count();

        foreach (['financial_manager', 'hr_manager', 'client'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)
                ->post('/api/v1/fieldops/luminaire-frame-types/custom', [
                    'name' => "Frame by {$role}",
                    'photo' => UploadedFile::fake()->image('frame.jpg'),
                ], ['Accept' => 'application/json'])
                ->assertForbidden();

            $this->assertDatabaseMissing('fo_luminaire_frame_types', ['name' => "Frame by {$role}"]);
        }

        $this->assertSame($before, LuminaireFrameType::count());
        $this->assertSame([], Storage::disk('public')->allFiles('luminaire-frame-types'));
    }

    public function test_missing_name_is_422_for_an_authorized_user(): void
    {
        Storage::fake('public');
        $technician = $this->userWithRole('technician', ['fieldops.create']);

        $this->actingAs($technician)
            ->postJson('/api/v1/fieldops/luminaire-frame-types/custom', [
                'photo' => UploadedFile::fake()->image('frame.jpg'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name')
            ->assertJsonMissingValidationErrors('photo');
    }

    public function test_viewer_gets_403_before_validation_on_an_empty_payload(): void
    {
        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)
            ->postJson('/api/v1/fieldops/luminaire-frame-types/custom', [])
            ->assertForbidden();
    }

    public function test_unauthenticated_custom_frame_type_is_401(): void
    {
        $this->postJson('/api/v1/fieldops/luminaire-frame-types/custom', ['name' => 'Unauthenticated'])->assertUnauthorized();
    }
}
