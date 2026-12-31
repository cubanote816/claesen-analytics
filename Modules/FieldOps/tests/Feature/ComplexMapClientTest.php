<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-897 — the map payload carries the owning client as `{ id, name }` (or null).
 */
class ComplexMapClientTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));

        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('admin', 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        Role::findOrCreate('technician', 'web')->syncPermissions(['fieldops.create', 'fieldops.update']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function asUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('cla-897')->plainTextToken);
    }

    public function test_map_list_and_detail_return_client_id_and_name_only(): void
    {
        $client = FoClient::factory()->create([
            'name' => 'KFCO Wilrijk',
            'email' => 'secret-client@example.test',
            'phone' => '+3231234567',
        ]);
        $complex = Complex::factory()->create(['client_id' => $client->id, 'name' => 'Terreinen']);

        $list = $this->asUser($this->admin)->getJson('/api/v1/fieldops/complexes/map')->assertOk();
        $item = collect($list->json('data'))->firstWhere('id', $complex->id);
        $this->assertSame(['id' => $client->id, 'name' => 'KFCO Wilrijk'], $item['client']);

        $detail = $this->asUser($this->admin)->getJson("/api/v1/fieldops/complexes/{$complex->id}/map")->assertOk();
        $this->assertSame(['id' => $client->id, 'name' => 'KFCO Wilrijk'], $detail->json('data.complex.client'));

        $this->assertStringNotContainsString('secret-client@example.test', $list->getContent());
        $this->assertStringNotContainsString('+3231234567', $detail->getContent());
    }

    public function test_complex_without_client_returns_null_client(): void
    {
        $complex = Complex::factory()->create(['client_id' => null, 'name' => 'Orphan']);

        $list = $this->asUser($this->admin)->getJson('/api/v1/fieldops/complexes/map')->assertOk();
        $item = collect($list->json('data'))->firstWhere('id', $complex->id);
        $this->assertArrayHasKey('client', $item);
        $this->assertNull($item['client']);

        $this->asUser($this->admin)
            ->getJson("/api/v1/fieldops/complexes/{$complex->id}/map")
            ->assertOk()
            ->assertJsonPath('data.complex.client', null);
    }

    public function test_map_query_count_is_the_same_for_2_and_50_complexes(): void
    {
        // Sanctum writes `last_used_at` once per second: a second boundary between two measurements adds one query.
        $this->freezeTime();
        $this->seedComplexes(2);
        $this->admin->getAllPermissions();
        $token = $this->admin->createToken('cla-897-budget')->plainTextToken;

        $queriesWithTwo = $this->countMapQueries($token, 2);

        $this->seedComplexes(48);
        $queriesWithFifty = $this->countMapQueries($token, 50);

        $this->assertSame($queriesWithTwo, $queriesWithFifty);
    }

    public function test_detail_map_query_count_does_not_depend_on_other_complexes(): void
    {
        // Sanctum writes `last_used_at` once per second: a second boundary between two measurements adds one query.
        $this->freezeTime();
        $this->seedComplexes(2);
        $first = Complex::query()->orderBy('id')->firstOrFail();
        $this->admin->getAllPermissions();
        $token = $this->admin->createToken('cla-897-detail')->plainTextToken;

        $measure = function () use ($token, $first): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->withToken($token)->getJson("/api/v1/fieldops/complexes/{$first->id}/map")
                ->assertOk()
                ->assertJsonPath('data.complex.client.id', $first->client_id);
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $measure(); // warm-up: one-off token/permission cache queries
        $before = $measure();
        $this->seedComplexes(20);

        $this->assertSame($before, $measure());
    }

    public function test_technician_only_receives_clients_of_complexes_in_their_scope(): void
    {
        $visibleClient = FoClient::factory()->create(['name' => 'Visible Client']);
        $hiddenClient = FoClient::factory()->create(['name' => 'Hidden Client']);
        $visible = Complex::factory()->create(['client_id' => $visibleClient->id]);
        $hidden = Complex::factory()->create(['client_id' => $hiddenClient->id]);

        $tech = User::factory()->create();
        $tech->assignRole('technician');
        $tech->fieldOpsClients()->attach($visibleClient->id, [
            'is_active' => true,
            'can_view' => true,
            'can_report' => false,
            'can_manage_contacts' => false,
        ]);

        $response = $this->asUser($tech)->getJson('/api/v1/fieldops/complexes/map')->assertOk();

        $data = collect($response->json('data'));
        $this->assertSame([$visible->id], $data->pluck('id')->all());
        $this->assertSame(['id' => $visibleClient->id, 'name' => 'Visible Client'], $data->first()['client']);
        $this->assertStringNotContainsString('Hidden Client', $response->getContent());

        $this->asUser($tech)->getJson("/api/v1/fieldops/complexes/{$hidden->id}/map")->assertForbidden();
    }

    public function test_existing_map_item_fields_are_unchanged(): void
    {
        $client = FoClient::factory()->create();
        $confirmedAt = now()->subHour()->startOfSecond();
        $complex = Complex::factory()->create([
            'client_id' => $client->id,
            'name' => 'Stable',
            'city' => 'Hasselt',
            'country_code' => 'BE',
            'lat' => 50.9307,
            'lng' => 5.3325,
            'location_confirmed_at' => $confirmedAt,
        ]);

        $list = $this->asUser($this->admin)->getJson('/api/v1/fieldops/complexes/map')->assertOk();
        $item = collect($list->json('data'))->firstWhere('id', $complex->id);

        $expected = [
            'id' => $complex->id,
            'version' => (int) $complex->version,
            'name' => 'Stable',
            'city' => 'Hasselt',
            'country_code' => 'BE',
            'lat' => $complex->lat,
            'lng' => $complex->lng,
            'location_confirmed_at' => $confirmedAt->toIso8601String(),
            'counts' => ['terrains' => 0, 'structures' => 0, 'luminaires' => 0, 'open_work_orders' => 0],
            'open_requests' => 0,
        ];
        $this->assertEquals($expected, collect($item)->except('client')->all());
        $this->assertSame([...array_keys($expected), 'client'], array_keys($item));
    }

    private function seedComplexes(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Complex::factory()->create(['client_id' => FoClient::factory()->create()->id]);
        }
    }

    private function countMapQueries(string $token, int $expectedRows): int
    {
        // Warm-up: the first request with a token pays one-off costs (token last_used_at, permission cache).
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/fieldops/complexes/map')->assertOk();

        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)->getJson('/api/v1/fieldops/complexes/map')
            ->assertOk()
            ->assertJsonCount($expectedRows, 'data');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
