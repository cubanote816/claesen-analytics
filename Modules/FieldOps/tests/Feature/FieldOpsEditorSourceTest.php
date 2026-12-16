<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\LuminaireSubgroup;
use Modules\FieldOps\Models\LuminaireType;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// CLA-813 (B1c): a position taken in the field app must be recorded as 'frontend'
// even though that app signs in through /api/v1/auth/login/sport (cookie session,
// no Bearer token). The origin is derived from a server-side session marker set by
// that login — never from the X-FieldOps-Editor header.
class FieldOpsEditorSourceTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'fieldops.client_app';

    private LuminaireFrame $frame;

    private LuminaireSubgroup $subgroup;

    private LuminaireType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        foreach (['client', 'technician', 'project_manager', 'admin', 'super_admin', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->subgroup = LuminaireSubgroup::factory()->create();
        $this->type = LuminaireType::factory()->create(['luminaire_subgroup_id' => $this->subgroup->id]);
        $this->frame = LuminaireFrame::factory()->create();
    }

    private function fieldUser(string $role = 'technician'): User
    {
        $user = UserFactory::new()->create([
            'password' => 'Secret1234!',
            'password_set_at' => now()->subDay(),
            'is_active' => true,
        ]);
        $user->assignRole($role);
        $user->givePermissionTo([
            Permission::findOrCreate('fieldops.view-all-clients', 'web'),
            Permission::findOrCreate('fieldops.create', 'web'),
            Permission::findOrCreate('fieldops.update', 'web'),
        ]);

        return $user;
    }

    private function luminaire(): Luminaire
    {
        return Luminaire::factory()->create([
            'luminaire_frame_id' => $this->frame->id,
            'luminaire_type_id' => $this->type->id,
            'luminaire_subgroup_id' => $this->subgroup->id,
            'frame_x' => 0.2,
            'frame_y' => 0.3,
            'position_version' => 3,
        ]);
    }

    private function loginSport(User $user): TestResponse
    {
        return $this->postJson('/api/v1/auth/login/sport', [
            'email' => $user->email,
            'password' => 'Secret1234!',
        ])->assertOk();
    }

    /** Referer in Sanctum's stateful list, so the API request carries the session. */
    private function stateful(): static
    {
        return $this->withHeader('Referer', 'http://localhost');
    }

    public function test_position_taken_after_a_real_sport_login_is_recorded_as_frontend(): void
    {
        $user = $this->fieldUser();
        $luminaire = $this->luminaire();

        $login = $this->loginSport($user);
        $this->assertSame(['source' => 'sport', 'user_id' => $user->id], session()->get(self::MARKER));

        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        $this->stateful()
            ->withUnencryptedCookie(config('session.cookie'), $cookie->getValue())
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'frontend');

        $fresh = $luminaire->fresh();
        $this->assertSame('frontend', $fresh->position_source);
        $this->assertNotNull($fresh->position_verified_at);
        $this->assertSame($user->id, (int) $fresh->position_verified_by_user_id);
    }

    public function test_session_without_the_marker_is_recorded_as_backoffice(): void
    {
        $user = $this->fieldUser();
        $luminaire = $this->luminaire();

        $this->actingAs($user)->stateful()
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'backoffice');

        $fresh = $luminaire->fresh();
        $this->assertNull($fresh->position_verified_at);
    }

    public function test_marker_for_a_different_user_is_ignored(): void
    {
        $user = $this->fieldUser();
        $other = $this->fieldUser();
        $luminaire = $this->luminaire();

        $this->actingAs($user)->stateful()
            ->withSession([self::MARKER => ['source' => 'sport', 'user_id' => $other->id]])
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'backoffice');

        $this->assertNull($luminaire->fresh()->position_verified_at);
    }

    public function test_marker_is_honoured_when_it_matches_the_authenticated_user(): void
    {
        $user = $this->fieldUser();
        $luminaire = $this->luminaire();

        $this->actingAs($user)->stateful()
            ->withSession([self::MARKER => ['source' => 'sport', 'user_id' => $user->id]])
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'frontend');

        $this->assertNotNull($luminaire->fresh()->position_verified_at);
    }

    public function test_editor_header_is_still_ignored_even_with_a_marker_for_someone_else(): void
    {
        $user = $this->fieldUser();
        $other = $this->fieldUser();
        $luminaire = $this->luminaire();

        $this->actingAs($user)->stateful()
            ->withSession([self::MARKER => ['source' => 'sport', 'user_id' => $other->id]])
            ->withHeader('X-FieldOps-Editor', 'frontend')
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'backoffice');
    }

    public function test_backoffice_editor_routes_always_record_backoffice_even_with_a_marker(): void
    {
        $user = $this->fieldUser('admin');
        $luminaire = $this->luminaire();
        $marker = [self::MARKER => ['source' => 'sport', 'user_id' => $user->id]];

        $this->actingAs($user)->withSession($marker)
            ->patchJson(route('fieldops.luminaire-frame-editor.luminaires.update', $luminaire), [
                'frame_x' => 0.42,
                'frame_y' => 0.63,
            ])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'backoffice');

        $this->assertNull($luminaire->fresh()->position_verified_at);

        $created = $this->actingAs($user)->withSession($marker)
            ->postJson(route('fieldops.luminaire-frame-editor.luminaires.store'), [
                'luminaire_frame_id' => $this->frame->id,
                'luminaire_type_id' => $this->type->id,
                'luminaire_subgroup_id' => $this->subgroup->id,
                'serial_number' => 'SN-EDITOR-SRC-001',
                'frame_x' => 0.5,
                'frame_y' => 0.5,
            ])
            ->assertCreated();

        $this->assertSame('backoffice', $created->json('data.position_source'));
    }

    public function test_logout_removes_the_marker(): void
    {
        $user = $this->fieldUser();
        $this->loginSport($user);
        $this->assertNotNull(session()->get(self::MARKER));

        $this->actingAs($user)->stateful()
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertNull(session()->get(self::MARKER));
    }

    /** Run $callback inside a request whose session carries the Sport marker. */
    private function withMarkedRequest(User $user, callable $callback): void
    {
        $session = app('session.store');
        $session->put(self::MARKER, ['source' => 'sport', 'user_id' => $user->id]);

        $request = Request::create('/admin/login', 'POST');
        $request->setLaravelSession($session);
        app()->instance('request', $request);

        $callback();
    }

    public function test_a_login_event_outside_auth_controller_clears_the_marker(): void
    {
        // Filament panel login and the Microsoft callback go through
        // Auth::guard('web')->login(), which fires the Login event.
        $user = $this->fieldUser();

        $this->withMarkedRequest($user, function () use ($user): void {
            $this->assertNotNull(session()->get(self::MARKER));

            Auth::guard('web')->login($user);

            $this->assertNull(session()->get(self::MARKER));
        });
    }

    public function test_a_logout_event_clears_the_marker(): void
    {
        $user = $this->fieldUser();

        $this->withMarkedRequest($user, function () use ($user): void {
            event(new Logout('web', $user));

            $this->assertNull(session()->get(self::MARKER));
        });
    }

    public function test_token_login_clears_an_existing_sport_marker(): void
    {
        $user = $this->fieldUser();

        // The token login only sees the session on a stateful (cookie) request.
        $this->stateful()
            ->withSession([self::MARKER => ['source' => 'sport', 'user_id' => $user->id]])
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'Secret1234!',
            ])->assertOk();

        $this->assertNull(session()->get(self::MARKER));
    }

    public function test_a_sport_cookie_session_never_widens_scope_to_another_client(): void
    {
        $owner = FoClient::factory()->create();
        $other = FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $owner->id]);
        $terrain = Terrain::factory()->create(['complex_id' => $complex->id]);
        $structure = Structure::factory()->create();
        $structure->terrains()->attach($terrain);
        $this->frame->structures()->attach($structure);
        $luminaire = $this->luminaire();

        $user = $this->fieldUser();
        $user->revokePermissionTo('fieldops.view-all-clients');
        $user->fieldOpsClients()->attach($other->id, ['is_active' => true, 'can_view' => true, 'can_report' => true]);

        $login = $this->loginSport($user);
        $this->assertSame(['source' => 'sport', 'user_id' => $user->id], session()->get(self::MARKER));
        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        $this->stateful()
            ->withUnencryptedCookie(config('session.cookie'), $cookie->getValue())
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertForbidden();

        $fresh = $luminaire->fresh();
        $this->assertEquals(0.2, $fresh->frame_x);
        $this->assertEquals(0.3, $fresh->frame_y);
        $this->assertSame(3, (int) $fresh->position_version);
        $this->assertNull($fresh->position_verified_at);
    }

    public function test_client_portal_login_does_not_set_the_marker(): void
    {
        $client = $this->fieldUser('client');

        $this->postJson('/api/v1/auth/login/client-portal', [
            'email' => $client->email,
            'password' => 'Secret1234!',
        ])->assertOk();

        $this->assertNull(session()->get(self::MARKER));
    }

    public function test_another_login_clears_a_marker_left_in_the_session(): void
    {
        $client = $this->fieldUser('client');

        $this->withSession([self::MARKER => ['source' => 'sport', 'user_id' => 999999]])
            ->postJson('/api/v1/auth/login/client-portal', [
                'email' => $client->email,
                'password' => 'Secret1234!',
            ])->assertOk();

        $this->assertNull(session()->get(self::MARKER));
    }

    public function test_failed_sport_login_does_not_set_the_marker(): void
    {
        $client = $this->fieldUser('client');

        $this->postJson('/api/v1/auth/login/sport', [
            'email' => $client->email,
            'password' => 'Secret1234!',
        ])->assertStatus(422);

        $this->assertNull(session()->get(self::MARKER));
    }

    public function test_bearer_token_requests_are_still_frontend(): void
    {
        $user = $this->fieldUser();
        $luminaire = $this->luminaire();
        $token = $user->createToken('field')->plainTextToken;

        $this->withToken($token)
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63])
            ->assertOk()
            ->assertJsonPath('data.position_source', 'frontend');
    }

    // ---- CLA-824 (S26): the Microsoft OAuth callback for the LightAtlas origin ----

    private const LIGHTATLAS_URL = 'https://service.claesen-verlichting.be/';

    private function configureFrontends(): void
    {
        config([
            'fieldops.field_app_url' => self::LIGHTATLAS_URL,
            'fieldops.safety_app_url' => 'https://safety.claesen-verlichting.be',
            'fieldops.client_portal_url' => 'https://portal.claesen-verlichting.be',
            'core.frontend_redirect_urls' => [
                self::LIGHTATLAS_URL,
                'https://safety.claesen-verlichting.be',
                'https://portal.claesen-verlichting.be',
                'https://other-frontend.example',
            ],
        ]);
    }

    /** Runs the real callback (Socialite faked) and returns the response. */
    private function microsoftCallback(User $user, string $authSource, ?string $frontendUrl, array $session = []): TestResponse
    {
        $azureUser = (new SocialiteUser)->map([
            'id' => 'azure-oid-824',
            'name' => $user->name,
            'email' => $user->email,
        ]);
        $azureUser->token = 'fake-token';
        $azureUser->user = ['groups' => []];

        $provider = Mockery::mock();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($azureUser);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $session['auth_source'] = $authSource;
        if ($frontendUrl !== null) {
            $session['custom_redirect_url'] = $frontendUrl;
        }

        return $this->withSession($session)->get(route('auth.microsoft.callback'));
    }

    private function sessionCookieOf(TestResponse $response): string
    {
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        return $cookie->getValue();
    }

    private function patchPositionWithCookie(Luminaire $luminaire, string $cookieValue): TestResponse
    {
        return $this->stateful()
            ->withUnencryptedCookie(config('session.cookie'), $cookieValue)
            ->patchJson("/api/v1/fieldops/luminaires/{$luminaire->id}", ['frame_x' => 0.42, 'frame_y' => 0.63]);
    }

    /** @return array<string, array{0: string}> */
    public static function sportRoles(): array
    {
        return [
            'technician' => ['technician'],
            'project_manager' => ['project_manager'],
            'admin' => ['admin'],
        ];
    }

    #[DataProvider('sportRoles')]
    public function test_microsoft_callback_for_the_lightatlas_origin_marks_the_session_as_the_field_app(string $role): void
    {
        $this->configureFrontends();
        $user = $this->fieldUser($role);
        $luminaire = $this->luminaire();

        $response = $this->microsoftCallback($user, 'frontend', self::LIGHTATLAS_URL);

        $response->assertRedirect(self::LIGHTATLAS_URL);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['source' => 'sport', 'user_id' => $user->id], session()->get(self::MARKER));

        $this->patchPositionWithCookie($luminaire, $this->sessionCookieOf($response))
            ->assertOk()
            ->assertJsonPath('data.position_source', 'frontend');

        $fresh = $luminaire->fresh();
        $this->assertSame('frontend', $fresh->position_source);
        $this->assertNotNull($fresh->position_verified_at);
        $this->assertSame($user->id, (int) $fresh->position_verified_by_user_id);
    }

    /** @return array<string, array{0: string, 1: string, 2: ?string, 3: bool}> [auth_source, role, frontend url, may edit positions] */
    public static function nonSportDestinations(): array
    {
        return [
            'filament backoffice' => ['filament', 'admin', null, true],
            'client portal' => ['frontend', 'client', 'https://portal.claesen-verlichting.be/', false],
            'safety' => ['frontend', 'project_manager', 'https://safety.claesen-verlichting.be/', true],
            'unrecognised frontend origin' => ['frontend', 'technician', 'https://other-frontend.example/', true],
        ];
    }

    #[DataProvider('nonSportDestinations')]
    public function test_microsoft_callback_for_other_destinations_leaves_the_session_unmarked_and_clears_a_prior_marker(string $authSource, string $role, ?string $frontendUrl, bool $mayEditPositions): void
    {
        $this->configureFrontends();
        $user = $this->fieldUser($role);
        $luminaire = $this->luminaire();
        $stale = [self::MARKER => ['source' => 'sport', 'user_id' => $user->id]];

        $response = $this->microsoftCallback($user, $authSource, $frontendUrl, $stale);

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session()->get(self::MARKER));

        if (! $mayEditPositions) {
            return;
        }

        $this->patchPositionWithCookie($luminaire, $this->sessionCookieOf($response))
            ->assertOk()
            ->assertJsonPath('data.position_source', 'backoffice');

        $this->assertNull($luminaire->fresh()->position_verified_at);
    }

    public function test_microsoft_callback_for_the_lightatlas_origin_blocks_a_viewer_before_login(): void
    {
        $this->configureFrontends();
        $viewer = $this->fieldUser('viewer');

        $response = $this->microsoftCallback($viewer, 'frontend', self::LIGHTATLAS_URL);

        $response->assertRedirect('/login')->assertSessionHasErrors('microsoft');
        $this->assertGuest();
        $this->assertNull(session()->get(self::MARKER));
    }
}
