<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Mockery;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\Core\Filament\Pages\AccessAnalyticsPage;
use Modules\Core\Filament\Pages\Auth\Login;
use Modules\Core\Filament\Resources\Users\Pages\ListUsers;
use Modules\Core\Models\AccessEvent;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Core\Notifications\VerifyEmailAuthenticationWithBrand;
use Modules\Core\Services\AccessAnalyticsService;
use Modules\Knx\Database\Seeders\KnxDemoSeeder;
use Modules\Knx\Tests\Concerns\PinsKnxDemoClock;
use Modules\Magazijn\Services\GuestMode;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-888: the backoffice names the app a user signed in from. Every login stores the app KEY
 * (`lightatlas`, `sport`, `safety`, ...) instead of a raw client string or the generic "frontend",
 * and the logins that recorded nothing before (Safety password login, KNX Kantoor/Veld, Magazijn
 * guest, panel password logins) now record one.
 */
final class LoginAppOriginTest extends TestCase
{
    use PinsKnxDemoClock;
    use RefreshDatabase;

    private const PASSWORD = 'Secret1234!';

    private const LIGHTATLAS_URL = 'https://service.claesen-verlichting.be/';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        app()->setLocale('en');
        $this->withoutVite();

        foreach (['super_admin', 'admin', 'technician', 'project_manager', 'client', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function activeUser(string $role, array $overrides = []): User
    {
        $user = UserFactory::new()->create(array_merge([
            'password' => self::PASSWORD,
            'password_set_at' => now()->subDay(),
            'is_active' => true,
        ], $overrides));
        $user->assignRole($role);

        return $user;
    }

    /** The one login event of a user, as ['app_source', 'auth_channel']. */
    private function loginOf(User $user): array
    {
        $events = AccessEvent::query()
            ->where('user_id', $user->id)
            ->where('event_type', AccessEvent::EVENT_LOGIN)
            ->get();

        $this->assertCount(1, $events, 'exactly one login event is recorded');

        return ['app_source' => $events->first()->app_source, 'auth_channel' => $events->first()->auth_channel];
    }

    // ---------------------------------------------------------------- Microsoft callback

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
            ],
        ]);
    }

    private function microsoftCallback(User $user, string $authSource, ?string $frontendUrl): TestResponse
    {
        $azureUser = (new SocialiteUser)->map(['id' => 'azure-oid-888', 'name' => $user->name, 'email' => $user->email]);
        $azureUser->token = 'fake-token';
        $azureUser->user = ['groups' => []];

        $provider = Mockery::mock();
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($azureUser);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);

        $session = ['auth_source' => $authSource];
        if ($frontendUrl !== null) {
            $session['custom_redirect_url'] = $frontendUrl;
        }

        return $this->withSession($session)->get(route('auth.microsoft.callback'));
    }

    public function test_microsoft_login_from_lightatlas_stores_lightatlas_not_frontend(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('technician');

        $this->microsoftCallback($user, 'LightAtlas', self::LIGHTATLAS_URL)->assertRedirect(self::LIGHTATLAS_URL);

        $this->assertSame(['app_source' => 'lightatlas', 'auth_channel' => 'azure_oauth_session'], $this->loginOf($user));
        $this->assertSame('lightatlas', $user->fresh()->last_login_app_source);
    }

    public function test_microsoft_login_from_the_lightatlas_origin_without_an_alias_is_still_lightatlas(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('technician');

        $this->microsoftCallback($user, 'frontend', self::LIGHTATLAS_URL)->assertRedirect(self::LIGHTATLAS_URL);

        $this->assertSame('lightatlas', $this->loginOf($user)['app_source']);
    }

    public function test_microsoft_login_with_the_sport_alias_stores_sport_although_it_shares_the_lightatlas_origin(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('technician');

        $this->microsoftCallback($user, 'Claesen-FieldOps', self::LIGHTATLAS_URL)->assertRedirect(self::LIGHTATLAS_URL);

        $this->assertSame('sport', $this->loginOf($user)['app_source']);
        $this->assertSame('sport', $user->fresh()->last_login_app_source);
    }

    public function test_microsoft_login_with_the_safety_alias_stores_safety(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('project_manager');

        $this->microsoftCallback($user, 'Claesen-Safety', 'https://safety.claesen-verlichting.be/')->assertRedirect();

        $this->assertSame('safety', $this->loginOf($user)['app_source']);
    }

    public function test_microsoft_login_for_the_client_portal_origin_stores_client_portal(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('client');

        $this->microsoftCallback($user, 'frontend', 'https://portal.claesen-verlichting.be/')->assertRedirect();

        $this->assertSame('client_portal', $this->loginOf($user)['app_source']);
    }

    public function test_microsoft_login_from_an_unrecognised_app_keeps_the_raw_value(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('technician');

        $this->microsoftCallback($user, 'Some-Other-App', null)->assertRedirect();

        $this->assertSame('Some-Other-App', $this->loginOf($user)['app_source']);
    }

    public function test_an_unknown_app_from_a_vetted_known_origin_is_resolved_by_origin(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('technician');

        $this->microsoftCallback($user, 'Some-Other-App', self::LIGHTATLAS_URL)->assertRedirect(self::LIGHTATLAS_URL);

        $this->assertSame('lightatlas', $this->loginOf($user)['app_source']);
    }

    public function test_a_client_without_alias_or_redirect_is_the_default_frontend_lightatlas(): void
    {
        $this->configureFrontends();
        $user = $this->activeUser('technician');

        $this->microsoftCallback($user, 'frontend', null)->assertRedirect(self::LIGHTATLAS_URL);

        $this->assertSame('lightatlas', $this->loginOf($user)['app_source']);
    }

    public function test_the_microsoft_backoffice_login_still_records_backoffice_exactly_once(): void
    {
        $user = $this->activeUser('super_admin');

        $this->microsoftCallback($user, 'filament', null);

        $this->assertSame(['app_source' => 'backoffice', 'auth_channel' => 'azure_oauth_session'], $this->loginOf($user));
    }

    // ---------------------------------------------------------------- token and cookie logins

    public function test_token_login_with_the_magazijn_alias_stores_magazijn(): void
    {
        $user = $this->activeUser('admin');

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'app_source' => 'Electro-Bertels-Magazijn',
        ])->assertOk();

        $this->assertSame(['app_source' => 'magazijn', 'auth_channel' => 'sanctum_token'], $this->loginOf($user));
        $this->assertSame('magazijn', $user->fresh()->last_login_app_source);
    }

    public function test_token_login_maps_the_device_name_alias_and_keeps_unknown_values(): void
    {
        $safety = $this->activeUser('admin');
        $other = $this->activeUser('admin');

        $this->postJson('/api/v1/auth/login', ['email' => $safety->email, 'password' => self::PASSWORD, 'device_name' => 'Claesen-Safety'])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => $other->email, 'password' => self::PASSWORD, 'device_name' => 'iPhone 12'])->assertOk();

        $this->assertSame('safety', $this->loginOf($safety)['app_source']);
        $this->assertSame('iPhone 12', $this->loginOf($other)['app_source']);
    }

    public function test_cookie_logins_without_an_alias_keep_their_app_key(): void
    {
        $client = $this->activeUser('client');
        $technician = $this->activeUser('technician');

        $this->postJson('/api/v1/auth/login/client-portal', ['email' => $client->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/login/sport', ['email' => $technician->email, 'password' => self::PASSWORD, 'app_source' => 'Claesen-FieldOps'])->assertOk();

        $this->assertSame('client_portal', $this->loginOf($client)['app_source']);
        $this->assertSame('sport', $this->loginOf($technician)['app_source']);
    }

    // ---------------------------------------------------------------- logins that recorded nothing

    public function test_the_safety_password_login_records_a_safety_login(): void
    {
        $user = $this->activeUser('project_manager');

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();

        $this->assertSame(['app_source' => 'safety', 'auth_channel' => 'session_cookie'], $this->loginOf($user));
        $this->assertSame('safety', $user->fresh()->last_login_app_source);
    }

    public function test_a_refused_safety_login_records_no_login(): void
    {
        $user = $this->activeUser('viewer');

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertForbidden();
        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnauthorized();

        $this->assertDatabaseMissing('core_access_events', ['user_id' => $user->id, 'event_type' => AccessEvent::EVENT_LOGIN]);
        $this->assertNull($user->fresh()->last_login_app_source);
    }

    public function test_the_knx_logins_record_kantoor_for_the_office_and_veld_for_the_field_app(): void
    {
        Organization::factory()->create(['slug' => 'electro-bertels']);
        $this->seed(KnxDemoSeeder::class);

        $office = User::query()->where('email', 'lien.smet@electrobertels.be')->sole();
        $field = User::query()->where('email', 'jan.van.dyck@electrobertels.be')->sole();

        $this->postJson('/api/v1/knx/auth/login', ['email' => $office->email, 'password' => KnxDemoSeeder::DEMO_PASSWORD])->assertOk();
        $this->postJson('/api/v1/knx/auth/login', ['email' => $field->email, 'password' => KnxDemoSeeder::DEMO_FIELD_PASSWORD])->assertOk();

        $this->assertSame(['app_source' => 'kantoor', 'auth_channel' => 'sanctum_token'], $this->loginOf($office));
        $this->assertSame(['app_source' => 'veld', 'auth_channel' => 'sanctum_token'], $this->loginOf($field));
        $this->assertSame('kantoor', $office->fresh()->last_login_app_source);
        $this->assertSame('veld', $field->fresh()->last_login_app_source);
    }

    public function test_a_refused_knx_login_records_no_login(): void
    {
        Organization::factory()->create(['slug' => 'electro-bertels']);
        $this->seed(KnxDemoSeeder::class);
        $office = User::query()->where('email', 'lien.smet@electrobertels.be')->sole();

        $this->postJson('/api/v1/knx/auth/login', ['email' => $office->email, 'password' => 'wrong-password'])->assertStatus(422);

        $this->assertDatabaseMissing('core_access_events', ['user_id' => $office->id, 'event_type' => AccessEvent::EVENT_LOGIN]);
    }

    public function test_the_magazijn_guest_login_records_a_magazijn_login(): void
    {
        config(['magazijn.guest.enabled' => true]);
        Organization::factory()->create(['slug' => 'electro-bertels']);
        BertelsMirrorCafcaUser::create(['id' => 1, 'name' => 'Lien Smet', 'login' => 'HG', 'email' => 'lien@bertels.test', 'fl_active' => true]);

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/magazijn/guest/login', ['cafca_user_id' => 1])
            ->assertOk();

        $guest = User::query()->where('email', GuestMode::EMAIL)->sole();
        $this->assertSame(['app_source' => 'magazijn', 'auth_channel' => 'session_cookie'], $this->loginOf($guest));
        $this->assertSame('magazijn', $guest->fresh()->last_login_app_source);
    }

    public function test_a_refused_magazijn_guest_login_records_no_login(): void
    {
        config(['magazijn.guest.enabled' => true]);
        Organization::factory()->create(['slug' => 'electro-bertels']);

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/magazijn/guest/login', ['cafca_user_id' => 999])
            ->assertStatus(422);

        $this->assertDatabaseMissing('core_access_events', ['event_type' => AccessEvent::EVENT_LOGIN]);
    }

    // ---------------------------------------------------------------- panel password logins

    public function test_a_panel_password_login_records_a_backoffice_login(): void
    {
        config(['core.panel_mfa_enforced' => false]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = $this->activeUser('super_admin');

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::PASSWORD])
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['app_source' => 'backoffice', 'auth_channel' => 'session_cookie'], $this->loginOf($user));
        $this->assertSame('backoffice', $user->fresh()->last_login_app_source);
    }

    public function test_a_panel_password_login_with_a_second_factor_records_one_login_only_once_the_code_is_accepted(): void
    {
        config(['core.panel_mfa_enforced' => true]);
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = $this->activeUser('super_admin', ['has_email_authentication' => true]);

        $page = Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::PASSWORD])
            ->call('authenticate');

        $this->assertDatabaseMissing('core_access_events', ['user_id' => $user->id, 'event_type' => AccessEvent::EVENT_LOGIN]);

        $code = Notification::sent($user, VerifyEmailAuthenticationWithBrand::class)->first()->code;
        $page->set('data.multiFactor.email_code.code', $code)->call('authenticate')->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['app_source' => 'backoffice', 'auth_channel' => 'session_cookie'], $this->loginOf($user));
    }

    public function test_a_failed_panel_password_login_records_no_login(): void
    {
        config(['core.panel_mfa_enforced' => false]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = $this->activeUser('super_admin');

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasErrors();

        $this->assertGuest();
        $this->assertDatabaseMissing('core_access_events', ['user_id' => $user->id, 'event_type' => AccessEvent::EVENT_LOGIN]);
    }

    public function test_a_login_outside_the_panels_is_not_recorded_as_a_panel_login(): void
    {
        $user = $this->activeUser('super_admin');

        auth()->guard('web')->login($user);

        $this->assertDatabaseMissing('core_access_events', ['user_id' => $user->id, 'event_type' => AccessEvent::EVENT_LOGIN]);
    }

    // ---------------------------------------------------------------- analytics never blocks a login

    /** Every recordLogin call throws; the exception must be reported and the login must still succeed. */
    private function breakAnalytics(): void
    {
        Exceptions::fake();
        $this->partialMock(AccessAnalyticsService::class, function ($mock): void {
            $mock->shouldReceive('recordLogin')->andThrow(new \RuntimeException('analytics down'));
        });
    }

    private function assertAnalyticsFailureReported(): void
    {
        Exceptions::assertReported(fn (\RuntimeException $e): bool => $e->getMessage() === 'analytics down');
    }

    public function test_the_safety_password_login_succeeds_when_analytics_fails(): void
    {
        $user = $this->activeUser('project_manager');
        $this->breakAnalytics();

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->assertAuthenticatedAs($user);
        $this->assertAnalyticsFailureReported();
    }

    public function test_the_knx_login_returns_its_token_when_analytics_fails(): void
    {
        Organization::factory()->create(['slug' => 'electro-bertels']);
        $this->seed(KnxDemoSeeder::class);
        $office = User::query()->where('email', 'lien.smet@electrobertels.be')->sole();
        $this->breakAnalytics();

        $this->postJson('/api/v1/knx/auth/login', ['email' => $office->email, 'password' => KnxDemoSeeder::DEMO_PASSWORD])
            ->assertOk()
            ->assertJsonStructure(['access_token']);

        $this->assertAnalyticsFailureReported();
    }

    public function test_the_magazijn_guest_login_succeeds_when_analytics_fails(): void
    {
        config(['magazijn.guest.enabled' => true]);
        Organization::factory()->create(['slug' => 'electro-bertels']);
        BertelsMirrorCafcaUser::create(['id' => 1, 'name' => 'Lien Smet', 'login' => 'HG', 'email' => 'lien@bertels.test', 'fl_active' => true]);
        $this->breakAnalytics();

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/magazijn/guest/login', ['cafca_user_id' => 1])
            ->assertOk();

        $this->assertAnalyticsFailureReported();
    }

    public function test_a_panel_password_login_succeeds_when_analytics_fails(): void
    {
        config(['core.panel_mfa_enforced' => false]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = $this->activeUser('super_admin');
        $this->breakAnalytics();

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => self::PASSWORD])
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertAnalyticsFailureReported();
    }

    // ---------------------------------------------------------------- display

    public function test_the_users_table_shows_the_app_label_and_the_unidentified_web_app_for_legacy_frontend(): void
    {
        $admin = $this->activeUser('super_admin');
        $this->actingAs($admin);

        $safety = $this->activeUser('project_manager', ['last_login_app_source' => 'safety']);
        $client = $this->activeUser('client', ['last_login_app_source' => 'client_portal']);
        $legacy = $this->activeUser('technician', ['last_login_app_source' => 'frontend']);
        $never = $this->activeUser('viewer', ['last_login_app_source' => null]);
        $raw = $this->activeUser('viewer', ['last_login_app_source' => 'Claesen-Sport-updateing']);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('last_login_app_source', 'Safety', $safety)
            ->assertTableColumnStateSet('last_login_app_source', 'Client portal', $client)
            ->assertTableColumnStateSet('last_login_app_source', 'Web app (unidentified)', $legacy)
            ->assertTableColumnStateSet('last_login_app_source', 'Unknown', $never)
            ->assertTableColumnStateSet('last_login_app_source', 'Claesen-Sport-updateing', $raw);
    }

    public function test_the_users_table_label_follows_the_locale(): void
    {
        app()->setLocale('nl');
        $this->actingAs($this->activeUser('super_admin'));
        $client = $this->activeUser('client', ['last_login_app_source' => 'client_portal']);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('last_login_app_source', 'Klantenportaal', $client);
    }

    public function test_the_login_analytics_page_shows_app_labels_instead_of_raw_values(): void
    {
        $admin = $this->activeUser('super_admin');
        $this->actingAs($admin);
        $user = $this->activeUser('project_manager');

        app(AccessAnalyticsService::class)->recordLogin($user, 'safety', 'session_cookie');
        app(AccessAnalyticsService::class)->recordLogin($this->activeUser('technician'), 'frontend', 'azure_oauth_session');

        Livewire::test(AccessAnalyticsPage::class)
            ->assertSee('Safety')
            ->assertSee('Web app (unidentified)');
    }
}
