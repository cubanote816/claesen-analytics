<?php

namespace Modules\FieldOps\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\LuminaireFrame;
use Modules\FieldOps\Models\Structure;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-865: GET /luminaires?is_current filtered on a column that does not exist
 * (fo_luminaires has no is_current). "Current" is the installation rule the model
 * and LuminaireResource already use: not removed and on an active position.
 */
class LuminaireIsCurrentFilterTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/fieldops/luminaires';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['client', 'admin', 'viewer'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_is_current_true_returns_only_current_installations(): void
    {
        [$current, $historical] = $this->currentAndHistorical();

        $response = $this->withToken($this->token($this->admin()))
            ->getJson(self::BASE.'?is_current=1')
            ->assertOk();

        $this->assertSame([$current->id], $this->ids($response->json('data')));
        $this->assertTrue($response->json('data.0.is_current'));
        $this->assertNotContains($historical->id, $this->ids($response->json('data')));
    }

    public function test_is_current_false_returns_only_replaced_or_removed_luminaires(): void
    {
        [$current, $historical] = $this->currentAndHistorical();

        $response = $this->withToken($this->token($this->admin()))
            ->getJson(self::BASE.'?is_current=0')
            ->assertOk();

        $this->assertSame([$historical->id], $this->ids($response->json('data')));
        $this->assertFalse($response->json('data.0.is_current'));
        $this->assertNotContains($current->id, $this->ids($response->json('data')));
    }

    public function test_a_luminaire_without_an_active_position_counts_as_historical_even_if_not_removed(): void
    {
        [$current, $historical] = $this->currentAndHistorical();
        $detached = Luminaire::factory()->create(['luminaire_frame_id' => $current->luminaire_frame_id]);
        DB::table('fo_luminaires')->where('id', $detached->id)->update(['active_position_id' => null]);
        $token = $this->token($this->admin());

        $currentIds = $this->ids($this->withToken($token)->getJson(self::BASE.'?is_current=1')->assertOk()->json('data'));
        $historicalIds = $this->ids($this->withToken($token)->getJson(self::BASE.'?is_current=0')->assertOk()->json('data'));

        $this->assertSame([$current->id], $currentIds);
        $this->assertSame(collect([$historical->id, $detached->id])->sort()->values()->all(), $historicalIds);
    }

    public function test_without_the_filter_the_list_still_returns_current_and_historical(): void
    {
        [$current, $historical] = $this->currentAndHistorical();

        $response = $this->withToken($this->token($this->admin()))
            ->getJson(self::BASE)
            ->assertOk();

        $this->assertSame(
            collect([$current->id, $historical->id])->sort()->values()->all(),
            $this->ids($response->json('data')),
        );
    }

    public function test_a_non_boolean_value_is_rejected_with_422(): void
    {
        $this->currentAndHistorical();

        $this->withToken($this->token($this->admin()))
            ->getJson(self::BASE.'?is_current=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_current');
    }

    public function test_the_filter_requires_authentication(): void
    {
        $this->getJson(self::BASE.'?is_current=1')->assertUnauthorized();
    }

    public function test_the_filter_keeps_client_isolation(): void
    {
        $clientA = FoClient::factory()->create();
        $clientB = FoClient::factory()->create();
        [$currentA, $historicalA] = $this->currentAndHistorical($clientA);
        [$currentB, $historicalB] = $this->currentAndHistorical($clientB);
        $token = $this->token($this->clientUser($clientA));

        $current = $this->ids($this->withToken($token)->getJson(self::BASE.'?is_current=1')->assertOk()->json('data'));
        $historical = $this->ids($this->withToken($token)->getJson(self::BASE.'?is_current=0')->assertOk()->json('data'));

        $this->assertSame([$currentA->id], $current);
        $this->assertSame([$historicalA->id], $historical);
        $this->assertNotContains($currentB->id, array_merge($current, $historical));
        $this->assertNotContains($historicalB->id, array_merge($current, $historical));
    }

    // ── fixtures ─────────────────────────────────────────────────────────────

    /** @return array{0: Luminaire, 1: Luminaire} a current installation and a removed one, same client */
    private function currentAndHistorical(?FoClient $client = null): array
    {
        $client ??= FoClient::factory()->create();
        $complex = Complex::factory()->create(['client_id' => $client->id]);
        $structure = Structure::factory()->create(['complex_id' => $complex->id]);
        $frame = LuminaireFrame::factory()->create();
        $frame->structures()->attach($structure);

        $current = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id]);
        $historical = Luminaire::factory()->create(['luminaire_frame_id' => $frame->id, 'removed_at' => now()->subDay()]);

        $this->assertNotNull($current->fresh()->active_position_id);
        $this->assertNull($historical->fresh()->active_position_id);

        return [$current, $historical];
    }

    private function admin(): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('admin');
        $user->givePermissionTo(Permission::findOrCreate('fieldops.view-all-clients', 'web'));

        return $user;
    }

    private function clientUser(FoClient $client): User
    {
        $user = UserFactory::new()->create();
        $user->assignRole('client');
        $user->fieldOpsClients()->attach($client->id, ['is_active' => true, 'can_view' => true]);

        return $user;
    }

    private function token(User $user): string
    {
        return $user->createToken('cla-865')->plainTextToken;
    }

    /** @return list<int> */
    private function ids(array $rows): array
    {
        return collect($rows)->pluck('id')->sort()->values()->all();
    }
}
