<?php

declare(strict_types=1);

namespace Modules\Knx\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Knx\Database\Seeders\KnxDemoSeeder;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Models\KnxProject;
use Tests\TestCase;

/**
 * KNX-73 — the office PUT never deletes a device: an existing non-field device the body omits
 * becomes `rejected` (hidden, recoverable), exactly like one resent as `rejected` (markers
 * included); resent devices are updated in place (their ids survive); a resent `provisionalId`
 * of a rejected device revives it; the page revision behaves as before.
 */
final class KnxPlanDeviceOmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Organization::factory()->create(['slug' => 'electro-bertels']);

        $this->seed(KnxDemoSeeder::class);

        $this->actingAs(
            User::query()->where('email', 'lien.smet@electrobertels.be')->sole(),
            'sanctum',
        );
    }

    private function document(): KnxDocument
    {
        $project = KnxProject::query()->where('code', 'C1618')->sole();

        return KnxDocument::query()
            ->where('project_id', $project->getKey())
            ->where('name', 'UV_C1618_Gelijkvloers_Wayfinding.pdf')
            ->sole();
    }

    private function url(KnxDocument $document, string $query = ''): string
    {
        return "/api/v1/knx/projects/C1618/plans/{$document->getKey()}/devices{$query}";
    }

    /** @return array<string, mixed> */
    private function device(string $provisionalId = 'D1', array $overrides = []): array
    {
        return array_replace([
            'provisionalId' => $provisionalId,
            'type' => 'pushbutton',
            'nx' => 0.41,
            'ny' => 0.22,
            'bbox' => ['x' => 0.408, 'y' => 0.217, 'w' => 0.006, 'h' => 0.006],
            'rotationDeg' => 90,
            'symbolId' => 's123',
            'label' => 'S1',
            'status' => 'proposed',
            'doubts' => [],
            'analysisId' => null,
        ], $overrides);
    }

    /** A row straight in the table (any source/status/marker), bypassing the API. */
    private function seedRow(KnxDocument $document, string $provisionalId, array $overrides = []): KnxPlanDevice
    {
        return KnxPlanDevice::query()->create(array_replace([
            'project_id' => $document->project_id,
            'document_id' => $document->getKey(),
            'page' => 1,
            'document_revision' => $document->revision,
            'provisional_id' => $provisionalId,
            'type' => 'pushbutton',
            'nx' => 0.5,
            'ny' => 0.5,
            'bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.01, 'h' => 0.01],
            'symbol_id' => 's1',
            'label' => 'Seed',
            'status' => 'proposed',
            'source' => 'ai',
            'doubts' => [],
        ], $overrides));
    }

    private function revision(KnxDocument $document, int $page = 1): string
    {
        return $this->getJson($this->url($document, "?page={$page}"))->assertOk()->json('devicesRevision');
    }

    private function putDevices(KnxDocument $document, array $devices, array $extra = [], int $page = 1)
    {
        return $this->putJson($this->url($document), ['page' => $page, 'devices' => $devices] + $extra);
    }

    private function rawSnapshot(): string
    {
        return serialize([
            DB::table('knx_plan_devices')->orderBy('id')->get()->all(),
            DB::table('knx_plan_device_sets')->orderBy('id')->get()->all(),
        ]);
    }

    public function test_an_omitted_office_device_stays_in_the_database_as_rejected(): void
    {
        $document = $this->document();
        $this->putDevices($document, [
            $this->device('D1'),
            $this->device('D2', ['status' => 'confirmed']),
            $this->device('D3', ['source' => 'manual', 'symbolId' => null, 'bbox' => null]),
        ])->assertOk();
        $this->assertSame(3, KnxPlanDevice::query()->count());

        $put = $this->putDevices($document, [$this->device('D1')])->assertOk();
        $get = $this->getJson($this->url($document, '?page=1'))->assertOk();

        $this->assertSame(3, KnxPlanDevice::query()->count(), 'nothing is hard-deleted');
        foreach ([$put, $get] as $response) {
            $statuses = array_column($response->json('devices'), 'status', 'provisionalId');
            $this->assertSame(['D1' => 'proposed', 'D2' => 'rejected', 'D3' => 'rejected'], $statuses);
        }
        $this->assertSame('ai', KnxPlanDevice::query()->where('provisional_id', 'D2')->sole()->source);
        $this->assertSame('manual', KnxPlanDevice::query()->where('provisional_id', 'D3')->sole()->source);
    }

    public function test_an_empty_list_rejects_every_office_device_and_keeps_the_field_ones(): void
    {
        $document = $this->document();
        $this->seedRow($document, 'D1');
        $this->seedRow($document, 'D2', ['status' => 'confirmed', 'source' => 'template']);
        $field = $this->seedRow($document, 'D7', [
            'source' => 'field', 'client_id' => 'client-field-1', 'bbox' => null, 'symbol_id' => null,
        ]);

        $put = $this->putDevices($document, [])->assertOk();

        $this->assertSame(
            ['D1' => 'rejected', 'D2' => 'rejected', 'D7' => 'proposed'],
            array_column($put->json('devices'), 'status', 'provisionalId'),
        );
        $this->assertSame(3, KnxPlanDevice::query()->count());
        $this->assertSame(['proposed', 'field', 'client-field-1'], [
            $field->refresh()->status, $field->source, $field->client_id,
        ]);
    }

    public function test_an_omitted_device_follows_the_marker_rule_of_a_resent_rejected_one(): void
    {
        $document = $this->document();
        $this->seedRow($document, 'D1', ['status' => 'rejected', 'rejected_in_field' => true]);
        $this->seedRow($document, 'D2', ['status' => 'proposed', 'restored_in_field' => true]);
        $this->seedRow($document, 'D3', ['status' => 'confirmed']);
        $this->seedRow($document, 'D4', ['status' => 'rejected']);

        $this->putDevices($document, [])->assertOk();

        $row = fn (string $id): KnxPlanDevice => KnxPlanDevice::query()->where('provisional_id', $id)->sole();
        $this->assertSame(['rejected', true, false], [$row('D1')->status, $row('D1')->rejected_in_field, $row('D1')->restored_in_field]);
        $this->assertSame(['rejected', false, false], [$row('D2')->status, $row('D2')->rejected_in_field, $row('D2')->restored_in_field]);
        $this->assertSame(['rejected', false, false], [$row('D3')->status, $row('D3')->rejected_in_field, $row('D3')->restored_in_field]);
        $this->assertSame(['rejected', false, false], [$row('D4')->status, $row('D4')->rejected_in_field, $row('D4')->restored_in_field]);

        // The same outcome as resending them as `rejected`.
        $this->seedRow($document, 'D5', ['status' => 'rejected', 'rejected_in_field' => true]);
        $this->seedRow($document, 'D6', ['status' => 'proposed', 'restored_in_field' => true]);
        $this->putDevices($document, [$this->device('D5', ['status' => 'rejected']), $this->device('D6', ['status' => 'rejected'])])->assertOk();
        $this->assertSame([true, false], [$row('D5')->rejected_in_field, $row('D5')->restored_in_field]);
        $this->assertSame([false, false], [$row('D6')->rejected_in_field, $row('D6')->restored_in_field]);
    }

    public function test_resent_devices_keep_their_database_id(): void
    {
        $document = $this->document();
        $first = $this->putDevices($document, [$this->device('D1'), $this->device('D2'), $this->device('D3')])->assertOk();
        $ids = array_column($first->json('devices'), 'id', 'provisionalId');

        $second = $this->putDevices($document, [
            $this->device('D3', ['label' => 'Three', 'type' => 'bord']),
            $this->device('D1', ['label' => 'One', 'status' => 'confirmed']),
        ])->assertOk();

        $byProvisional = array_column($second->json('devices'), null, 'provisionalId');
        $this->assertSame(
            ['D1' => $ids['D1'], 'D2' => $ids['D2'], 'D3' => $ids['D3']],
            array_column($second->json('devices'), 'id', 'provisionalId'),
        );
        $this->assertSame(['One', 'confirmed'], [$byProvisional['D1']['label'], $byProvisional['D1']['status']]);
        $this->assertSame(['Three', 'bord'], [$byProvisional['D3']['label'], $byProvisional['D3']['type']]);
        $this->assertSame('rejected', $byProvisional['D2']['status']);
        $this->assertSame(3, KnxPlanDevice::query()->count());
    }

    /** @return array<string, array{0: string}> */
    public static function revivingStatuses(): array
    {
        return ['as proposed' => ['proposed'], 'as confirmed' => ['confirmed']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('revivingStatuses')]
    public function test_resending_a_rejected_provisional_id_revives_it_with_the_sent_status(string $status): void
    {
        $document = $this->document();
        $this->putDevices($document, [$this->device('D1'), $this->device('D2')])->assertOk();
        $id = KnxPlanDevice::query()->where('provisional_id', 'D2')->sole()->getKey();
        $this->putDevices($document, [$this->device('D1')])->assertOk(); // D2 omitted -> rejected
        $this->assertSame('rejected', KnxPlanDevice::query()->findOrFail($id)->status);

        $put = $this->putDevices($document, [$this->device('D1'), $this->device('D2', ['status' => $status, 'label' => 'Back'])])->assertOk();

        $revived = KnxPlanDevice::query()->findOrFail($id);
        $this->assertSame([$status, 'Back'], [$revived->status, $revived->label]);
        $this->assertSame(
            ['D1' => 'proposed', 'D2' => $status],
            array_column($put->json('devices'), 'status', 'provisionalId'),
        );
        $this->assertSame(2, KnxPlanDevice::query()->count());
    }

    public function test_reviving_a_device_rejected_in_the_field_clears_its_marker(): void
    {
        $document = $this->document();
        $row = $this->seedRow($document, 'D1', ['status' => 'rejected', 'rejected_in_field' => true]);

        $this->putDevices($document, [$this->device('D1', ['status' => 'confirmed'])])->assertOk();

        $row->refresh();
        $this->assertSame(['confirmed', false, false], [$row->status, $row->rejected_in_field, $row->restored_in_field]);
    }

    public function test_an_accepted_put_that_omits_devices_bumps_the_revision_exactly_once(): void
    {
        $document = $this->document();
        $this->putDevices($document, [$this->device('D1'), $this->device('D2'), $this->device('D3')])->assertOk();
        $base = $this->revision($document);

        $put = $this->putDevices($document, [$this->device('D1')], ['baseRevision' => $base])->assertOk();

        $this->assertSame((string) ((int) $base + 1), $put->json('devicesRevision'));
        $this->assertSame($put->json('devicesRevision'), $this->revision($document));
    }

    public function test_a_stale_base_revision_still_409s_and_rejects_nothing(): void
    {
        $document = $this->document();
        $this->putDevices($document, [$this->device('D1'), $this->device('D2')])->assertOk();
        $stale = $this->revision($document);
        $this->putDevices($document, [$this->device('D1'), $this->device('D2')])->assertOk(); // moves the revision on
        $before = $this->rawSnapshot();

        $this->putDevices($document, [], ['baseRevision' => $stale])->assertStatus(409);

        $this->assertSame($before, $this->rawSnapshot());
        $this->assertSame(['proposed', 'proposed'], KnxPlanDevice::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_422_rejects_nothing_and_does_not_bump(): void
    {
        $document = $this->document();
        $this->putDevices($document, [$this->device('D1'), $this->device('D2')])->assertOk();
        $before = $this->rawSnapshot();
        $revision = $this->revision($document);

        $this->putDevices($document, [$this->device('D1', ['nx' => 7])])->assertUnprocessable();

        $this->assertSame($before, $this->rawSnapshot());
        $this->assertSame($revision, $this->revision($document));
    }

    public function test_omission_is_per_page_and_per_document(): void
    {
        $document = $this->document();
        $sibling = KnxDocument::factory()->create(['project_id' => $document->project_id]);
        $this->putDevices($document, [$this->device('D1')])->assertOk();
        $this->putDevices($document, [$this->device('D1')], [], 2)->assertOk();
        $this->putJson("/api/v1/knx/projects/C1618/plans/{$sibling->getKey()}/devices", ['page' => 1, 'devices' => [$this->device('D1')]])->assertOk();

        $this->putDevices($document, [])->assertOk();

        $this->assertSame(
            [[1, 'rejected'], [2, 'proposed']],
            KnxPlanDevice::query()->where('document_id', $document->getKey())->orderBy('page')->get()
                ->map(fn (KnxPlanDevice $row): array => [$row->page, $row->status])->all(),
        );
        $this->assertSame('proposed', KnxPlanDevice::query()->where('document_id', $sibling->getKey())->sole()->status);
    }
}
