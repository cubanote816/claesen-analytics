<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use Modules\Magazijn\Services\ProductMirror;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** KNX-77 S4: auth:sanctum + organization:electro-bertels + access to the `bertels` panel. */
class MagazijnAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $bertels;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        $this->bertels = BertelsAccess::organization();
        app(ProductMirror::class)->sync();
        $this->product = Product::firstWhere('reference', 'ARM-LED-400');
    }

    /** @return list<array{0: string, 1: string}> */
    private function endpoints(): array
    {
        return [
            ['GET', '/api/v1/magazijn/me'],
            ['GET', '/api/v1/magazijn/summary'],
            ['GET', '/api/v1/magazijn/products'],
            ['GET', '/api/v1/magazijn/products/lookup?barcode='.$this->product->barcode],
            ['GET', '/api/v1/magazijn/products/search?term=led'],
            ['GET', '/api/v1/magazijn/export'],
            ['POST', "/api/v1/magazijn/products/{$this->product->id}/counts"],
        ];
    }

    private function user(array $attributes = [], array $roles = []): User
    {
        $user = User::factory()->create($attributes + ['is_active' => true]);
        foreach ($roles as $role) {
            $user->assignRole(Role::findOrCreate($role, 'web'));
        }

        return $user;
    }

    private function assertEveryEndpoint(?User $user, int $status): void
    {
        foreach ($this->endpoints() as [$method, $uri]) {
            $request = $user === null ? $this : $this->actingAs($user);
            $request->json($method, $uri, ['quantity' => 1, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid()])
                ->assertStatus($status);
        }

        $this->assertSame(0, StockCount::count(), 'a rejected request never records a count');
    }

    public function test_guests_get_401_everywhere(): void
    {
        $this->assertEveryEndpoint(null, 401);
    }

    public function test_a_claesen_user_who_is_not_super_admin_gets_403_everywhere(): void
    {
        $this->assertEveryEndpoint($this->user(['organization_id' => Organization::claesenId()], ['admin']), 403);
    }

    // KNX-81: "un super_admin debe entrar" — whatever their organization.
    public function test_a_claesen_super_admin_gets_in(): void
    {
        $user = $this->user(['organization_id' => Organization::claesenId()], ['super_admin']);

        $this->actingAs($user)->getJson('/api/v1/magazijn/summary')->assertOk();
        $this->actingAs($user)->postJson("/api/v1/magazijn/products/{$this->product->id}/counts", [
            'quantity' => 2, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
        $this->assertSame(1, StockCount::count());
    }

    public function test_a_user_without_organization_and_without_super_admin_gets_403(): void
    {
        $this->assertEveryEndpoint($this->user(['organization_id' => null], ['admin']), 403);
    }

    public function test_an_inactive_bertels_user_gets_403(): void
    {
        $this->assertEveryEndpoint($this->user(['organization_id' => $this->bertels->id, 'is_active' => false]), 403);
    }

    public function test_an_active_bertels_user_gets_in(): void
    {
        $user = $this->user(['organization_id' => $this->bertels->id]);

        $this->actingAs($user)->getJson('/api/v1/magazijn/summary')->assertOk();
        $this->actingAs($user)->postJson("/api/v1/magazijn/products/{$this->product->id}/counts", [
            'quantity' => 4, 'expected_version' => 0, 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
        $this->assertSame(1, StockCount::count());
    }

    public function test_a_super_admin_without_organization_gets_in(): void
    {
        $this->actingAs($this->user(['organization_id' => null], ['super_admin']))
            ->getJson('/api/v1/magazijn/summary')->assertOk();
    }

    /** KNX-77 S11 + KNX-85: the frontend `User` type, plus whether the app may offer "Naar CAFCA". */
    public function test_me_returns_exactly_id_name_email_and_the_cafca_write_flag(): void
    {
        $user = $this->user(['organization_id' => $this->bertels->id, 'name' => 'Jan Peeters', 'email' => 'jan@bertels.test']);

        $this->actingAs($user)->getJson('/api/v1/magazijn/me')
            ->assertOk()
            ->assertExactJson(['id' => $user->id, 'name' => 'Jan Peeters', 'email' => 'jan@bertels.test', 'can_write_cafca' => false, 'ai_assistant' => false, 'guest' => null, 'inventory_since' => null]);
        $this->assertSame('api.magazijn.me', app('router')->getRoutes()->match(Request::create('/api/v1/magazijn/me'))->getName());
    }
}
