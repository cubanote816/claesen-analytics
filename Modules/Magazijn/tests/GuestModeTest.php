<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ViewStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\CafcaWrite;
use Modules\Magazijn\Models\LocationChange;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Support\MagazijnAccess;
use Tests\TestCase;

/** MAG-12 S3–S7: "I am a guest of X" — the technical guest account writes to CAFCA under X's login. */
class GuestModeTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;
    use WritesToFakeCafca;

    private const BASE = '/api/v1/magazijn';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->mirrorCafcaUsers();
        // 7: login only spaces (the mirror column is 15 characters: a longer login cannot exist)
        BertelsMirrorCafcaUser::create(['id' => 7, 'name' => 'Spaces', 'login' => '   ', 'email' => null, 'fl_active' => true]);
        config(['magazijn.guest.enabled' => true]);
        $this->at('2026-12-24 10:05:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** The app is a stateful SPA origin: the session (and XSRF) middleware apply, as in production. */
    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost']);
    }

    private function enter(int $cafcaUserId = 1)
    {
        return $this->spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => $cafcaUserId]);
    }

    private function countBody(int $version = 0, string $quantity = '12'): array
    {
        return ['quantity' => $quantity, 'expected_version' => $version, 'client_uuid' => (string) Str::uuid()];
    }

    private function guestAccount(): User
    {
        return User::where('email', GuestMode::EMAIL)->firstOrFail();
    }

    // S4: status
    public function test_status_tells_whether_guest_mode_is_available_without_a_session_user(): void
    {
        $this->spa()->getJson(self::BASE.'/guest')->assertOk()->assertExactJson(['available' => true]);

        config(['magazijn.guest.enabled' => false]);
        $this->spa()->getJson(self::BASE.'/guest')->assertOk()->assertExactJson(['available' => false]);
    }

    public function test_it_is_off_by_default(): void
    {
        $this->assertFalse((bool) (include module_path('Magazijn', 'config/config.php'))['guest']['enabled']);
    }

    // S4: users
    public function test_users_lists_only_usable_unique_active_logins_sorted_by_name_without_emails(): void
    {
        $response = $this->spa()->getJson(self::BASE.'/guest/users')->assertOk();

        $response->assertExactJson(['data' => [
            ['id' => 6, 'name' => 'Jan Peeters', 'login' => 'JP'],
            ['id' => 1, 'name' => 'Lien Smet', 'login' => 'HG'],
        ]]);
        $this->assertStringNotContainsString('bertels.test', $response->getContent());
        $this->assertStringNotContainsString('email', $response->getContent());
    }

    public function test_users_is_403_when_guest_mode_is_off(): void
    {
        config(['magazijn.guest.enabled' => false]);

        $this->spa()->getJson(self::BASE.'/guest/users')->assertForbidden()->assertExactJson(['error' => 'guest_disabled']);
    }

    // S4: login
    public function test_login_signs_in_the_guest_account_and_returns_the_me_payload(): void
    {
        $this->enter(1)->assertOk()
            ->assertJsonPath('guest', ['cafca_user' => ['id' => 1, 'name' => 'Lien Smet', 'login' => 'HG']])
            ->assertJsonPath('can_write_cafca', false)
            ->assertJsonStructure(['id', 'name', 'email', 'can_write_cafca', 'guest']);

        $account = $this->guestAccount();
        $this->assertSame('warehouse_worker', $account->getRoleNames()->implode(','));
        $this->assertTrue($account->is_active);
        $this->assertSame(BertelsAccess::organization()->id, $account->organization_id);
        $this->assertSame(1, User::where('email', GuestMode::EMAIL)->count());

        $this->spa()->getJson(self::BASE.'/me')->assertOk()->assertJsonPath('id', $account->id)->assertJsonPath('guest.cafca_user.login', 'HG');
    }

    public function test_login_reuses_the_one_guest_account(): void
    {
        $this->enter(1)->assertOk();
        $this->enter(6)->assertOk()->assertJsonPath('guest.cafca_user.login', 'JP');

        $this->assertSame(1, User::where('email', GuestMode::EMAIL)->count());
    }

    public function test_login_refuses_users_that_are_not_eligible_with_422(): void
    {
        foreach ([2 => 'inactive', 3 => 'duplicated login', 7 => 'empty login', 999 => 'unknown'] as $id => $why) {
            $this->enter($id)->assertUnprocessable()->assertJsonValidationErrors(['cafca_user_id']);
        }
        $this->spa()->postJson(self::BASE.'/guest/login', [])->assertUnprocessable()->assertJsonValidationErrors(['cafca_user_id']);
        $this->spa()->postJson(self::BASE.'/guest/login', ['cafca_user_id' => 'abc'])->assertUnprocessable();

        $this->assertSame(0, User::where('email', GuestMode::EMAIL)->count());
        $this->spa()->getJson(self::BASE.'/me')->assertUnauthorized();
    }

    public function test_login_is_403_when_guest_mode_is_off(): void
    {
        config(['magazijn.guest.enabled' => false]);

        $this->enter(1)->assertForbidden()->assertExactJson(['error' => 'guest_disabled']);
        $this->assertSame(0, User::where('email', GuestMode::EMAIL)->count());
    }

    public function test_login_regenerates_the_session(): void
    {
        $this->spa()->getJson(self::BASE.'/guest')->assertOk();
        $before = session()->getId();

        $this->enter(1)->assertOk();

        $this->assertNotSame($before, session()->getId());
    }

    public function test_login_and_the_other_public_routes_have_their_own_named_throttles(): void
    {
        $expected = [
            'api.magazijn.guest.status' => 'throttle:60,1,magazijn-guest-status',
            'api.magazijn.guest.users' => 'throttle:30,1,magazijn-guest-users',
            'api.magazijn.guest.login' => 'throttle:10,1,magazijn-guest-login',
            'api.magazijn.guest.logout' => 'throttle:30,1,magazijn-guest-logout',
        ];
        foreach ($expected as $name => $throttle) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains($throttle, $route->middleware(), $name);
            $this->assertNotContains('auth:sanctum', $route->middleware(), $name);
        }
    }

    public function test_login_is_throttled_to_10_a_minute(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->enter(999)->assertUnprocessable();
        }

        $this->enter(999)->assertStatus(429);
    }

    // S4: logout
    public function test_logout_ends_the_guest_session(): void
    {
        $this->enter(1)->assertOk();

        $this->spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();

        $this->spa()->getJson(self::BASE.'/me')->assertUnauthorized();
    }

    public function test_logout_does_not_touch_the_session_of_a_normal_user(): void
    {
        $user = $this->officeUser(['email' => 'piet@bertels.test']);
        $this->actingAs($user);

        $this->spa()->postJson(self::BASE.'/guest/logout')->assertNoContent();

        $this->spa()->getJson(self::BASE.'/me')->assertOk()->assertJsonPath('id', $user->id)->assertJsonPath('guest', null);
    }

    // S4: /me
    public function test_me_has_guest_null_for_a_normal_user(): void
    {
        $user = $this->officeUser(['email' => 'piet@bertels.test']);

        $this->actingAs($user)->getJson(self::BASE.'/me')->assertOk()->assertJsonPath('guest', null)
            ->assertJsonPath('id', $user->id)->assertJsonPath('can_write_cafca', false);
    }

    // S3: the guest account is admitted by the existing rule and works the existing routes
    public function test_the_guest_account_passes_the_access_rule_and_may_write_cafca_while_available(): void
    {
        $this->enter(1)->assertOk();
        $account = $this->guestAccount();

        $this->assertTrue(MagazijnAccess::allows($account));
        $this->assertTrue(MagazijnAccess::mayWriteCafca($account));

        config(['magazijn.guest.enabled' => false]);
        $this->assertFalse(MagazijnAccess::mayWriteCafca($account));
    }

    public function test_a_guest_can_look_up_search_list_and_count(): void
    {
        $this->enter(1)->assertOk();
        $product = $this->product('ARM-LED-400');

        $this->spa()->getJson(self::BASE.'/products/lookup?barcode='.$product->barcode)->assertOk()->assertJsonCount(1, 'products');
        $this->spa()->getJson(self::BASE.'/products/search?term=led')->assertOk();
        $this->spa()->getJson(self::BASE.'/products')->assertOk();
        $this->spa()->getJson(self::BASE.'/summary')->assertOk();
        $this->spa()->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated();
    }

    public function test_a_guest_can_set_and_remove_a_location(): void
    {
        $this->enter(1)->assertOk();
        $product = Product::whereNull('cafca_position')->where('is_active', true)->firstOrFail();
        $warehouse = Product::whereNotNull('warehouse')->value('warehouse');

        $this->spa()->putJson(self::BASE."/products/{$product->id}/location", ['warehouse' => $warehouse, 'position' => 'Z-9'])->assertOk();
        $this->spa()->deleteJson(self::BASE."/products/{$product->id}/location")->assertOk();
    }

    // S5 + S6: the count goes to CAFCA signed with X
    public function test_a_guest_count_is_saved_and_sent_to_cafca_signed_with_the_chosen_login(): void
    {
        $this->switchOn();
        $this->enter(6)->assertOk();
        $product = $this->product('ARM-LED-400');

        $this->spa()->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody(0, '12'))->assertCreated()
            ->assertJsonPath('stock.quantity', 12)
            ->assertJsonPath('cafca.status', 'sent')
            ->assertJsonPath('cafca.reason', null);

        $this->assertSame(1, StockCount::count());
        $audit = CafcaWrite::sole();
        $this->assertSame('done', $audit->status);
        $this->assertSame('JP', $audit->cafca_login);

        $history = (array) $this->cafca()->table('stock_history')->where('art_id', 10001)->orderByDesc('id')->first();
        $this->assertSame('JP', $history['user']);
        $this->assertSame('JP', $history['user_crea']);
        $this->assertSame('JP', $history['user_modif']);
        $this->assertSame('JP', $this->cafca()->table('stock_location')->where('art_id', 10001)->value('user_modif'));
        $this->assertEquals(12, $this->cafca()->table('stock_location')->where('art_id', 10001)->value('qty_on_stock'));
    }

    public function test_with_the_cafca_switch_off_the_count_is_saved_and_the_reason_is_returned(): void
    {
        config(['magazijn.cafca_writeback.enabled' => false]);
        $this->enter(1)->assertOk();
        $product = $this->product('ARM-LED-400');
        $before = $this->snapshot();

        $this->spa()->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated()
            ->assertJsonPath('stock.quantity', 12)->assertJsonPath('cafca.status', 'disabled');

        $this->assertSame(1, StockCount::count());
        $this->assertSame(0, CafcaWrite::count());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_refused_cafca_write_keeps_the_count_and_says_why(): void
    {
        $this->switchOn();
        $this->enter(1)->assertOk();
        $product = $this->product('KAB-XVB-3G25'); // several location rows in CAFCA

        $this->spa()->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated()
            ->assertJsonPath('cafca.status', 'refused')->assertJsonPath('cafca.reason', 'multiple_locations');
        $this->assertSame(1, StockCount::count());
    }

    public function test_a_normal_users_count_response_has_no_cafca_key(): void
    {
        $this->switchOn();
        $user = $this->writer();
        $product = $this->product('ARM-LED-400');

        $response = $this->actingAs($user)->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated();

        $this->assertArrayNotHasKey('cafca', $response->json());
        $this->assertSame(0, CafcaWrite::count());
    }

    public function test_a_guest_cannot_sign_with_a_user_that_is_deactivated_after_the_login(): void
    {
        $this->switchOn();
        $this->enter(6)->assertOk();
        BertelsMirrorCafcaUser::whereKey(6)->update(['fl_active' => false]);
        $product = $this->product('ARM-LED-400');
        $before = $this->snapshot();

        $this->spa()->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertForbidden()->assertExactJson(['error' => 'guest_disabled']);
        auth()->forgetGuards(); // one process per request in production; the test shares one

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, StockCount::count());
        $this->spa()->getJson(self::BASE.'/me')->assertUnauthorized();
    }

    public function test_turning_guest_mode_off_mid_session_ends_it_with_403(): void
    {
        $this->enter(1)->assertOk();
        config(['magazijn.guest.enabled' => false]);

        foreach (['/me', '/products', '/summary'] as $path) {
            $this->spa()->getJson(self::BASE.$path)->assertForbidden()->assertExactJson(['error' => 'guest_disabled']);
        }
        auth()->forgetGuards();
        config(['magazijn.guest.enabled' => true]);
        $this->spa()->getJson(self::BASE.'/me')->assertUnauthorized();
    }

    public function test_a_guest_session_without_a_chosen_user_is_refused(): void
    {
        $account = app(GuestMode::class)->account();

        $this->actingAs($account)->getJson(self::BASE.'/me')->assertForbidden()->assertExactJson(['error' => 'guest_disabled']);
    }

    public function test_the_guest_account_never_enters_the_panel_nor_signs_in_with_a_password(): void
    {
        $account = app(GuestMode::class)->account();

        $this->assertTrue($account->isWarehouseWorkerOnly());
        $this->actingAs($account)->get('/bertels')->assertRedirect();
        $this->actingAs($account)->get('/bertels/magazijn-stock')->assertRedirect();
        $this->assertNotNull($account->password);
        $this->assertFalse(auth()->validate(['email' => GuestMode::EMAIL, 'password' => '']));
        $this->assertNull($account->microsoft_id);
        $this->assertStringEndsWith('.invalid', $account->email);
    }

    // S7: audit only for guest actions
    public function test_guest_actions_store_who_they_acted_as_with_ip_and_user_agent(): void
    {
        $this->switchOn();
        $this->enter(6)->assertOk();
        $product = $this->product('ARM-LED-400');
        $headers = ['User-Agent' => 'MagazijnApp/1.0', 'Origin' => 'http://localhost'];

        $this->withHeaders($headers)->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])
            ->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated();

        $expected = ['guest_cafca_user_id' => 6, 'guest_cafca_login' => 'JP', 'guest_ip' => '10.0.0.7', 'guest_user_agent' => 'MagazijnApp/1.0'];
        $this->assertEquals($expected, StockCount::sole()->only(array_keys($expected)));
        $this->assertEquals($expected, CafcaWrite::sole()->only(array_keys($expected)));

        $free = Product::whereNull('cafca_position')->where('is_active', true)->firstOrFail();
        $warehouse = Product::whereNotNull('warehouse')->value('warehouse');
        $this->withHeaders($headers)->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])
            ->putJson(self::BASE."/products/{$free->id}/location", ['warehouse' => $warehouse, 'position' => 'Z-9'])->assertOk();
        $this->assertEquals($expected, LocationChange::sole()->only(array_keys($expected)));
    }

    public function test_a_normal_users_records_have_no_guest_attribution(): void
    {
        $this->switchOn();
        $user = $this->writer();
        $product = $this->product('ARM-LED-400');
        $this->actingAs($user)->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated();
        $this->actingAs($user)->postJson(self::BASE."/products/{$product->id}/cafca")->assertOk();

        foreach ([StockCount::sole(), CafcaWrite::sole()] as $row) {
            $this->assertNull($row->guest_cafca_user_id);
            $this->assertNull($row->guest_cafca_login);
            $this->assertNull($row->guest_ip);
            $this->assertNull($row->guest_user_agent);
        }
    }

    public function test_the_panel_shows_a_guest_as_gast_van_name_and_login(): void
    {
        $this->switchOn();
        $this->enter(6)->assertOk();
        $product = $this->product('ARM-LED-400');
        $this->spa()->postJson(self::BASE."/products/{$product->id}/counts", $this->countBody())->assertCreated();

        $this->assertSame(__('magazijn.guest.label', ['name' => 'Jan Peeters', 'login' => 'JP']), app(GuestMode::class)->label(StockCount::sole()));
        $this->assertSame(__('magazijn.guest.label', ['name' => 'Jan Peeters', 'login' => 'JP']), app(GuestMode::class)->label(CafcaWrite::sole()));

        $admin = $this->officeUser(['email' => 'boss@bertels.test'], ['super_admin']);
        $this->signIn($admin);
        Livewire::test(ViewStock::class, ['record' => $product->getKey()])
            ->assertSee('Guest of Jan Peeters (JP)');
    }
}
