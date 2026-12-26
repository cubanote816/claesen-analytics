<?php

declare(strict_types=1);

namespace Modules\Knx\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
 * KNX-68 B6 (S6): the field plan model carries the page's KNX devices the field may see —
 * confirmed ones of any origin, the field's own proposals and every device rejected in the
 * field — plus the page's `devicesRevision`.
 */
final class KnxFieldPlanModelDevicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['slug' => 'electro-bertels']);

        $this->seed(KnxDemoSeeder::class);

        $employee = KnxEmployee::query()->where('name', 'Jan Van Dyck')->sole();
        KnxPlanningAssignment::updateOrCreate(
            ['employee_id' => $employee->getKey(), 'date' => now()->toDateString()],
            ['project_id' => KnxProject::query()->where('code', 'C1618')->sole()->getKey()],
        );

        $this->actingAs($this->fieldUser(), 'sanctum');
    }

    private function fieldUser(): User
    {
        return User::query()->where('email', 'jan.van.dyck@electrobertels.be')->sole();
    }

    private function officeUser(): User
    {
        return User::query()->where('email', 'lien.smet@electrobertels.be')->sole();
    }

    private function document(): KnxDocument
    {
        $project = KnxProject::query()->where('code', 'C1618')->sole();

        return KnxDocument::query()->where('project_id', $project->getKey())->orderBy('id')->firstOrFail();
    }

    private function modelUrl(KnxDocument $document, int $page = 1): string
    {
        return "/api/v1/knx/field/projects/C1618/plans/{$document->getKey()}/model?page={$page}";
    }

    private function fieldDevicesUrl(KnxDocument $document, string $suffix = ''): string
    {
        return "/api/v1/knx/field/projects/C1618/plans/{$document->getKey()}/devices{$suffix}?page=1";
    }

    /** @param  array<string, mixed>  $overrides */
    private function seedDevice(KnxDocument $document, string $provisionalId, string $source, string $status, array $overrides = []): KnxPlanDevice
    {
        $geometry = in_array($source, ['ai', 'template'], true)
            ? ['symbol_id' => 's7', 'bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.01, 'h' => 0.01]]
            : ['symbol_id' => null, 'bbox' => null];

        return KnxPlanDevice::query()->create(array_replace([
            'project_id' => $document->project_id,
            'document_id' => $document->getKey(),
            'page' => 1,
            'provisional_id' => $provisionalId,
            'type' => 'pushbutton',
            'nx' => 0.5,
            'ny' => 0.5,
            'status' => $status,
            'source' => $source,
            'doubts' => [],
        ] + $geometry, $overrides));
    }

    public function test_the_model_returns_only_the_devices_the_field_may_see_in_provisional_order(): void
    {
        $document = $this->document();
        $other = KnxDocument::factory()->create(['project_id' => $document->project_id]);

        $this->seedDevice($document, 'D10', 'ai', 'confirmed');
        $this->seedDevice($document, 'D1', 'template', 'confirmed', ['rotation_deg' => 90.5, 'label' => 'S1']);
        $this->seedDevice($document, 'D2', 'ai', 'proposed');          // office proposal: hidden
        $this->seedDevice($document, 'D3', 'ai', 'rejected');          // office-rejected: hidden
        $this->seedDevice($document, 'D4', 'field', 'proposed');       // field proposal: shown
        $this->seedDevice($document, 'D5', 'manual', 'confirmed');     // confirmed manual: shown
        $this->seedDevice($document, 'D9', 'ai', 'confirmed', ['page' => 2]);   // other page
        $this->seedDevice($other, 'D1', 'ai', 'confirmed');            // other document

        // The field rejects the confirmed manual device: it stays visible, as rejected.
        $this->patchJson($this->fieldDevicesUrl($document, '/D5'), ['status' => 'rejected'])->assertOk();

        $devices = $this->getJson($this->modelUrl($document))->assertOk()->json('devices');

        $this->assertSame(['D1', 'D4', 'D5', 'D10'], array_column($devices, 'provisionalId'));
        $byId = array_column($devices, null, 'provisionalId');
        $this->assertSame([
            'provisionalId' => 'D1',
            'type' => 'pushbutton',
            'nx' => 0.5,
            'ny' => 0.5,
            'rotationDeg' => 90.5, // not a whole number: JSON would turn 90.0 into 90
            'label' => 'S1',
            'source' => 'template',
            'status' => 'confirmed',
        ], $byId['D1']);
        $this->assertSame(['field', 'proposed'], [$byId['D4']['source'], $byId['D4']['status']]);
        $this->assertSame(['manual', 'rejected'], [$byId['D5']['source'], $byId['D5']['status']]);
    }

    public function test_the_model_keeps_its_keys_and_adds_the_devices_revision_shared_with_the_office(): void
    {
        $document = $this->document();
        $this->seedDevice($document, 'D1', 'ai', 'confirmed');

        $model = $this->getJson($this->modelUrl($document))->assertOk()->json();
        $this->assertSame(
            ['documentId', 'revision', 'page', 'pageWidthPt', 'pageHeightPt', 'rooms', 'markers', 'devicesRevision', 'devices'],
            array_keys($model),
        );

        $this->actingAs($this->officeUser(), 'sanctum');
        $office = $this->getJson("/api/v1/knx/projects/C1618/plans/{$document->getKey()}/devices?page=1")
            ->assertOk()->json('devicesRevision');
        $this->assertSame($office, $model['devicesRevision']);

        // A field write moves the revision the model reports.
        $this->actingAs($this->fieldUser(), 'sanctum');
        $this->postJson($this->fieldDevicesUrl($document), [
            'clientId' => 'cccc0000-1111-4222-8333-000000000068',
            'type' => 'detector_360',
            'nx' => 0.3,
            'ny' => 0.4,
        ])->assertCreated();

        $after = $this->getJson($this->modelUrl($document))->assertOk()->json();
        $this->assertNotSame($model['devicesRevision'], $after['devicesRevision']);
        $this->assertSame(['D1', 'D2'], array_column($after['devices'], 'provisionalId'));
    }

    public function test_a_page_without_devices_returns_an_empty_list_and_creates_no_revision_row(): void
    {
        $document = $this->document();

        $model = $this->getJson($this->modelUrl($document, 3))->assertOk()->json();

        $this->assertSame([], $model['devices']);
        $this->assertSame(KnxPlanDeviceSet::INITIAL_REVISION, $model['devicesRevision']);
        $this->assertSame(0, KnxPlanDeviceSet::query()->where('document_id', $document->getKey())->count());
    }

    public function test_auth_is_unchanged(): void
    {
        $document = $this->document();

        $this->getJson('/api/v1/knx/field/projects/C1618/plans/999999/model')->assertNotFound();

        KnxPlanningAssignment::query()->delete();
        $this->getJson($this->modelUrl($document))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson($this->modelUrl($document))->assertUnauthorized();
    }
}
