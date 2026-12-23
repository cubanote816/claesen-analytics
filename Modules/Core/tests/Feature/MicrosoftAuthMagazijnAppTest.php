<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Core\Services\Auth\MagazijnAppOrigin;
use Modules\Core\Tests\Support\InteractsWithOrganizationFixtures;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * KNX-79 (S2, S3): the Magazijn app (Vite :5176 / MAGAZIJN_APP_URL) logs Electro Bertels
 * users in through the API Microsoft flow. A non-Claesen user passes the callback only
 * when the validated redirect origin is the Magazijn app AND they can open the bertels
 * panel; the client-supplied app_source never decides.
 */
final class MicrosoftAuthMagazijnAppTest extends TestCase
{
    use InteractsWithOrganizationFixtures;
    use RefreshDatabase;

    private const DENIED = 'Toegang Geweigerd: Uw Microsoft-account (%s) is niet geautoriseerd voor deze applicatie. Neem contact op met de beheerder.';

    private Organization $bertels;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        config([
            'services.azure.public_redirect' => null,
            'services.azure.redirect' => 'http://localhost:8000/auth/microsoft/callback',
        ]);

        foreach (['super_admin', 'admin', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->bertels = $this->bertelsFixtureOrganization(['slug' => 'electro-bertels', 'name' => 'Electro Bertels']);
        $this->bertelsFixtureSite($this->bertels, ['key' => 'electro-bertels']);
    }

    public function test_local_magazijn_origin_is_allowlisted_and_sanctum_stateful(): void
    {
        $this->assertContains('http://localhost:5176/', config('core.frontend_redirect_urls'));
        $this->assertContains('localhost:5176', config('sanctum.stateful'));
        $this->assertContains('localhost:5173', config('sanctum.stateful'));
        $this->assertContains('localhost:5186', config('sanctum.stateful'));
    }

    public function test_magazijn_origin_matcher_only_accepts_configured_origins(): void
    {
        config(['core.magazijn_app_urls' => ['http://localhost:5176/', 'https://magazijn.claesen-verlichting.be/']]);
        $origin = app(MagazijnAppOrigin::class);

        $this->assertTrue($origin->matches('http://localhost:5176/orders'));
        $this->assertTrue($origin->matches('https://magazijn.claesen-verlichting.be/'));
        $this->assertFalse($origin->matches('http://localhost:5173/'));
        $this->assertFalse($origin->matches('https://evil.example/'));
        $this->assertFalse($origin->matches(null));
        $this->assertFalse($origin->matches(''));
    }

    public function test_magazijn_origin_matcher_fails_closed_without_configuration(): void
    {
        config(['core.magazijn_app_urls' => []]);

        $this->assertFalse(app(MagazijnAppOrigin::class)->matches('http://localhost:5176/'));
    }

    // (a)
    public function test_a_bertels_user_with_panel_access_signs_in_from_the_magazijn_origin(): void
    {
        $user = $this->account($this->bertels, 'admin');

        $response = $this->signIn($user, 'http://localhost:5176/', 'Electro-Bertels-Magazijn');

        $response->assertRedirect('http://localhost:5176/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('azure-oid-1', $user->fresh()->microsoft_id);
    }

    // KNX-84 S5: a warehouse worker (panel-less) still signs in to the Magazijn app only.
    public function test_a_warehouse_worker_signs_in_from_the_magazijn_origin(): void
    {
        Role::firstOrCreate(['name' => 'warehouse_worker', 'guard_name' => 'web']);
        $user = $this->account($this->bertels, 'warehouse_worker');

        $this->signIn($user, 'http://localhost:5176/', 'Electro-Bertels-Magazijn')->assertRedirect('http://localhost:5176/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_warehouse_worker_is_still_rejected_from_a_claesen_frontend(): void
    {
        Role::firstOrCreate(['name' => 'warehouse_worker', 'guard_name' => 'web']);
        $user = $this->account($this->bertels, 'warehouse_worker');

        $this->assertRejected($this->signIn($user, 'http://localhost:5173/', 'Electro-Bertels-Magazijn'), $user);
    }

    // (b)
    public function test_the_same_bertels_user_is_still_rejected_from_a_claesen_frontend(): void
    {
        $user = $this->account($this->bertels, 'admin');

        $response = $this->signIn($user, 'http://localhost:5173/', 'Electro-Bertels-Magazijn');

        $this->assertRejected($response, $user);
    }

    // (c)
    public function test_a_bertels_user_without_panel_access_is_rejected_from_the_magazijn_origin(): void
    {
        $inactive = $this->account($this->bertels, 'admin', ['is_active' => false]);
        $this->assertRejectedOrDeactivated($this->signIn($inactive, 'http://localhost:5176/', 'Electro-Bertels-Magazijn'), $inactive);
    }

    public function test_a_user_of_another_organization_is_rejected_from_the_magazijn_origin(): void
    {
        $other = $this->account($this->bertelsFixtureOrganization(), 'admin');

        $response = $this->signIn($other, 'http://localhost:5176/', 'Electro-Bertels-Magazijn');

        $this->assertRejected($response, $other);
    }

    // (d)
    public function test_a_forged_app_source_on_a_non_magazijn_origin_does_not_grant_access(): void
    {
        $user = $this->account($this->bertels, 'admin');

        foreach (['http://localhost:5174/', 'https://service.claesen-verlichting.be/'] as $origin) {
            $this->assertRejected($this->signIn($user, $origin, 'Electro-Bertels-Magazijn'), $user);
        }
    }

    public function test_the_magazijn_origin_without_the_app_source_label_still_signs_in(): void
    {
        $user = $this->account($this->bertels, 'admin');

        $this->signIn($user, 'http://localhost:5176/', null)->assertRedirect('http://localhost:5176/');
        $this->assertAuthenticatedAs($user);
    }

    // (e)
    public function test_a_configured_production_origin_is_accepted_and_unknown_origins_fall_back(): void
    {
        config([
            'core.magazijn_app_urls' => ['http://localhost:5176/', 'https://magazijn.claesen-verlichting.be/'],
            'core.frontend_redirect_urls' => [
                'https://service.claesen-verlichting.be/',
                'http://localhost:5176/',
                'https://magazijn.claesen-verlichting.be/',
            ],
        ]);
        $user = $this->account($this->bertels, 'admin');

        $this->signIn($user, 'https://magazijn.claesen-verlichting.be/orders', 'Electro-Bertels-Magazijn')
            ->assertRedirect('https://magazijn.claesen-verlichting.be/');
        $this->assertAuthenticatedAs($user);
    }

    // KNX-80: production runs the app on a non-claesen domain behind its own proxy. Starting the
    // login on that origin must send Microsoft back through the same host (so state and session
    // stay together) and keep the session cookie bound to that host.
    public function test_a_non_claesen_app_domain_gets_its_own_callback_and_a_host_only_cookie(): void
    {
        $origin = 'https://magazijn-bertels.neluvora.com/';
        config([
            'core.magazijn_app_urls' => ['http://localhost:5176/', $origin],
            'core.frontend_redirect_urls' => ['https://service.claesen-verlichting.be/', 'http://localhost:5176/', $origin],
            'services.azure.client_id' => 'test-client-id',
            'services.azure.tenant' => 'test-tenant-id',
        ]);

        $response = $this->withHeaders(['Origin' => rtrim($origin, '/'), 'Referer' => $origin])
            ->get('/api/v1/auth/microsoft/redirect?custom_redirect_url='.urlencode($origin).'&app_source=Electro-Bertels-Magazijn');

        $response->assertStatus(302);
        $this->assertStringContainsString(
            urlencode('https://magazijn-bertels.neluvora.com/api/v1/auth/microsoft/callback'),
            (string) $response->headers->get('Location'),
        );
        $session = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($session, 'the redirect starts a session on the app host');
        $this->assertNull($session->getDomain(), 'host-only: never shared with .claesen-verlichting.be');

        $user = $this->account($this->bertels, 'admin');
        $this->signIn($user, $origin, 'Electro-Bertels-Magazijn')->assertRedirect($origin);
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_unknown_origin_falls_back_and_does_not_open_the_magazijn_gate(): void
    {
        config(['core.magazijn_app_urls' => ['http://localhost:5176/', 'https://magazijn.claesen-verlichting.be/']]);
        $user = $this->account($this->bertels, 'admin');

        // Unknown origin → no custom redirect → fallback (Claesen) → Bertels user rejected as today.
        $this->assertRejected($this->signIn($user, 'https://evil.example/', 'Electro-Bertels-Magazijn'), $user);
    }

    public function test_an_unset_production_origin_adds_nothing(): void
    {
        $this->assertNotContains('', config('core.magazijn_app_urls', []));
    }

    // (f)
    public function test_a_claesen_user_from_the_magazijn_origin_behaves_as_before(): void
    {
        $user = $this->account(null, 'admin', ['organization_id' => Organization::claesenId()]);

        $response = $this->signIn($user, 'http://localhost:5176/', 'Electro-Bertels-Magazijn');

        $response->assertRedirect('http://localhost:5176/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_claesen_user_from_a_claesen_origin_still_signs_in(): void
    {
        $user = $this->account(null, 'admin', ['organization_id' => Organization::claesenId()]);

        $this->signIn($user, 'http://localhost:5173/', null)->assertRedirect('http://localhost:5173/');
        $this->assertAuthenticatedAs($user);
    }

    // ---------------------------------------------------------- helpers

    private function account(?Organization $organization, string $role, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'organization_id' => $organization?->id,
            'is_active' => true,
            'password' => null,
            'password_set_at' => null,
            'microsoft_id' => null,
            'has_email_authentication' => false,
        ], $attributes));
        $user->assignRole($role);

        return $user->refresh();
    }

    /** Runs the public redirect route, then the callback with the session the redirect produced. */
    private function signIn(User $user, string $customRedirectUrl, ?string $appSource): TestResponse
    {
        $azureUser = (new SocialiteUser)->map(['id' => 'azure-oid-1', 'name' => $user->name, 'email' => $user->email]);
        $azureUser->token = 'fake-token';
        $azureUser->user = ['groups' => []];

        $provider = Mockery::mock();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('scopes')->andReturnSelf();
        $provider->shouldReceive('redirect')->andReturn(redirect('https://login.example.test/authorize'));
        $provider->shouldReceive('user')->andReturn($azureUser);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $query = ['custom_redirect_url' => $customRedirectUrl] + ($appSource !== null ? ['app_source' => $appSource] : []);
        $this->get('/api/v1/auth/microsoft/redirect?'.http_build_query($query))
            ->assertRedirect('https://login.example.test/authorize');

        $session = array_filter([
            'auth_source' => session('auth_source'),
            'custom_redirect_url' => session('custom_redirect_url'),
            'oauth_redirect_uri' => session('oauth_redirect_uri'),
        ]);

        return $this->withSession($session)->get('/api/v1/auth/microsoft/callback');
    }

    private function assertRejected(TestResponse $response, User $user): void
    {
        $response->assertRedirect('/login');
        $this->assertSame(sprintf(self::DENIED, $user->email), session('errors')->first('microsoft'));
        $this->assertGuest();
        $fresh = $user->fresh();
        $this->assertNull($fresh->microsoft_id);
        $this->assertNull($fresh->azure_token);
    }

    private function assertRejectedOrDeactivated(TestResponse $response, User $user): void
    {
        $response->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($user->fresh()->microsoft_id);
    }
}
