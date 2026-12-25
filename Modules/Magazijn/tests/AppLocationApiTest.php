<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\LocationChange;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\ProductMirror;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** KNX-83 S2–S7: a location assigned from the app to an article without a CAFCA position. */
class AppLocationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** No position in CAFCA: it only has a warehouse. */
    private Product $free;

    /** Has the CAFCA position A-01-3. */
    private Product $placed;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        $this->user = User::factory()->create(['name' => 'Jan', 'is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        app(ProductMirror::class)->sync();
        $this->placed = Product::firstWhere('reference', 'ARM-LED-400');
        $this->free = $this->makeProduct('FREE-1', 'Magazijn');
        $this->makeProduct('VAN-1', 'Bestelwagen 1');
        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(10, 0));
    }

    private function makeProduct(string $reference, ?string $warehouse, array $extra = []): Product
    {
        return Product::create($extra + [
            'cafca_id' => "$reference-1", 'reference' => $reference, 'name' => "Artikel $reference", 'unit' => 'st',
            'warehouse' => $warehouse, 'location' => $warehouse, 'cafca_position' => null, 'is_active' => true,
        ]);
    }

    private function url(Product $product, string $suffix = 'location'): string
    {
        return "/api/v1/magazijn/products/{$product->id}/$suffix";
    }

    private function putLocation(Product $product, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->putJson($this->url($product), $data);
    }

    public function test_setting_a_location_returns_the_product_marked_as_from_the_app_and_writes_history(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => '  B-12  '])
            ->assertOk()
            ->assertExactJson([
                'id' => $this->free->id, 'cafca_id' => 'FREE-1-1', 'reference' => 'FREE-1', 'barcode' => null, 'name' => 'Artikel FREE-1',
                'brand' => null, 'unit' => 'st', 'warehouse' => 'Magazijn', 'location' => 'B-12', 'other_locations' => null,
                'location_source' => 'app',
                'app_location' => ['warehouse' => 'Magazijn', 'position' => 'B-12', 'by' => 'Jan', 'at' => now()->toIso8601String()],
                'cafca_quantity' => null,
                'last_counted' => null,
                'last_movement_at' => null,
                'stock' => null,
                'photo_url' => null,
                'pending_suggestions' => [],
            ]);

        $fresh = $this->free->fresh();
        $this->assertSame(['Magazijn', 'B-12', $this->user->id], [$fresh->app_warehouse, $fresh->app_position, $fresh->app_location_by]);
        $this->assertSame('Magazijn', $fresh->location, 'the CAFCA columns are not touched');
        $change = LocationChange::sole();
        $this->assertSame(
            [$this->free->id, $this->user->id, 'set', null, 'Magazijn', null, 'B-12'],
            [$change->product_id, $change->user_id, $change->action, $change->warehouse_before, $change->warehouse_after, $change->position_before, $change->position_after],
        );
    }

    public function test_the_warehouse_of_the_app_location_replaces_the_shown_warehouse(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Bestelwagen 1', 'position' => 'Links'])
            ->assertOk()->assertJsonPath('warehouse', 'Bestelwagen 1')->assertJsonPath('location', 'Links');
    }

    public function test_changing_a_location_writes_a_change_row_with_before_and_after(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'B-12'])->assertOk();
        $this->putLocation($this->free, ['warehouse' => 'Bestelwagen 1', 'position' => 'C-3'])
            ->assertOk()->assertJsonPath('location', 'C-3')->assertJsonPath('app_location.warehouse', 'Bestelwagen 1');

        $change = LocationChange::orderByDesc('id')->first();
        $this->assertSame(2, LocationChange::count());
        $this->assertSame(
            ['change', 'Magazijn', 'Bestelwagen 1', 'B-12', 'C-3'],
            [$change->action, $change->warehouse_before, $change->warehouse_after, $change->position_before, $change->position_after],
        );
    }

    public function test_saving_the_same_location_again_writes_no_history(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'B-12'])->assertOk();
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'B-12'])->assertOk()->assertJsonPath('location_source', 'app');

        $this->assertSame(1, LocationChange::count());
    }

    public function test_removing_a_location_falls_back_to_the_cafca_data_and_writes_history(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Bestelwagen 1', 'position' => 'B-12'])->assertOk();
        $this->actingAs($this->user)->deleteJson($this->url($this->free))
            ->assertOk()
            ->assertJsonPath('location_source', null)
            ->assertJsonPath('app_location', null)
            ->assertJsonPath('warehouse', 'Magazijn')
            ->assertJsonPath('location', 'Magazijn');

        $fresh = $this->free->fresh();
        $this->assertSame([null, null, null, null], [$fresh->app_warehouse, $fresh->app_position, $fresh->app_location_by, $fresh->app_location_at]);
        $change = LocationChange::orderByDesc('id')->first();
        $this->assertSame(
            ['remove', $this->user->id, 'Bestelwagen 1', null, 'B-12', null],
            [$change->action, $change->user_id, $change->warehouse_before, $change->warehouse_after, $change->position_before, $change->position_after],
        );
    }

    public function test_removing_when_there_is_no_app_location_changes_nothing(): void
    {
        $this->actingAs($this->user)->deleteJson($this->url($this->free))->assertOk()->assertJsonPath('app_location', null);

        $this->assertSame(0, LocationChange::count());
    }

    public function test_a_product_with_a_cafca_position_is_rejected_with_422_and_nothing_is_stored(): void
    {
        $this->assertSame('A-01-3', $this->placed->cafca_position);

        $this->putLocation($this->placed, ['warehouse' => 'Magazijn', 'position' => 'B-12'])->assertUnprocessable()->assertJsonValidationErrors(['product']);
        $this->actingAs($this->user)->deleteJson($this->url($this->placed))->assertUnprocessable()->assertJsonValidationErrors(['product']);

        $fresh = $this->placed->fresh();
        $this->assertNull($fresh->app_position);
        $this->assertSame('A-01-3', $fresh->location);
        $this->assertSame(0, LocationChange::count());
    }

    public function test_an_inactive_product_is_rejected_with_422(): void
    {
        $this->free->update(['is_active' => false]);

        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'B-12'])->assertUnprocessable()->assertJsonValidationErrors(['product']);
        $this->assertSame(0, LocationChange::count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidInput(): array
    {
        return [
            'unknown warehouse' => [['warehouse' => 'Nergens', 'position' => 'B-12'], 'warehouse'],
            'missing warehouse' => [['position' => 'B-12'], 'warehouse'],
            'warehouse of an app location only' => [['warehouse' => 'Zelf verzonnen', 'position' => 'B-12'], 'warehouse'],
            'empty position' => [['warehouse' => 'Magazijn', 'position' => ''], 'position'],
            'blank position' => [['warehouse' => 'Magazijn', 'position' => '   '], 'position'],
            'missing position' => [['warehouse' => 'Magazijn'], 'position'],
            'position over 100 characters' => [['warehouse' => 'Magazijn', 'position' => str_repeat('a', 101)], 'position'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_with_422_and_nothing_is_stored(array $data, string $field): void
    {
        $this->putLocation($this->free, $data)->assertUnprocessable()->assertJsonValidationErrors([$field]);

        $this->assertNull($this->free->fresh()->app_position);
        $this->assertSame(0, LocationChange::count());
    }

    public function test_a_position_of_exactly_100_characters_is_accepted(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => str_repeat('a', 100)])->assertOk();
    }

    public function test_the_warehouses_endpoint_lists_the_cafca_warehouses_in_natural_order(): void
    {
        $this->makeProduct('W-10', 'Magazijn 10');
        $this->makeProduct('W-2', 'Magazijn 2');
        $this->makeProduct('W-OLD', 'Verdwenen', ['is_active' => false]);
        $this->free->update(['app_warehouse' => 'Alleen app', 'app_position' => 'X-1']);

        $this->actingAs($this->user)->getJson('/api/v1/magazijn/warehouses')
            ->assertOk()
            ->assertExactJson(['warehouses' => ['Bestelwagen 1', 'Magazijn', 'Magazijn 2', 'Magazijn 10']]);
    }

    public function test_access_follows_the_magazijn_rule_for_the_three_endpoints(): void
    {
        $calls = fn () => [
            ['PUT', $this->url($this->free), ['warehouse' => 'Magazijn', 'position' => 'B-1']],
            ['DELETE', $this->url($this->free), []],
            ['GET', '/api/v1/magazijn/warehouses', []],
        ];

        foreach ($calls() as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)->assertUnauthorized();
        }

        $claesen = User::factory()->create(['is_active' => true, 'organization_id' => Organization::claesenId()]);
        $claesen->assignRole(Role::findOrCreate('admin', 'web'));
        foreach ($calls() as [$method, $uri, $body]) {
            $this->actingAs($claesen)->json($method, $uri, $body)->assertForbidden();
        }
        $this->assertSame(0, LocationChange::count());
        $this->assertNull($this->free->fresh()->app_position);

        $admin = User::factory()->create(['name' => 'Root', 'is_active' => true, 'organization_id' => Organization::claesenId()]);
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        foreach ($calls() as [$method, $uri, $body]) {
            $this->actingAs($admin)->json($method, $uri, $body)->assertOk();
        }
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'B-1'])->assertOk()->assertJsonPath('app_location.by', 'Jan');
    }

    public function test_the_location_routes_have_their_own_throttle(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->keyBy(fn ($r) => implode('|', $r->methods()).' '.$r->uri());

        foreach (['PUT api/v1/magazijn/products/{product}/location', 'DELETE api/v1/magazijn/products/{product}/location'] as $key) {
            $key = collect($routes->keys())->first(fn ($k) => str_ends_with($k, $key));
            $this->assertNotNull($key);
            $this->assertNotEmpty(array_filter($routes[$key]->middleware(), fn ($m) => str_starts_with($m, 'throttle:') && str_contains($m, 'magazijn-location')));
        }
    }

    public function test_a_cafca_product_reports_cafca_as_the_source_and_no_app_location(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products/lookup?barcode='.$this->placed->barcode)
            ->assertOk()
            ->assertJsonPath('products.0.location_source', 'cafca')
            ->assertJsonPath('products.0.app_location', null)
            ->assertJsonPath('products.0.location', 'A-01-3');

        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products?search=FREE-1')
            ->assertOk()->assertJsonPath('data.0.location_source', null)->assertJsonPath('data.0.app_location', null);
    }

    public function test_the_list_search_also_finds_the_app_position_and_warehouse(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Bestelwagen 1', 'position' => 'Rek-77'])->assertOk();

        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products?search=Rek-77')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->free->id)->assertJsonPath('data.0.location_source', 'app');
        $this->assertContains($this->free->id, $this->getJson('/api/v1/magazijn/products?search=Bestelwagen')->assertOk()->json('data.*.id'));
    }

    public function test_the_list_orders_an_app_location_by_its_shown_position(): void
    {
        $other = $this->makeProduct('AAA-0', 'Magazijn'); // same CAFCA fallback "Magazijn", sorts first by reference
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'A-00-0'])->assertOk();

        $this->actingAs($this->user)->getJson('/api/v1/magazijn/products?search=Magazijn')
            ->assertOk()->assertJsonPath('data.0.id', $this->free->id)->assertJsonPath('data.1.id', $other->id);
    }

    public function test_the_app_location_by_nulls_when_the_user_is_deleted(): void
    {
        $this->putLocation($this->free, ['warehouse' => 'Magazijn', 'position' => 'B-12'])->assertOk();
        $this->user->delete();

        $this->assertNull($this->free->fresh()->app_location_by);
        $this->assertNull(LocationChange::sole()->user_id);
    }
}
