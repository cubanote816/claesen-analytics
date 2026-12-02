<?php

declare(strict_types=1);

namespace Modules\Knx\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Knx\Database\Seeders\KnxDemoSeeder;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxEmployee;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Models\KnxPlanDeviceSet;
use Modules\Knx\Models\KnxPlanningAssignment;
use Modules\Knx\Models\KnxProject;
use Tests\TestCase;

/**
 * KNX-68 B5 — the races of the field plan-device writes, with a second connection (same pattern as
 * KnxFieldIdempotencyRaceTest: no `RefreshDatabase`, committed rows, `RUN_CONCURRENCY_TESTS=1`).
 *
 * A single PHP process cannot run two requests at once, so each race is staged at its decisive
 * instant from inside the request (a model event fires after the page lock is taken, before the
 * insert) and the "other request" acts through the `competitor` connection:
 *
 *   - same `clientId`: the competitor commits the row between our read and our insert → the unique
 *     index makes us lose, and we must answer the winner (200), not a 500 the app would retry forever;
 *   - the page lock really is held while the device is allocated and inserted (a competing
 *     `FOR UPDATE NOWAIT` on the set row fails), which is what serialises two different `clientId`s;
 *   - the id is allocated from what is committed: devices another connection committed are never reused.
 *
 *     RUN_CONCURRENCY_TESTS=1 php artisan test --filter=KnxFieldPlanDeviceRaceTest
 */
final class KnxFieldPlanDeviceRaceTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        if (getenv('RUN_CONCURRENCY_TESTS') !== '1') {
            $this->markTestSkipped(
                'Rebuilds the schema (it needs committed rows); run it on purpose with '
                .'RUN_CONCURRENCY_TESTS=1 against its own database.'
            );
        }

        parent::setUp();

        Organization::factory()->create(['slug' => 'electro-bertels']);
        $this->seed(KnxDemoSeeder::class);

        $default = config('database.default');
        config(['database.connections.competitor' => array_merge(
            config("database.connections.{$default}"),
            ['database' => config("database.connections.{$default}.database")],
        )]);

        $employee = KnxEmployee::query()->where('name', 'Jan Van Dyck')->sole();
        KnxPlanningAssignment::updateOrCreate(
            ['employee_id' => $employee->getKey(), 'date' => now()->toDateString()],
            ['project_id' => $this->project()->getKey()],
        );
        $this->actingAs(User::query()->where('email', 'jan.van.dyck@electrobertels.be')->sole(), 'sanctum');
    }

    /** See KnxFieldIdempotencyRaceTest: a rebuilt schema is the starting point, not a rollback. */
    protected function beforeApplicationDestroyed(callable $callback): void {}

    protected function tearDown(): void
    {
        KnxPlanDevice::flushEventListeners();

        if (getenv('RUN_CONCURRENCY_TESTS') === '1') {
            $this->artisan('migrate:fresh');
            RefreshDatabaseState::$migrated = false;
        }

        parent::tearDown();
    }

    private function project(): KnxProject
    {
        return KnxProject::query()->where('code', 'C1618')->sole();
    }

    private function document(): KnxDocument
    {
        return KnxDocument::query()->where('project_id', $this->project()->getKey())->orderBy('id')->firstOrFail();
    }

    private function url(): string
    {
        return "/api/v1/knx/field/projects/C1618/plans/{$this->document()->getKey()}/devices?page=1";
    }

    /** @return array<string, mixed> */
    private function body(string $clientId): array
    {
        return ['clientId' => $clientId, 'type' => 'pushbutton', 'nx' => 0.2, 'ny' => 0.3];
    }

    /** @return array<string, mixed> a raw row, as a second request would commit it */
    private function competitorRow(string $provisionalId, ?string $clientId): array
    {
        $document = $this->document();

        return [
            'organization_id' => $document->organization_id ?? Organization::query()->where('slug', 'electro-bertels')->sole()->getKey(),
            'project_id' => $document->project_id,
            'document_id' => $document->getKey(),
            'page' => 1,
            'provisional_id' => $provisionalId,
            'type' => 'pushbutton',
            'nx' => 0.2,
            'ny' => 0.3,
            'status' => 'proposed',
            'source' => 'field',
            'client_id' => $clientId,
            'doubts' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function test_a_lost_race_on_the_same_client_id_answers_the_winner(): void
    {
        $clientId = 'dddd0000-1111-4222-8333-000000000001';
        $winner = null;

        KnxPlanDevice::creating(function (KnxPlanDevice $device) use (&$winner, $clientId): void {
            // The competitor commits the same clientId between our read and our write.
            $winner = DB::connection('competitor')->table('knx_plan_devices')
                ->insertGetId($this->competitorRow('D7', $clientId));
        });

        $response = $this->postJson($this->url(), $this->body($clientId))->assertOk()->json();

        KnxPlanDevice::flushEventListeners();

        $this->assertSame('D7', $response['provisionalId'], 'the answer is the winner’s device');
        $this->assertSame(1, KnxPlanDevice::query()->count(), 'the loser wrote nothing');
        $this->assertSame($winner, KnxPlanDevice::query()->sole()->getKey());
    }

    public function test_the_page_lock_is_held_while_the_device_is_allocated_and_inserted(): void
    {
        $locked = null;

        KnxPlanDevice::creating(function () use (&$locked): void {
            try {
                DB::connection('competitor')->select(
                    'select id from knx_plan_device_sets where document_id = ? and page = 1 for update nowait',
                    [$this->document()->getKey()],
                );
                $locked = false;
            } catch (QueryException) {
                $locked = true; // 3572: could not be acquired immediately — the request holds it
            }
        });

        $this->postJson($this->url(), $this->body('dddd0000-1111-4222-8333-000000000002'))->assertCreated();

        KnxPlanDevice::flushEventListeners();

        $this->assertTrue($locked, 'the set row is locked by the request while it inserts');
        $this->assertSame('1', KnxPlanDeviceSet::revisionOf($this->document(), 1));
    }

    public function test_different_client_ids_get_distinct_provisional_ids_from_what_is_committed(): void
    {
        // Another request already committed D1 and D3 through its own connection.
        DB::connection('competitor')->table('knx_plan_devices')->insert($this->competitorRow('D1', 'dddd0000-1111-4222-8333-0000000000a1'));
        DB::connection('competitor')->table('knx_plan_devices')->insert($this->competitorRow('D3', 'dddd0000-1111-4222-8333-0000000000a3'));

        $a = $this->postJson($this->url(), $this->body('dddd0000-1111-4222-8333-000000000003'))->assertCreated()->json('provisionalId');
        $b = $this->postJson($this->url(), $this->body('dddd0000-1111-4222-8333-000000000004'))->assertCreated()->json('provisionalId');

        $this->assertSame(['D2', 'D4'], [$a, $b]);
        $this->assertSame(4, KnxPlanDevice::query()->distinct()->count('provisional_id'));
    }

    private function officeUrl(): string
    {
        return "/api/v1/knx/projects/C1618/plans/{$this->document()->getKey()}/devices";
    }

    /** @return array<string, mixed> */
    private function manualDevice(string $provisionalId, string $label): array
    {
        return [
            'provisionalId' => $provisionalId, 'type' => 'pushbutton', 'nx' => 0.5, 'ny' => 0.6,
            'label' => $label, 'status' => 'proposed', 'source' => 'manual',
        ];
    }

    /**
     * Stages "a field POST commits D1 after the office PUT started and before it takes the page lock":
     * right after the PUT's pre-lock read of the page's field ids (the window of the L26 defect), the
     * competitor commits what the POST would have (the field row D1 and the first revision bump).
     */
    private function commitFieldPostDuringOfficePut(): void
    {
        $fired = false;
        DB::listen(function ($query) use (&$fired): void {
            if ($fired || ! str_contains($query->sql, 'select `provisional_id` from `knx_plan_devices`')) {
                return;
            }
            $fired = true;
            $document = $this->document();
            $competitor = DB::connection('competitor');
            $competitor->table('knx_plan_device_sets')->insertOrIgnore([
                'organization_id' => $document->organization_id ?? Organization::query()->where('slug', 'electro-bertels')->sole()->getKey(),
                'project_id' => $document->project_id, 'document_id' => $document->getKey(), 'page' => 1,
                'revision' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $competitor->table('knx_plan_devices')->insert($this->competitorRow('D1', 'dddd0000-1111-4222-8333-0000000000f1'));
        });
    }

    private function actAsOffice(): void
    {
        $this->actingAs(User::query()->where('email', 'lien.smet@electrobertels.be')->sole(), 'sanctum');
    }

    public function test_an_office_put_without_base_revision_that_loses_the_page_lock_to_a_field_post_updates_its_row_in_place(): void
    {
        $this->actAsOffice();
        $this->commitFieldPostDuringOfficePut();

        $this->putJson($this->officeUrl(), ['page' => 1, 'devices' => [
            $this->manualDevice('D1', 'Office D1'),
            $this->manualDevice('D2', 'Office D2'),
        ]])->assertOk();

        $d1 = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame('field', $d1->source);
        $this->assertSame('dddd0000-1111-4222-8333-0000000000f1', $d1->client_id);
        $this->assertSame('Office D1', $d1->label);
        $this->assertSame('manual', KnxPlanDevice::query()->where('provisional_id', 'D2')->sole()->source);
        $this->assertSame(2, KnxPlanDevice::query()->count());
        $this->assertSame('2', KnxPlanDeviceSet::revisionOf($this->document(), 1), 'one bump per committed write');
    }

    public function test_the_same_schedule_with_the_pre_post_base_revision_is_a_409_and_writes_nothing(): void
    {
        $this->actAsOffice();
        $this->commitFieldPostDuringOfficePut();

        $this->putJson($this->officeUrl(), ['page' => 1, 'baseRevision' => '0', 'devices' => [
            $this->manualDevice('D1', 'Office D1'),
            $this->manualDevice('D2', 'Office D2'),
        ]])->assertStatus(409);

        $d1 = KnxPlanDevice::query()->sole();
        $this->assertSame('D1', $d1->provisional_id);
        $this->assertSame('field', $d1->source);
        $this->assertNull($d1->label);
        $this->assertSame('1', KnxPlanDeviceSet::revisionOf($this->document(), 1));
    }
}
