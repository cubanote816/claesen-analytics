<?php

declare(strict_types=1);

namespace Modules\Safety\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-887: the Safety profile endpoint moved from GET /api/v1/me (now Core's
 * alone) to GET /api/v1/safety/me, behind the same organization gate, and
 * reports the effective permissions instead of a hardcoded [].
 */
class SafetyMeEndpointTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private const PERMISSIONS = ['fieldops.create', 'fieldops.update', 'fieldops.media', 'fieldops.ai'];

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'technician', 'guard_name' => 'web']);

        foreach (self::PERMISSIONS as $name) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
    }

    private function technician(array $overrides = []): User
    {
        $user = UserFactory::new()->create(array_merge(['is_active' => true], $overrides));
        $user->assignRole('technician');

        return $user;
    }

    public function test_a_claesen_user_gets_the_effective_permissions(): void
    {
        $user = $this->technician();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/safety/me');

        $response->assertOk();

        $permissions = $response->json('permissions');
        sort($permissions);
        $expected = self::PERMISSIONS;
        sort($expected);
        $this->assertSame($expected, $permissions);

        $response->assertExactJsonStructure(['id', 'name', 'email', 'roles', 'permissions'])
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('name', $user->name)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('roles', ['technician']);
    }

    public function test_a_user_of_another_organization_is_forbidden(): void
    {
        $organization = Organization::factory()->create(['slug' => 'fixture-non-claesen-org']);
        $user = $this->technician(['organization_id' => $organization->id]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/safety/me')->assertForbidden();
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/safety/me')->assertUnauthorized();
    }
}
