<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-887: GET /api/v1/me answers with the user's effective permissions.
 *
 * Two routes used to register that URI and the Safety one (hardcoded
 * `permissions: []`) won over Core's ProfileController. /me now lives only in
 * Core; Safety answers on /api/v1/safety/me (SafetyMeEndpointTest).
 */
class MeEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secret1234!';

    private const SPA_ORIGIN = 'http://localhost:5186';

    /** @var list<string> */
    private const FIELDOPS_PERMISSIONS = ['fieldops.create', 'fieldops.update', 'fieldops.media', 'fieldops.ai'];

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'technician', 'guard_name' => 'web']);

        foreach (self::FIELDOPS_PERMISSIONS as $name) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
    }

    private function technician(array $overrides = []): User
    {
        $user = UserFactory::new()->create(array_merge([
            'password' => self::PASSWORD,
            'password_set_at' => now()->subDay(),
            'microsoft_id' => null,
            'is_active' => true,
        ], $overrides));
        $user->assignRole('technician');

        return $user;
    }

    /** @return list<string> */
    private function sorted(array $names): array
    {
        sort($names);

        return array_values($names);
    }

    public function test_me_returns_the_effective_permissions_for_a_sanctum_token(): void
    {
        $user = $this->technician();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/me');

        $response->assertOk();
        $this->assertSame(
            $this->sorted(self::FIELDOPS_PERMISSIONS),
            $this->sorted($response->json('permissions')),
        );
        $response->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('auth_provider', 'local')
            ->assertJsonPath('roles', ['technician']);
    }

    public function test_me_returns_the_effective_permissions_through_the_spa_cookie_flow_from_lightatlas(): void
    {
        config(['sanctum.stateful' => ['localhost:5186']]);

        $user = $this->technician();
        $spa = ['Origin' => self::SPA_ORIGIN, 'Referer' => self::SPA_ORIGIN.'/'];
        $sessionCookie = (string) config('session.cookie');

        // 1. GET /sanctum/csrf-cookie — the SPA receives the XSRF-TOKEN and a session cookie.
        $csrf = $this->withHeaders($spa)->get('/sanctum/csrf-cookie');
        $csrf->assertNoContent();
        $xsrfToken = $csrf->getCookie('XSRF-TOKEN', false)->getValue();
        $sessionId = $csrf->getCookie($sessionCookie)->getValue();

        // 2. POST /api/v1/auth/login/sport with the X-XSRF-TOKEN header and the session cookie.
        $login = $this->withHeaders($spa + ['X-XSRF-TOKEN' => $xsrfToken])
            ->withCookie($sessionCookie, $sessionId)
            ->postJson('/api/v1/auth/login/sport', ['email' => $user->email, 'password' => self::PASSWORD]);
        $login->assertOk()->assertJsonPath('user.id', $user->id);
        $sessionId = $login->getCookie($sessionCookie)->getValue();

        // 3. GET /api/v1/me carrying only the session cookie, as a fresh browser request would.
        $this->app['auth']->forgetGuards();

        $response = $this->withHeaders($spa)
            ->withCookie($sessionCookie, $sessionId)
            ->getJson('/api/v1/me');

        $response->assertOk();
        $this->assertSame(
            $this->sorted(self::FIELDOPS_PERMISSIONS),
            $this->sorted($response->json('permissions')),
        );
        $response->assertJsonPath('id', $user->id)
            ->assertJsonPath('auth_provider', 'local');
    }

    public function test_me_is_forbidden_while_the_password_setup_is_pending(): void
    {
        $user = $this->technician(['password' => null, 'password_set_at' => null, 'microsoft_id' => null]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'Account setup required. Complete password activation first.');
    }

    /**
     * /me only returns the caller's own profile, so it carries no organization
     * gate (like the other Core account routes); the old Safety route had
     * organization:claesen. Pins that a user of another organization reads
     * their own profile.
     */
    public function test_me_answers_users_of_another_organization_with_their_own_profile(): void
    {
        $organization = Organization::factory()->create(['slug' => 'fixture-non-claesen-org']);
        $user = $this->technician(['organization_id' => $organization->id]);

        $this->withToken($user->createToken('test')->plainTextToken)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }
}
