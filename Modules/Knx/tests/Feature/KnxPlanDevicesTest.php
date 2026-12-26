<?php

declare(strict_types=1);

namespace Modules\Knx\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Knx\Database\Seeders\KnxDemoSeeder;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxPlanAnalysis;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Models\KnxProject;
use Tests\TestCase;

/**
 * The KNX devices of a plan page (KNX-48, plano IA v2, provisional contract §4): GET the
 * page's set, PUT replaces it atomically, scoped to organization, project and document.
 */
final class KnxPlanDevicesTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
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
            'doubts' => ['no_legend_entry'],
            'analysisId' => null,
        ], $overrides);
    }

    /** A device born in the field (KNX-68): no symbol, no bbox, a client id. */
    private function fieldRow(KnxDocument $document, string $provisionalId = 'D7', array $overrides = []): KnxPlanDevice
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
            'bbox' => null,
            'symbol_id' => null,
            'label' => 'Veld',
            'status' => 'proposed',
            'source' => 'field',
            'client_id' => 'client-field-1',
            'doubts' => [],
        ], $overrides));
    }

    public function test_a_manual_device_needs_no_symbol_nor_bbox_and_reads_back_as_manual(): void
    {
        $document = $this->document();
        $manual = ['source' => 'manual', 'symbolId' => null, 'bbox' => null];
        $absent = $this->device('D2', ['source' => 'manual']);
        unset($absent['symbolId'], $absent['bbox'], $absent['doubts']);

        $put = $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1', $manual), $absent]])->assertOk();
        $get = $this->getJson($this->url($document, '?page=1'))->assertOk();

        foreach ([$put, $get] as $response) {
            $list = $response->json('devices');
            $this->assertSame(['manual', 'manual'], array_column($list, 'source'));
            $this->assertSame([null, null], array_column($list, 'symbolId'));
            $this->assertSame([null, null], array_column($list, 'bbox'));
            $this->assertSame([['no_legend_entry'], []], array_column($list, 'doubts'));
        }
    }

    public function test_ai_and_template_devices_still_require_symbol_and_bbox(): void
    {
        $document = $this->document();

        foreach (['ai', 'template', null] as $source) {
            $base = $source === null ? [] : ['source' => $source];
            foreach (['symbolId', 'bbox'] as $key) {
                $device = $this->device('D1', $base);
                unset($device[$key]);
                $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D5'), $device]])
                    ->assertUnprocessable()->assertJsonValidationErrors("devices.1.{$key}");
                $device[$key] = null;
                $this->putJson($this->url($document), ['page' => 1, 'devices' => [$device]])
                    ->assertUnprocessable()->assertJsonValidationErrors("devices.0.{$key}");
            }
        }
        $this->assertSame(0, KnxPlanDevice::query()->count());
    }

    public function test_an_unknown_source_and_a_new_field_source_are_refused(): void
    {
        $document = $this->document();

        foreach (['robot', 'field'] as $source) {
            $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1'), $this->device('D2', ['source' => $source])]])
                ->assertUnprocessable()->assertJsonValidationErrors('devices.1.source');
        }
        $this->assertSame(0, KnxPlanDevice::query()->count());
    }

    public function test_a_put_without_source_stores_ai_and_old_rows_read_as_ai(): void
    {
        $document = $this->document();
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1')]])->assertOk()
            ->assertJsonPath('devices.0.source', 'ai');
        $this->assertSame('ai', KnxPlanDevice::query()->where('provisional_id', 'D1')->sole()->source);

        // A row written without a source (the pre-KNX-68 shape) reads through the column default.
        $old = KnxPlanDevice::query()->create([
            'project_id' => $document->project_id, 'document_id' => $document->getKey(), 'page' => 2,
            'document_revision' => 'Rev. C', 'provisional_id' => 'D1', 'type' => 'bord', 'nx' => 0.1, 'ny' => 0.1,
            'bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1], 'symbol_id' => 's1', 'status' => 'proposed',
        ]);
        $this->assertNotNull($old->getKey());
        $this->getJson($this->url($document, '?page=2'))->assertOk()->assertJsonPath('devices.0.source', 'ai');
    }

    public function test_resending_a_field_device_keeps_its_source_and_client_id(): void
    {
        $document = $this->document();
        $this->fieldRow($document, 'D7');

        $resent = $this->device('D7', ['source' => 'field', 'symbolId' => null, 'bbox' => null, 'type' => 'bord', 'nx' => 0.7, 'status' => 'confirmed', 'label' => 'Kantoor']);
        $noSource = $this->device('D8', ['source' => 'manual', 'symbolId' => null, 'bbox' => null]);
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$resent, $noSource]])->assertOk();

        $row = KnxPlanDevice::query()->where('provisional_id', 'D7')->sole();
        $this->assertSame('field', $row->source);
        $this->assertSame('client-field-1', $row->client_id);
        $this->assertSame('confirmed', $row->status);
        $this->assertSame('bord', $row->type);
        $this->assertSame('Kantoor', $row->label);
        $this->assertEquals(0.7, $row->nx);
        $this->assertSame(1, KnxPlanDevice::query()->where('provisional_id', 'D7')->count());
    }

    private function resendRejectedInField(string $source, string $newStatus): KnxPlanDevice
    {
        $document = $this->document();
        $overrides = ['status' => 'rejected', 'rejected_in_field' => true];
        if ($source === 'field') {
            $this->fieldRow($document, 'D7', $overrides);
            $body = $this->device('D7', ['source' => 'field', 'symbolId' => null, 'bbox' => null, 'status' => $newStatus]);
        } else {
            KnxPlanDevice::query()->create([
                'project_id' => $document->project_id, 'document_id' => $document->getKey(), 'page' => 1,
                'provisional_id' => 'D7', 'type' => 'pushbutton', 'nx' => 0.5, 'ny' => 0.5,
                'bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1], 'symbol_id' => 's1',
                'status' => 'rejected', 'source' => $source, 'doubts' => [], 'rejected_in_field' => true,
            ]);
            $body = $this->device('D7', ['source' => $source, 'status' => $newStatus]);
        }

        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$body]])->assertOk();

        return KnxPlanDevice::query()->where('provisional_id', 'D7')->sole();
    }

    public function test_a_put_resending_a_device_still_rejected_keeps_the_rejected_in_field_marker(): void
    {
        foreach (['ai', 'field'] as $source) {
            $row = $this->resendRejectedInField($source, 'rejected');
            $this->assertTrue($row->rejected_in_field, $source);
            $this->assertSame('rejected', $row->status);
            KnxPlanDevice::query()->delete();
        }
    }

    public function test_a_put_changing_the_status_of_a_field_rejected_device_clears_the_marker(): void
    {
        foreach (['ai', 'field'] as $source) {
            foreach (['proposed', 'confirmed'] as $status) {
                $row = $this->resendRejectedInField($source, $status);
                $this->assertFalse($row->rejected_in_field, "{$source} {$status}");
                $this->assertSame($status, $row->status);
                KnxPlanDevice::query()->delete();
            }
        }
    }

    public function test_a_device_the_office_creates_never_has_the_marker_and_the_body_cannot_set_it(): void
    {
        $document = $this->document();

        $response = $this->putJson($this->url($document), ['page' => 1, 'devices' => [
            $this->device('D1', ['status' => 'rejected', 'rejectedInField' => true, 'rejected_in_field' => true]),
        ]])->assertOk();

        $this->assertFalse(KnxPlanDevice::query()->sole()->rejected_in_field);
        $response->assertJsonPath('devices.0.rejectedInField', false);
    }

    public function test_the_office_reads_the_marker_of_a_device_rejected_in_the_field(): void
    {
        $document = $this->document();
        $this->fieldRow($document, 'D7', ['status' => 'rejected', 'rejected_in_field' => true]);

        $this->getJson($this->url($document, '?page=1'))->assertOk()
            ->assertJsonPath('devices.0.rejectedInField', true)
            ->assertJsonPath('devices.0.status', 'rejected');
    }

    public function test_a_put_can_never_turn_a_non_field_device_into_field(): void
    {
        $document = $this->document();
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1')]])->assertOk();

        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1', ['source' => 'field', 'symbolId' => null, 'bbox' => null])]])
            ->assertUnprocessable()->assertJsonValidationErrors('devices.0.source');
        $this->assertSame('ai', KnxPlanDevice::query()->where('provisional_id', 'D1')->sole()->source);
    }

    public function test_a_field_device_the_put_omits_is_kept_and_other_pages_are_untouched(): void
    {
        $document = $this->document();
        $this->fieldRow($document, 'D7');
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1')]])->assertOk();

        $list = $this->getJson($this->url($document, '?page=1'))->json('devices');
        $this->assertEqualsCanonicalizing(['D1', 'D7'], array_column($list, 'provisionalId'));

        $this->putJson($this->url($document), ['page' => 1, 'devices' => []])->assertOk();
        // KNX-73: the omitted office row D1 is no longer deleted (it is `rejected`); the field row D7 is untouched.
        $this->assertSame(2, KnxPlanDevice::query()->count());
        $this->assertSame('rejected', KnxPlanDevice::query()->where('provisional_id', 'D1')->sole()->status);
        $row = KnxPlanDevice::query()->where('provisional_id', 'D7')->sole();
        $this->assertSame(['field', 'client-field-1', 'proposed'], [$row->source, $row->client_id, $row->status]);
    }

    public function test_mismatched_field_resend_and_rejected_mixed_put(): void
    {
        $document = $this->document();
        $field = $this->fieldRow($document);
        $otherPage = $this->fieldRow($document, 'D7', [
            'page' => 2,
            'client_id' => 'client-field-page-2',
        ])->refresh();
        $otherBefore = $otherPage->getRawOriginal();
        $draft = $this->device('D7', [
            'source' => 'template', 'bbox' => null, 'symbolId' => null,
            'nx' => 0, 'label' => 'Office edit',
        ]);

        $this->putJson($this->url($document), [
            'page' => 1, 'devices' => [$draft, $this->device('D1')],
        ])->assertOk();
        $this->assertSame('field', $field->refresh()->source);
        $this->assertSame('client-field-1', $field->client_id);
        $this->assertSame('Office edit', $field->label);
        $this->assertNull($field->symbol_id);
        $this->assertNull($field->bbox);
        $this->assertSame($otherBefore, $otherPage->refresh()->getRawOriginal());

        $snapshot = static fn () => KnxPlanDevice::query()->orderBy('id')->get()
            ->map(fn (KnxPlanDevice $row) => $row->getRawOriginal())->all();
        $before = $snapshot();
        $this->putJson($this->url($document), [
            'page' => 1,
            'devices' => [
                array_replace($draft, ['label' => 'Must not persist']),
                $this->device('D9', ['source' => 'field']),
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('devices.1.source');
        $this->assertSame($before, $snapshot());
    }

    public function test_keyed_device_input_cannot_bypass_symbol_validation(): void
    {
        $device = $this->device();
        unset($device['symbolId'], $device['bbox']);

        $this->putJson($this->url($this->document()), [
            'page' => 1, 'devices' => ['row' => $device],
        ])->assertUnprocessable();
        $this->assertSame(0, KnxPlanDevice::query()->count());
    }

    public function test_a_null_source_is_refused(): void
    {
        $document = $this->document();

        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1'), $this->device('D2', ['source' => null])]])
            ->assertUnprocessable()->assertJsonValidationErrors('devices.1.source');
        $this->assertSame(0, KnxPlanDevice::query()->count());
    }

    private function rawDeviceSnapshot(): string
    {
        return serialize(DB::table('knx_plan_devices')->orderBy('id')->get()->all());
    }

    public function test_json_objects_are_not_device_lists_and_leave_rows_unchanged(): void
    {
        $url = $this->url($this->document());
        $this->putJson($url, ['page' => 1, 'devices' => [$this->device()]])->assertOk();
        $before = $this->rawDeviceSnapshot();

        foreach ([new \stdClass, (object) [$this->device('D2')]] as $object) {
            $this->putJson($url, ['page' => 1, 'devices' => $object])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('devices');
            $this->assertSame($before, $this->rawDeviceSnapshot());
        }
    }

    public function test_office_round_trip_preserves_field_identity_and_scope(): void
    {
        $document = $this->document();
        $field = $this->fieldRow($document);
        $omitted = $this->fieldRow($document, 'D8', ['client_id' => 'omitted'])->refresh();
        $sibling = KnxDocument::factory()->create(['project_id' => $document->project_id]);
        $foreignOrg = Organization::factory()->create(['slug' => 'foreign-device-probe']);
        $foreignProject = KnxProject::factory()->create(['organization_id' => $foreignOrg->id]);
        $foreign = KnxDocument::factory()->create(['project_id' => $foreignProject->id]);

        $untouched = [
            $omitted,
            $this->fieldRow($document, 'D7', ['page' => 2, 'client_id' => 'other-page'])->refresh(),
            $this->fieldRow($sibling, 'D7', ['client_id' => 'other-document'])->refresh(),
            $this->fieldRow($foreign, 'D7', ['client_id' => 'other-org', 'organization_id' => $foreignOrg->id])->refresh(),
        ];
        $before = array_map(fn (KnxPlanDevice $row) => $row->getRawOriginal(), $untouched);

        $drafts = [
            $this->device('D1', ['source' => 'ai']),
            $this->device('D2', ['source' => 'template']),
            $this->device('D3', ['source' => 'manual', 'symbolId' => null, 'bbox' => null]),
            $this->device('D7', ['source' => 'field', 'symbolId' => null, 'bbox' => null]),
        ];
        unset($drafts[2]['doubts']);
        $url = $this->url($document);
        $this->putJson($url, ['page' => 1, 'devices' => $drafts])->assertOk();

        $drafts[3]['source'] = 'template';
        $drafts[3]['label'] = 'Edited';
        $put = $this->putJson($url, ['page' => 1, 'devices' => $drafts])->assertOk();
        $get = $this->getJson($this->url($document, '?page=1'))->assertOk();
        $this->assertSame($put->getContent(), $get->getContent());

        $rows = array_column($get->json('devices'), null, 'provisionalId');
        $this->assertSame('ai', $rows['D1']['source']);
        $this->assertSame('template', $rows['D2']['source']);
        $this->assertSame(['manual', null, null, []], [
            $rows['D3']['source'], $rows['D3']['symbolId'], $rows['D3']['bbox'], $rows['D3']['doubts'],
        ]);
        $this->assertSame([(string) $field->id, 'field', 'Edited'], [
            $rows['D7']['id'], $rows['D7']['source'], $rows['D7']['label'],
        ]);
        $this->assertSame('client-field-1', $field->refresh()->client_id);
        $this->assertSame($before, array_map(
            fn (KnxPlanDevice $row) => $row->refresh()->getRawOriginal(), $untouched,
        ));
    }

    public function test_failed_second_insert_rolls_back_delete_and_first_insert(): void
    {
        $document = $this->document();
        $this->fieldRow($document);
        $url = $this->url($document);
        $this->putJson($url, ['page' => 1, 'devices' => [$this->device()]])->assertOk();
        $before = $this->rawDeviceSnapshot();

        KnxPlanDevice::creating(static function (KnxPlanDevice $row): void {
            if ($row->provisional_id === 'D3') {
                $row->client_id = 'client-field-1';
            }
        });

        try {
            $this->putJson($url, [
                'page' => 1, 'devices' => [$this->device('D2'), $this->device('D3')],
            ])->assertStatus(500);
            $this->assertSame($before, $this->rawDeviceSnapshot());
        } finally {
            // Also drops the tenant hook booted on the model: re-boot it for the next test.
            KnxPlanDevice::flushEventListeners();
            KnxPlanDevice::clearBootedModels();
        }
    }

    public function test_raw_non_array_devices_leave_rows_byte_identical(): void
    {
        $document = $this->document();
        $url = $this->url($document);
        $this->fieldRow($document);
        $this->putJson($url, ['page' => 1, 'devices' => [$this->device()]])->assertOk();
        $before = $this->rawDeviceSnapshot();
        $item = json_encode($this->device('D2'), JSON_THROW_ON_ERROR);

        foreach (['{}', '{"0":'.$item.'}', 'null'] as $raw) {
            $response = $this->call('PUT', $url, [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ], '{"page":1,"devices":'.$raw.'}');

            $response->assertUnprocessable()->assertJsonValidationErrors('devices');
            $this->assertSame(['devices'], array_keys($response->json('errors')));
            $this->assertSame($before, $this->rawDeviceSnapshot());
        }
    }

    public function test_legacy_device_mapping_is_unchanged_apart_from_source(): void
    {
        $document = $this->document();
        $url = $this->url($document);
        $employeeId = User::query()->where('email', 'lien.smet@electrobertels.be')->sole()->id;
        $officeId = DB::table('knx_employees')->where('user_id', $employeeId)->value('id');

        $this->travelTo(now()->setDate(2026, 3, 4)->setTime(12, 34, 56), function () use ($document, $url, $officeId): void {
            $draft = $this->device('D81');
            $put = $this->putJson($url, ['page' => 1, 'devices' => [$draft]])->assertOk();
            $row = KnxPlanDevice::query()->sole();
            $this->assertSame('ai', $row->source);
            $this->assertNull($row->client_id);
            $this->assertEquals([
                $document->organization_id, $document->project_id, $document->id, 1, 'Rev. C',
                'D81', 'pushbutton', 0.41, 0.22, $draft['bbox'], 90.0, 's123', 'S1', 'proposed',
                ['no_legend_entry'], null, $officeId, '2026-03-04 12:34:56', '2026-03-04 12:34:56',
            ], [
                $row->organization_id, $row->project_id, $row->document_id, $row->page, $row->document_revision,
                $row->provisional_id, $row->type, $row->nx, $row->ny, $row->bbox, $row->rotation_deg,
                $row->symbol_id, $row->label, $row->status, $row->doubts, $row->analysis_id,
                $row->updated_by_employee_id, $row->getRawOriginal('created_at'), $row->getRawOriginal('updated_at'),
            ]);
            $put->assertExactJson(['devicesRevision' => $put->json('devicesRevision'), 'devices' => [[
                'id' => (string) $row->id,
                'source' => 'ai',
                'rejectedInField' => false,
                'restoredInField' => false,
                'updatedAt' => now()->toIso8601String(),
            ] + $draft]]);
            $this->assertSame($put->getContent(), $this->getJson($url)->assertOk()->getContent());
        });
    }

    public function test_kantoor_echo_and_source_override_keep_field_identity(): void
    {
        $document = $this->document();
        $field = $this->fieldRow($document);
        $url = $this->url($document);
        $echo = $this->getJson($url)->assertOk()->json('devices.0');
        $this->assertSame('field', $echo['source']);

        $manual = $this->device('D3', ['source' => 'manual', 'symbolId' => null, 'bbox' => null]);
        unset($manual['doubts']);
        foreach (['field', 'template'] as $source) {
            $drafts = array_map(
                static fn (array $d): array => array_replace($d, ['source' => $d['source'] ?? 'ai']),
                [$this->device(), $this->device('D2', ['source' => 'template']), $manual,
                    array_replace($echo, ['source' => $source, 'label' => $source])],
            );
            $put = $this->putJson($url, ['page' => 1, 'devices' => $drafts])->assertOk();
            $get = $this->getJson($url)->assertOk();
            $this->assertSame($put->getContent(), $get->getContent());
            $rows = array_column($get->json('devices'), null, 'provisionalId');
            $this->assertSame(['ai', 'template'], [$rows['D1']['source'], $rows['D2']['source']]);
            $this->assertSame(['manual', null, null, []], [
                $rows['D3']['source'], $rows['D3']['symbolId'], $rows['D3']['bbox'], $rows['D3']['doubts'],
            ]);
            $this->assertSame([(string) $field->id, 'field', $source], [
                $rows['D7']['id'], $rows['D7']['source'], $rows['D7']['label'],
            ]);
            $this->assertSame('client-field-1', $field->refresh()->client_id);
        }
    }

    public function test_mid_write_failure_rolls_back_the_field_update_too(): void
    {
        $document = $this->document();
        $field = $this->fieldRow($document);
        $url = $this->url($document);
        $this->putJson($url, ['page' => 1, 'devices' => [$this->device()]])->assertOk();
        $before = $this->rawDeviceSnapshot();
        // The controller processes the devices in the validator's order (not the body's), so fail right
        // after the field row's UPDATE statement, whatever was written before it.
        KnxPlanDevice::updated(function (KnxPlanDevice $row) use ($field): void {
            if ($row->provisional_id === 'D7') {
                $this->assertSame('Changed inside transaction', DB::table('knx_plan_devices')->where('id', $field->id)->value('label'));
                throw new \RuntimeException('Forced mid-write failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            try {
                $this->putJson($url, ['page' => 1, 'devices' => [
                    $this->device('D7', ['source' => 'field', 'label' => 'Changed inside transaction', 'symbolId' => null, 'bbox' => null]),
                    $this->device('D2'),
                    $this->device('D3'),
                ]]);
                $this->fail('Expected the injected failure.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Forced mid-write failure', $e->getMessage());
            }
            $this->assertSame($before, $this->rawDeviceSnapshot());
        } finally {
            // Drops the hook and the tenant hook booted on the model: re-boot it for the next test.
            KnxPlanDevice::flushEventListeners();
            KnxPlanDevice::clearBootedModels();
        }
    }

    public function test_the_devices_endpoints_require_authentication(): void
    {
        $document = $this->document();
        $this->app['auth']->forgetGuards();

        $this->getJson($this->url($document))->assertUnauthorized();
        $this->putJson($this->url($document), ['page' => 1, 'devices' => []])->assertUnauthorized();
    }

    public function test_a_page_without_devices_is_an_empty_list(): void
    {
        $document = $this->document();

        $this->getJson($this->url($document, '?page=1'))->assertOk()->assertExactJson(['devicesRevision' => '0', 'devices' => []]);
        $this->getJson($this->url($document))->assertOk()->assertExactJson(['devicesRevision' => '0', 'devices' => []]);
    }

    public function test_put_then_get_returns_the_devices_with_the_contract_shape(): void
    {
        $document = $this->document();
        $analysis = KnxPlanAnalysis::query()->create([
            'project_id' => $document->project_id, 'document_id' => $document->getKey(), 'page' => 1,
            'provider' => 'synthetic', 'schema_version' => 'plan-analysis/2', 'proposal' => [],
        ]);
        $devices = [
            $this->device('D1', ['analysisId' => (string) $analysis->getKey()]),
            $this->device('D2', ['type' => 'bord', 'symbolId' => 's9', 'label' => null, 'rotationDeg' => null, 'status' => 'confirmed', 'doubts' => []]),
        ];

        $put = $this->putJson($this->url($document), ['page' => 1, 'devices' => $devices])->assertOk();
        $get = $this->getJson($this->url($document, '?page=1'))->assertOk();

        foreach ([$put, $get] as $response) {
            $list = $response->json('devices');
            $this->assertSame(['devicesRevision', 'devices'], array_keys($response->json()));
            $this->assertSame(
                ['id', 'provisionalId', 'type', 'nx', 'ny', 'bbox', 'rotationDeg', 'symbolId', 'label', 'status', 'source', 'rejectedInField', 'restoredInField', 'doubts', 'analysisId', 'updatedAt'],
                array_keys($list[0]),
            );
            $this->assertSame(['D1', 'D2'], array_column($list, 'provisionalId'));
            $this->assertEquals($devices[0]['bbox'], $list[0]['bbox']);
            $this->assertEquals([90, null], array_column($list, 'rotationDeg'));
            $this->assertSame(['S1', null], array_column($list, 'label'));
            $this->assertSame(['proposed', 'confirmed'], array_column($list, 'status'));
            $this->assertSame([['no_legend_entry'], []], array_column($list, 'doubts'));
            $this->assertSame([(string) $analysis->getKey(), null], array_column($list, 'analysisId'));
            $this->assertIsString($list[0]['id']);
            $this->assertNotNull($list[0]['updatedAt']);
        }
        $row = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame('Rev. C', $row->document_revision);
        $this->assertSame($document->project_id, $row->project_id);
        $this->assertNotNull($row->updated_by_employee_id);
    }

    // KNX-73: the PUT no longer hard-deletes. This test used to pin deletion (a dropped device was gone,
    // an empty list cleared the page); it now pins the new contract: dropped -> `rejected`, empty list ->
    // every office row of the page `rejected` (hidden, recoverable), other pages untouched.
    public function test_put_updates_the_page_set_atomically_rejects_the_omitted_and_leaves_other_pages_alone(): void
    {
        $document = $this->document();
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1'), $this->device('D2')]])->assertOk();
        $this->putJson($this->url($document), ['page' => 2, 'devices' => [$this->device('D1', ['symbolId' => 's5'])]])->assertOk();

        // The same provisional ids come back updated; the dropped one stays, rejected.
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1', ['type' => 'detector_360', 'status' => 'confirmed'])]])->assertOk();

        $page1 = $this->getJson($this->url($document, '?page=1'))->json('devices');
        $this->assertSame(['D1', 'D2'], array_column($page1, 'provisionalId'));
        $this->assertSame(['detector_360', 'pushbutton'], array_column($page1, 'type'));
        $this->assertSame(['confirmed', 'rejected'], array_column($page1, 'status'));
        $this->assertSame(['s5'], array_column($this->getJson($this->url($document, '?page=2'))->json('devices'), 'symbolId'));
        $this->assertSame(['proposed'], array_column($this->getJson($this->url($document, '?page=2'))->json('devices'), 'status'));

        // An empty list rejects every office row of the page (there is no DELETE, nothing is removed).
        $put = $this->putJson($this->url($document), ['page' => 1, 'devices' => []])->assertOk();
        $this->assertSame(['D1', 'D2'], array_column($put->json('devices'), 'provisionalId'));
        $this->assertSame(['rejected', 'rejected'], array_column($put->json('devices'), 'status'));
        $this->assertSame(3, KnxPlanDevice::query()->count());
        $this->assertSame(['proposed'], array_column($this->getJson($this->url($document, '?page=2'))->json('devices'), 'status'));
    }

    public function test_a_failing_put_leaves_the_previous_set_untouched(): void
    {
        $document = $this->document();
        $this->putJson($this->url($document), ['page' => 1, 'devices' => [$this->device('D1'), $this->device('D2')]])->assertOk();

        foreach ([
            [$this->device('D1'), $this->device('D1')],                       // provisional id twice
            [$this->device('D9', ['type' => 'lamp'])],
            [$this->device('X9')],
            [$this->device('D9', ['nx' => 1.5])],
            [$this->device('D9', ['bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1]])],
            [$this->device('D9', ['symbolId' => 'x1'])],
            [$this->device('D9', ['status' => 'maybe'])],
            [$this->device('D9', ['doubts' => 'no_legend_entry'])],
            [$this->device('D9', ['rotationDeg' => 'left'])],
            [$this->device('D9', ['analysisId' => '999999'])],               // not an analysis of this document
        ] as $bad) {
            $this->putJson($this->url($document), ['page' => 1, 'devices' => $bad])->assertUnprocessable();
        }
        $this->putJson($this->url($document), ['devices' => []])->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->putJson($this->url($document), ['page' => 1])->assertUnprocessable()->assertJsonValidationErrors('devices');

        $this->assertSame(['D1', 'D2'], array_column($this->getJson($this->url($document, '?page=1'))->json('devices'), 'provisionalId'));
    }

    public function test_the_document_is_resolved_inside_the_project_and_the_organization(): void
    {
        $document = $this->document();

        $this->getJson('/api/v1/knx/projects/C1618/plans/999999/devices')->assertNotFound();
        $this->putJson('/api/v1/knx/projects/C1618/plans/999999/devices', ['page' => 1, 'devices' => []])->assertNotFound();
        $this->getJson("/api/v1/knx/projects/NOPE/plans/{$document->getKey()}/devices")->assertNotFound();
        // A document of another project of the same tenant.
        $this->getJson("/api/v1/knx/projects/239870/plans/{$document->getKey()}/devices")->assertNotFound();

        $other = Organization::factory()->create(['slug' => 'other-devices']);
        $foreignProject = KnxProject::factory()->create(['organization_id' => $other->id, 'code' => 'FOREIGN-DEV']);
        $foreignDocument = KnxDocument::factory()->create(['project_id' => $foreignProject->getKey()]);

        $this->getJson("/api/v1/knx/projects/FOREIGN-DEV/plans/{$foreignDocument->getKey()}/devices")->assertNotFound();
        $this->putJson("/api/v1/knx/projects/FOREIGN-DEV/plans/{$foreignDocument->getKey()}/devices", ['page' => 1, 'devices' => [$this->device()]])->assertNotFound();
        $this->assertSame(0, KnxPlanDevice::query()->count());
    }

    public function test_the_devices_endpoints_refuse_a_field_account(): void
    {
        $document = $this->document();

        $this->actingAs(
            User::query()->where('email', 'jan.van.dyck@electrobertels.be')->sole(),
            'sanctum',
        );

        $this->getJson($this->url($document))->assertUnauthorized();
        $this->putJson($this->url($document), ['page' => 1, 'devices' => []])->assertUnauthorized();
    }
}
