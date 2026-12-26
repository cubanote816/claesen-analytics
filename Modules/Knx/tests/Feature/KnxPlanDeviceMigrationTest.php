<?php

declare(strict_types=1);

namespace Modules\Knx\Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Organization;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Models\KnxPlanDeviceSet;
use Tests\TestCase;

/**
 * KNX-68 B2 (S1, S2, S5): the schema under the editable plan devices. Old rows read as `ai`,
 * a manual/field device has no PDF symbol, `client_id` is globally unique like every other
 * field idempotency key, and the page revision has one row per document page.
 *
 * The round trip runs DDL, which MySQL commits implicitly, so that one test leaves the
 * transaction RefreshDatabase wrapped it in: it deletes what it committed and reopens a
 * transaction so the teardown rollback still has something to roll back. (DatabaseMigrations
 * would rebuild the whole schema per test: ~90 s each.)
 */
final class KnxPlanDeviceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'Modules/Knx/database/migrations/2026_11_27_100000_add_manual_and_field_to_knx_plan_devices_table.php';

    private const MARKER_MIGRATION = 'Modules/Knx/database/migrations/2026_11_30_100000_add_rejected_in_field_to_knx_plan_devices_table.php';

    private const RESTORED_MIGRATION = 'Modules/Knx/database/migrations/2026_12_03_100000_add_restored_in_field_to_knx_plan_devices_table.php';

    private KnxDocument $document;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['slug' => 'electro-bertels']);
        $this->document = KnxDocument::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function oldShapeRow(string $provisionalId = 'D1'): array
    {
        return [
            'organization_id' => $this->document->project->organization_id,
            'project_id' => $this->document->project_id,
            'document_id' => $this->document->getKey(),
            'page' => 1,
            'provisional_id' => $provisionalId,
            'type' => 'pushbutton',
            'nx' => 0.5,
            'ny' => 0.5,
            'bbox' => json_encode([0.1, 0.1, 0.2, 0.2]),
            'symbol_id' => 's1',
            'doubts' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function migration(): Migration
    {
        return require base_path(self::MIGRATION);
    }

    public function test_an_existing_row_without_source_reads_as_ai(): void
    {
        $id = DB::table('knx_plan_devices')->insertGetId($this->oldShapeRow());

        $this->assertSame('ai', KnxPlanDevice::query()->findOrFail($id)->source);
        $this->assertSame(['ai', 'template', 'manual', 'field'], KnxPlanDevice::SOURCES);
    }

    public function test_an_existing_row_reads_rejected_in_field_false(): void
    {
        $id = DB::table('knx_plan_devices')->insertGetId(array_replace($this->oldShapeRow(), ['status' => 'rejected']));

        $device = KnxPlanDevice::query()->findOrFail($id);
        $this->assertFalse($device->rejected_in_field);
        $this->assertSame(0, (int) DB::table('knx_plan_devices')->where('id', $id)->value('rejected_in_field'));
        $this->assertSame([], KnxPlanDevice::query()->visibleToField()->pluck('id')->all());
    }

    public function test_the_marker_migration_down_drops_the_column_and_up_restores_false(): void
    {
        $organizationId = $this->document->project->organization_id;
        $projectId = $this->document->project_id;
        $documentId = $this->document->getKey();
        $clientId = $this->document->project->client_id;
        $migration = require base_path(self::MARKER_MIGRATION);

        try {
            $id = DB::table('knx_plan_devices')->insertGetId(array_replace($this->oldShapeRow(), ['status' => 'rejected', 'rejected_in_field' => true]));

            $migration->down();
            $this->assertFalse(Schema::hasColumn('knx_plan_devices', 'rejected_in_field'));
            $this->assertSame('rejected', DB::table('knx_plan_devices')->where('id', $id)->value('status'));

            $migration->up();
            $this->assertTrue(Schema::hasColumn('knx_plan_devices', 'rejected_in_field'));
            $this->assertSame(0, (int) DB::table('knx_plan_devices')->where('id', $id)->value('rejected_in_field'));
        } finally {
            if (! Schema::hasColumn('knx_plan_devices', 'rejected_in_field')) {
                $migration->up();
            }
            DB::table('knx_plan_device_sets')->where('document_id', $documentId)->delete();
            DB::table('knx_plan_devices')->where('document_id', $documentId)->delete();
            DB::table('knx_documents')->where('id', $documentId)->delete();
            DB::table('knx_projects')->where('id', $projectId)->delete();
            DB::table('knx_clients')->where('id', $clientId)->delete();
            DB::table('sites')->where('organization_id', $organizationId)->delete();
            DB::table('organizations')->where('id', $organizationId)->delete();
            DB::getPdo()->beginTransaction();
        }
    }

    public function test_an_existing_row_reads_restored_in_field_false_and_stays_out_of_the_field_model(): void
    {
        $id = DB::table('knx_plan_devices')->insertGetId(array_replace($this->oldShapeRow(), ['status' => 'proposed']));

        $this->assertFalse(KnxPlanDevice::query()->findOrFail($id)->restored_in_field);
        $this->assertSame(0, (int) DB::table('knx_plan_devices')->where('id', $id)->value('restored_in_field'));
        $this->assertSame([], KnxPlanDevice::query()->visibleToField()->pluck('id')->all());
    }

    public function test_the_restored_marker_migration_down_drops_the_column_and_up_restores_false(): void
    {
        $organizationId = $this->document->project->organization_id;
        $projectId = $this->document->project_id;
        $documentId = $this->document->getKey();
        $clientId = $this->document->project->client_id;
        $migration = require base_path(self::RESTORED_MIGRATION);

        try {
            $id = DB::table('knx_plan_devices')->insertGetId(array_replace($this->oldShapeRow(), ['status' => 'proposed', 'restored_in_field' => true]));
            $before = (array) DB::table('knx_plan_devices')->where('id', $id)->first();

            $migration->down();
            $this->assertFalse(Schema::hasColumn('knx_plan_devices', 'restored_in_field'));
            $this->assertSame('proposed', DB::table('knx_plan_devices')->where('id', $id)->value('status'));

            $migration->up();
            $this->assertTrue(Schema::hasColumn('knx_plan_devices', 'restored_in_field'));
            $after = (array) DB::table('knx_plan_devices')->where('id', $id)->first();
            $this->assertSame(0, (int) $after['restored_in_field']);
            unset($before['restored_in_field'], $after['restored_in_field']);
            $this->assertSame($before, $after, 'every other column of the row survives the round trip');
        } finally {
            if (! Schema::hasColumn('knx_plan_devices', 'restored_in_field')) {
                $migration->up();
            }
            DB::table('knx_plan_device_sets')->where('document_id', $documentId)->delete();
            DB::table('knx_plan_devices')->where('document_id', $documentId)->delete();
            DB::table('knx_documents')->where('id', $documentId)->delete();
            DB::table('knx_projects')->where('id', $projectId)->delete();
            DB::table('knx_clients')->where('id', $clientId)->delete();
            DB::table('sites')->where('organization_id', $organizationId)->delete();
            DB::table('organizations')->where('id', $organizationId)->delete();
            DB::getPdo()->beginTransaction();
        }
    }

    public function test_a_device_without_symbol_bbox_or_doubts_can_be_stored(): void
    {
        $row = array_replace($this->oldShapeRow(), [
            'symbol_id' => null, 'bbox' => null, 'doubts' => null,
        ]);

        $device = KnxPlanDevice::query()->create(array_replace($row, ['source' => 'manual', 'client_id' => 'abc']));

        $fresh = $device->fresh();
        $this->assertNull($fresh->symbol_id);
        $this->assertNull($fresh->bbox);
        $this->assertNull($fresh->doubts);
        $this->assertSame('manual', $fresh->source);
        $this->assertSame('abc', $fresh->client_id);
    }

    public function test_client_id_is_unique_across_the_table_and_null_is_repeatable(): void
    {
        DB::table('knx_plan_devices')->insert($this->oldShapeRow('D1'));
        DB::table('knx_plan_devices')->insert($this->oldShapeRow('D2'));
        DB::table('knx_plan_devices')->insert(array_replace($this->oldShapeRow('D3'), ['client_id' => 'dup']));

        $this->expectException(QueryException::class);

        DB::table('knx_plan_devices')->insert(array_replace($this->oldShapeRow('D4'), ['page' => 2, 'client_id' => 'dup']));
    }

    public function test_the_page_revision_is_unique_per_document_and_page(): void
    {
        $set = KnxPlanDeviceSet::query()->create([
            'project_id' => $this->document->project_id,
            'document_id' => $this->document->getKey(),
            'page' => 1,
        ]);

        $this->assertSame(0, $set->fresh()->revision);
        $this->assertNotNull($set->organization_id);

        KnxPlanDeviceSet::query()->create([
            'project_id' => $this->document->project_id,
            'document_id' => $this->document->getKey(),
            'page' => 2,
        ]);

        $this->expectException(QueryException::class);

        KnxPlanDeviceSet::query()->create([
            'project_id' => $this->document->project_id,
            'document_id' => $this->document->getKey(),
            'page' => 1,
        ]);
    }

    public function test_down_then_up_keeps_symbol_rows_drops_the_rest_and_restores_ai(): void
    {
        $organizationId = $this->document->project->organization_id;
        $projectId = $this->document->project_id;
        $documentId = $this->document->getKey();
        $clientId = $this->document->project->client_id;
        $migration = $this->migration();

        try {
            DB::table('knx_plan_devices')->insert(array_replace($this->oldShapeRow('D2'), ['doubts' => null]));
            DB::table('knx_plan_devices')->insert(array_replace($this->oldShapeRow('D3'), [
                'symbol_id' => null, 'bbox' => null, 'source' => 'field', 'client_id' => 'f1',
            ]));
            KnxPlanDeviceSet::query()->create([
                'project_id' => $projectId,
                'document_id' => $documentId,
                'page' => 1,
            ]);

            $migration->down();
            $id = DB::table('knx_plan_devices')->insertGetId(array_replace(
                $this->oldShapeRow('D1'),
                ['label' => 'Étage — licht', 'rotation_deg' => -90.25, 'doubts' => '["review"]'],
            ));
            $readRow = fn (): array => (array) DB::table('knx_plan_devices')->where('id', $id)->first();
            $before = $readRow();

            $this->assertFalse(Schema::hasColumn('knx_plan_devices', 'source'));
            $this->assertFalse(Schema::hasColumn('knx_plan_devices', 'client_id'));
            $this->assertFalse(Schema::hasTable('knx_plan_device_sets'));
            $this->assertSame(['D1', 'D2'], DB::table('knx_plan_devices')->orderBy('provisional_id')->pluck('provisional_id')->all());
            $this->assertSame('[]', DB::table('knx_plan_devices')->where('provisional_id', 'D2')->value('doubts'));

            // The restored NOT NULL is real.
            try {
                DB::table('knx_plan_devices')->insert(array_replace($this->oldShapeRow('D9'), ['symbol_id' => null]));
                $this->fail('symbol_id must be NOT NULL again after down().');
            } catch (QueryException) {
                // expected
            }

            $migration->up();

            $after = $readRow();
            $this->assertSame('ai', $after['source']);
            $this->assertNull($after['client_id']);
            unset($after['source'], $after['client_id']);
            $this->assertSame($before, $after);

            $this->assertSame(
                ['ai', 'ai'],
                DB::table('knx_plan_devices')->orderBy('provisional_id')->pluck('source')->all(),
            );
            $this->assertTrue(Schema::hasTable('knx_plan_device_sets'));
        } finally {
            if (! Schema::hasTable('knx_plan_device_sets')) {
                $migration->up();
            }
            DB::table('knx_plan_device_sets')->where('document_id', $documentId)->delete();
            DB::table('knx_plan_devices')->where('document_id', $documentId)->delete();
            DB::table('knx_documents')->where('id', $documentId)->delete();
            DB::table('knx_projects')->where('id', $projectId)->delete();
            DB::table('knx_clients')->where('id', $clientId)->delete();
            DB::table('sites')->where('organization_id', $organizationId)->delete();
            DB::table('organizations')->where('id', $organizationId)->delete();
            DB::getPdo()->beginTransaction();
        }
    }
}
