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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * KNX-68 B5 (S3, S4, S5) — the field adds, rejects and restores plan devices one at a time:
 * `POST|PATCH /field/projects/{code}/plans/{documentId}/devices[/{provisionalId}]?page=N`.
 * Idempotent by `clientId`; every write moves the page's `devicesRevision` so a stale office
 * PUT is refused.
 */
final class KnxFieldPlanDeviceTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'bbbb0000-1111-4222-8333-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['slug' => 'electro-bertels']);

        $this->seed(KnxDemoSeeder::class);

        $this->planToday();
        $this->actingAs($this->fieldUser(), 'sanctum');
    }

    private function fieldUser(string $email = 'jan.van.dyck@electrobertels.be'): User
    {
        return User::query()->where('email', $email)->sole();
    }

    private function officeUser(): User
    {
        return User::query()->where('email', 'lien.smet@electrobertels.be')->sole();
    }

    private function planToday(string $name = 'Jan Van Dyck', string $projectCode = 'C1618'): void
    {
        $employee = KnxEmployee::query()->where('name', $name)->sole();

        KnxPlanningAssignment::updateOrCreate(
            ['employee_id' => $employee->getKey(), 'date' => now()->toDateString()],
            ['project_id' => KnxProject::query()->where('code', $projectCode)->sole()->getKey()],
        );
    }

    private function document(string $code = 'C1618'): KnxDocument
    {
        $project = KnxProject::query()->where('code', $code)->sole();

        return KnxDocument::query()->where('project_id', $project->getKey())->orderBy('id')->firstOrFail();
    }

    private function url(?KnxDocument $document = null, string $suffix = '', string $query = '?page=1', string $code = 'C1618'): string
    {
        $document ??= $this->document();

        return "/api/v1/knx/field/projects/{$code}/plans/{$document->getKey()}/devices{$suffix}{$query}";
    }

    /** @return array<string, mixed> */
    private function body(array $overrides = []): array
    {
        return array_replace([
            'clientId' => self::CLIENT_ID,
            'type' => 'pushbutton',
            'nx' => 0.25,
            'ny' => 0.75,
            'label' => 'Extra knop',
        ], $overrides);
    }

    private function revision(?KnxDocument $document = null, int $page = 1): string
    {
        return KnxPlanDeviceSet::revisionOf($document ?? $this->document(), $page);
    }

    /** @param  array<string, mixed>  $overrides */
    private function seedDevice(string $provisionalId, string $source, string $status, array $overrides = [], int $page = 1): KnxPlanDevice
    {
        $document = $this->document();
        $geometry = in_array($source, ['ai', 'template'], true)
            ? ['symbol_id' => 's7', 'bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.01, 'h' => 0.01]]
            : ['symbol_id' => null, 'bbox' => null];

        return KnxPlanDevice::query()->create(array_replace([
            'project_id' => $document->project_id,
            'document_id' => $document->getKey(),
            'page' => $page,
            'provisional_id' => $provisionalId,
            'type' => 'detector_180',
            'nx' => 0.5,
            'ny' => 0.5,
            'status' => $status,
            'source' => $source,
            'doubts' => [],
        ] + $geometry, $overrides));
    }

    // ------------------------------------------------------------------------- POST

    public function test_a_field_device_is_created_proposed_with_a_server_assigned_provisional_id(): void
    {
        $document = $this->document();
        $before = $this->revision($document);

        $response = $this->postJson($this->url($document), $this->body())->assertCreated();

        $this->assertSame(
            ['provisionalId', 'type', 'nx', 'ny', 'rotationDeg', 'label', 'source', 'status'],
            array_keys($response->json()),
        );
        $response->assertJson([
            'provisionalId' => 'D1',
            'type' => 'pushbutton',
            'nx' => 0.25,
            'ny' => 0.75,
            'rotationDeg' => null,
            'label' => 'Extra knop',
            'source' => 'field',
            'status' => 'proposed',
        ]);

        $row = KnxPlanDevice::query()->where('client_id', self::CLIENT_ID)->sole();
        $this->assertSame('field', $row->source);
        $this->assertSame('proposed', $row->status);
        $this->assertNull($row->symbol_id);
        $this->assertNull($row->bbox);
        $this->assertSame([], $row->doubts);
        $this->assertSame($document->getKey(), $row->document_id);
        $this->assertSame(1, $row->page);
        $this->assertSame($document->project_id, $row->project_id);
        $this->assertNotNull($row->organization_id);
        $this->assertNotSame($before, $this->revision($document), 'the page revision moved');
    }

    public function test_the_provisional_id_is_the_lowest_unused_on_the_page(): void
    {
        $this->seedDevice('D1', 'ai', 'confirmed');
        $this->seedDevice('D3', 'manual', 'rejected');
        // Another page has its own numbering.
        $this->seedDevice('D2', 'ai', 'confirmed', [], 2);

        $this->postJson($this->url(), $this->body(['clientId' => 'c-1']))->assertCreated()->assertJsonPath('provisionalId', 'D2');
        $this->postJson($this->url(), $this->body(['clientId' => 'c-2']))->assertCreated()->assertJsonPath('provisionalId', 'D4');
        $this->postJson($this->url(null, '', '?page=3'), $this->body(['clientId' => 'c-3']))->assertCreated()->assertJsonPath('provisionalId', 'D1');
    }

    public function test_page_defaults_to_one(): void
    {
        $this->postJson($this->url(null, '', ''), $this->body())->assertCreated();

        $this->assertSame(1, KnxPlanDevice::query()->where('client_id', self::CLIENT_ID)->sole()->page);
    }

    public function test_a_replay_of_the_same_client_id_returns_the_original_device_and_bumps_once(): void
    {
        $document = $this->document();
        $first = $this->postJson($this->url($document), $this->body())->assertCreated();
        $afterFirst = $this->revision($document);

        // The retry may even carry other values: the original wins.
        $replay = $this->postJson($this->url($document), $this->body(['type' => 'bord', 'nx' => 0.9, 'label' => 'Otro']))->assertOk();

        $this->assertSame($first->json(), $replay->json());
        $this->assertSame(1, KnxPlanDevice::query()->where('client_id', self::CLIENT_ID)->count());
        $this->assertSame(1, KnxPlanDevice::query()->count());
        $this->assertSame($afterFirst, $this->revision($document), 'the replay did not bump');
        $this->assertSame('1', $afterFirst, 'one write, one bump');
    }

    public function test_a_client_id_already_used_for_another_document_page_or_organization_is_a_422(): void
    {
        $document = $this->document();
        $this->postJson($this->url($document), $this->body())->assertCreated();
        $before = [KnxPlanDevice::query()->count(), $this->revision($document), $this->revision($document, 2)];

        // Another page of the same document.
        $this->postJson($this->url($document, '', '?page=2'), $this->body())
            ->assertStatus(422)
            ->assertJsonPath('errors.clientId.0', __('knx::field.client_id_reused'));

        // Another document of the same project.
        $other = KnxDocument::query()->create([
            'project_id' => $document->project_id,
            'name' => 'second.pdf',
            'kind' => 'Plan',
            'revision' => 'A',
            'uploaded_at' => now()->toDateString(),
        ]);
        $this->postJson($this->url($other), $this->body())
            ->assertStatus(422)
            ->assertJsonPath('errors.clientId.0', __('knx::field.client_id_reused'));

        // Another organization.
        $foreign = Organization::factory()->create(['slug' => 'other-org']);
        KnxPlanDevice::query()->where('client_id', self::CLIENT_ID)->update(['organization_id' => $foreign->getKey()]);
        $this->postJson($this->url($document), $this->body())
            ->assertStatus(422)
            ->assertJsonPath('errors.clientId.0', __('knx::field.client_id_reused'));

        $this->assertSame($before, [KnxPlanDevice::query()->count(), $this->revision($document), $this->revision($document, 2)]);
        $this->assertSame(0, KnxPlanDeviceSet::query()->where('document_id', $other->getKey())->count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidBodies(): array
    {
        return [
            'missing clientId' => [['clientId' => null], 'clientId'],
            'clientId too long' => [['clientId' => str_repeat('a', 65)], 'clientId'],
            'missing type' => [['type' => null], 'type'],
            'unknown type' => [['type' => 'toaster'], 'type'],
            'missing nx' => [['nx' => null], 'nx'],
            'nx above 1' => [['nx' => 1.01], 'nx'],
            'nx negative' => [['nx' => -0.01], 'nx'],
            'ny not numeric' => [['ny' => 'x'], 'ny'],
            'ny above 1' => [['ny' => 2], 'ny'],
            'label too long' => [['label' => str_repeat('a', 256)], 'label'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidBodies')]
    public function test_an_invalid_body_is_a_422_and_writes_nothing(array $overrides, string $key): void
    {
        $document = $this->document();

        $this->postJson($this->url($document), $this->body($overrides))
            ->assertStatus(422)
            ->assertJsonValidationErrors([$key]);

        $this->assertSame(0, KnxPlanDevice::query()->count());
        $this->assertSame('0', $this->revision($document));
        $this->assertSame(0, KnxPlanDeviceSet::query()->count());
    }

    public function test_an_invalid_page_is_a_422(): void
    {
        $this->postJson($this->url(null, '', '?page=0'), $this->body())->assertStatus(422)->assertJsonValidationErrors(['page']);
        $this->postJson($this->url(null, '', '?page=x'), $this->body())->assertStatus(422)->assertJsonValidationErrors(['page']);
        $this->assertSame(0, KnxPlanDevice::query()->count());
    }

    public function test_a_label_is_optional(): void
    {
        $body = $this->body();
        unset($body['label']);

        $this->postJson($this->url(), $body)->assertCreated()->assertJsonPath('label', null);
    }

    public function test_unauthenticated_and_office_tokens_are_refused(): void
    {
        $device = $this->seedDevice('D1', 'ai', 'confirmed');

        $this->app['auth']->forgetGuards();
        $this->postJson($this->url(), $this->body())->assertUnauthorized();
        $this->patchJson($this->url(null, '/D1'), ['status' => 'rejected'])->assertUnauthorized();

        // The office app's token is not a field token.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->officeUser(), 'sanctum');
        $this->postJson($this->url(), $this->body())->assertUnauthorized();
        $this->patchJson($this->url(null, '/D1'), ['status' => 'rejected'])->assertUnauthorized();

        $this->assertSame('confirmed', $device->fresh()->status);
        $this->assertSame(1, KnxPlanDevice::query()->count());
    }

    public function test_a_technician_not_planned_on_the_project_today_is_forbidden(): void
    {
        $device = $this->seedDevice('D1', 'ai', 'confirmed');

        // Mira is planned on 239870, never on C1618.
        $this->app['auth']->forgetGuards();
        $this->planToday('Mira Claes', '239870');
        $this->actingAs($this->fieldUser('mira.claes@electrobertels.be'), 'sanctum');

        $this->postJson($this->url(), $this->body())->assertForbidden();
        $this->patchJson($this->url(null, '/D1'), ['status' => 'rejected'])->assertForbidden();

        $this->assertSame(1, KnxPlanDevice::query()->count());
        $this->assertSame('confirmed', $device->fresh()->status);
        $this->assertSame('0', $this->revision());
    }

    public function test_unknown_project_and_foreign_documents_are_404(): void
    {
        $document = $this->document();
        $this->seedDevice('D1', 'ai', 'confirmed');

        $this->postJson($this->url($document, '', '?page=1', 'NOPE-1'), $this->body())->assertNotFound();
        $this->patchJson($this->url($document, '/D1', '?page=1', 'NOPE-1'), ['status' => 'rejected'])->assertNotFound();

        // A document id that does not exist.
        $missing = new KnxDocument;
        $missing->id = 999999;
        $this->postJson($this->url($missing), $this->body())->assertNotFound();
        $this->patchJson($this->url($missing, '/D1'), ['status' => 'rejected'])->assertNotFound();

        // A document of another project, addressed through C1618.
        $foreign = $this->document('240512');
        $this->assertNotSame($document->project_id, $foreign->project_id);
        $this->postJson($this->url($foreign), $this->body())->assertNotFound();
        $this->patchJson($this->url($foreign, '/D1'), ['status' => 'rejected'])->assertNotFound();

        $this->assertSame(1, KnxPlanDevice::query()->count());
        $this->assertSame(0, KnxPlanDeviceSet::query()->count());
    }

    // ------------------------------------------------------------------------ PATCH

    public function test_rejecting_an_office_confirmed_device_hides_it_and_bumps_the_revision(): void
    {
        $document = $this->document();
        $this->seedDevice('D1', 'ai', 'confirmed');
        $before = $this->revision($document);

        $response = $this->patchJson($this->url($document, '/D1'), ['status' => 'rejected'])->assertOk();

        $this->assertSame(
            ['provisionalId', 'type', 'nx', 'ny', 'rotationDeg', 'label', 'source', 'status'],
            array_keys($response->json()),
        );
        $response->assertJson(['provisionalId' => 'D1', 'source' => 'ai', 'status' => 'rejected']);
        $row = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame('rejected', $row->status);
        $this->assertTrue($row->rejected_in_field);
        $this->assertNotSame($before, $this->revision($document));
        $this->assertSame('1', $this->revision($document));
        // L18: still visible to the field (it can restore it).
        $this->assertSame(['D1'], KnxPlanDevice::query()->visibleToField()->pluck('provisional_id')->all());
    }

    public function test_the_field_can_reject_its_own_proposed_device(): void
    {
        $this->postJson($this->url(), $this->body())->assertCreated();

        $this->patchJson($this->url(null, '/D1'), ['status' => 'rejected'])->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertSame('2', $this->revision());
        $this->assertTrue(KnxPlanDevice::query()->sole()->rejected_in_field);
    }

    public function test_a_device_the_field_does_not_see_is_a_404_and_stays_untouched(): void
    {
        $document = $this->document();
        $this->seedDevice('D1', 'ai', 'proposed');       // office proposal
        $this->seedDevice('D3', 'manual', 'proposed');   // office manual proposal
        $before = KnxPlanDevice::query()->orderBy('id')->get()->toArray();

        foreach (['D1', 'D3', 'D9'] as $id) {
            $this->patchJson($this->url($document, "/{$id}"), ['status' => 'rejected'])->assertNotFound();
            $this->patchJson($this->url($document, "/{$id}"), ['status' => 'proposed'])->assertNotFound();
        }
        // Wrong page.
        $this->patchJson($this->url($document, '/D1', '?page=2'), ['status' => 'rejected'])->assertNotFound();

        $this->assertSame($before, KnxPlanDevice::query()->orderBy('id')->get()->toArray());
        $this->assertSame('0', $this->revision($document));
    }

    public function test_restoring_a_rejected_field_device_lands_on_proposed(): void
    {
        $document = $this->document();
        $this->postJson($this->url($document), $this->body())->assertCreated();
        $this->patchJson($this->url($document, '/D1'), ['status' => 'rejected'])->assertOk();
        $before = $this->revision($document);

        $this->patchJson($this->url($document, '/D1'), ['status' => 'proposed'])->assertOk()
            ->assertJsonPath('status', 'proposed')
            ->assertJsonPath('source', 'field');

        $this->assertNotSame($before, $this->revision($document));
    }

    public function test_an_office_rejected_device_is_invisible_to_the_field_for_reject_and_restore(): void
    {
        $document = $this->document();
        $this->seedDevice('D2', 'template', 'rejected');
        $this->seedDevice('D3', 'field', 'rejected', ['client_id' => 'old-1']); // no marker: the office rejected it
        $before = KnxPlanDevice::query()->orderBy('id')->get()->toArray();
        $revision = $this->revision($document);

        foreach (['D2', 'D3'] as $id) {
            foreach (['rejected', 'proposed'] as $status) {
                $this->patchJson($this->url($document, "/{$id}"), ['status' => $status])->assertNotFound();
            }
        }

        $this->assertSame($before, KnxPlanDevice::query()->orderBy('id')->get()->toArray());
        $this->assertSame($revision, $this->revision($document));
        $this->assertSame([], KnxPlanDevice::query()->visibleToField()->pluck('provisional_id')->all());
    }

    public function test_a_device_rejected_in_the_field_is_restorable_and_the_marker_is_cleared(): void
    {
        $document = $this->document();
        $this->seedDevice('D2', 'template', 'confirmed');
        $this->patchJson($this->url($document, '/D2'), ['status' => 'rejected'])->assertOk();
        $before = $this->revision($document);

        $this->patchJson($this->url($document, '/D2'), ['status' => 'proposed'])->assertOk()->assertJsonPath('status', 'proposed');

        $row = KnxPlanDevice::query()->sole();
        $this->assertSame('proposed', $row->status);
        $this->assertFalse($row->rejected_in_field);
        $this->assertNotSame($before, $this->revision($document));
        // L32 (owner, 2026-12-03): a device restored in the field stays visible to the field, as a proposal,
        // until the office decides on it (before L32 it vanished like an office proposal).
        $this->assertTrue($row->restored_in_field);
        $this->assertSame(['D2'], KnxPlanDevice::query()->visibleToField()->pluck('provisional_id')->all());
    }

    public function test_visibility_is_confirmed_field_proposals_and_devices_rejected_in_the_field(): void
    {
        $this->seedDevice('D1', 'ai', 'confirmed');
        $this->seedDevice('D2', 'field', 'proposed', ['client_id' => 'a']);
        $this->seedDevice('D3', 'ai', 'rejected', ['rejected_in_field' => true]);
        $this->seedDevice('D4', 'field', 'rejected', ['client_id' => 'b', 'rejected_in_field' => true]);
        $this->seedDevice('D5', 'ai', 'proposed');
        $this->seedDevice('D6', 'manual', 'proposed');
        $this->seedDevice('D7', 'ai', 'rejected');
        $this->seedDevice('D8', 'field', 'rejected', ['client_id' => 'c']);

        $this->assertSame(
            ['D1', 'D2', 'D3', 'D4'],
            KnxPlanDevice::query()->visibleToField()->orderBy('id')->pluck('provisional_id')->all(),
        );
    }

    public function test_restoring_a_rejected_office_confirmed_device_lands_on_proposed_never_confirmed(): void
    {
        $this->seedDevice('D1', 'ai', 'confirmed');
        $this->patchJson($this->url(null, '/D1'), ['status' => 'rejected'])->assertOk();

        $this->patchJson($this->url(null, '/D1'), ['status' => 'proposed'])->assertOk()
            ->assertJsonPath('status', 'proposed')
            ->assertJsonPath('source', 'ai');

        $row = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame('proposed', $row->status);
        $this->assertFalse($row->rejected_in_field);
    }

    // ------------------------------------------------- L32: restored in the field stays visible

    private function modelDevices(?KnxDocument $document = null): array
    {
        $document ??= $this->document();
        $devices = $this->getJson("/api/v1/knx/field/projects/C1618/plans/{$document->getKey()}/model?page=1")->assertOk()->json('devices');

        return array_column($devices, 'status', 'provisionalId');
    }

    /** Field rejects then restores an office-confirmed D1; an untouched office proposal D2 sits next to it. */
    private function restoreOfficeDevice(): KnxDocument
    {
        $document = $this->document();
        $this->seedDevice('D1', 'manual', 'confirmed');
        $this->seedDevice('D2', 'manual', 'proposed');
        $this->patchJson($this->url($document, '/D1'), ['status' => 'rejected'])->assertOk();
        $this->patchJson($this->url($document, '/D1'), ['status' => 'proposed'])->assertOk()->assertJsonPath('status', 'proposed');

        return $document;
    }

    public function test_an_office_device_restored_in_the_field_stays_in_the_field_model_as_proposed(): void
    {
        $document = $this->restoreOfficeDevice();

        $row = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame('proposed', $row->status);
        $this->assertTrue($row->restored_in_field);
        $this->assertFalse($row->rejected_in_field);

        // D1 is visible to the field again; the office proposal the field never touched is not.
        $this->assertSame(['D1' => 'proposed'], $this->modelDevices($document));
    }

    /** @return array<string, array{0: string, 1: bool, 2: array<string, string>}> */
    public static function officeDecisions(): array
    {
        return [
            'office confirms' => ['confirmed', false, ['D1' => 'confirmed']],
            'office rejects' => ['rejected', false, []],
            'office resends it still proposed' => ['proposed', true, ['D1' => 'proposed']],
        ];
    }

    /** @param  array<string, string>  $model */
    #[DataProvider('officeDecisions')]
    public function test_the_office_status_decides_the_restored_marker(string $status, bool $marker, array $model): void
    {
        $document = $this->restoreOfficeDevice();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->officeUser(), 'sanctum');
        $officeUrl = "/api/v1/knx/projects/C1618/plans/{$document->getKey()}/devices";
        $device = fn (string $id, string $st) => [
            'provisionalId' => $id, 'type' => 'detector_180', 'nx' => 0.5, 'ny' => 0.5,
            'source' => 'manual', 'symbolId' => null, 'bbox' => null, 'status' => $st,
        ];
        $this->putJson($officeUrl, ['page' => 1, 'devices' => [$device('D1', $status), $device('D2', 'proposed')]])->assertOk();

        $row = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame($status, $row->status);
        $this->assertSame($marker, $row->restored_in_field);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->fieldUser(), 'sanctum');
        $this->assertSame($model, $this->modelDevices($document));
    }

    public function test_a_field_reject_of_a_restored_device_moves_the_marker_back_to_rejected_in_field(): void
    {
        $document = $this->restoreOfficeDevice();

        $this->patchJson($this->url($document, '/D1'), ['status' => 'rejected'])->assertOk();

        $row = KnxPlanDevice::query()->where('provisional_id', 'D1')->sole();
        $this->assertSame('rejected', $row->status);
        $this->assertTrue($row->rejected_in_field);
        $this->assertFalse($row->restored_in_field);
        $this->assertSame(['D1' => 'rejected'], $this->modelDevices($document));
    }

    public function test_restoring_a_confirmed_device_is_a_422_and_changes_nothing(): void
    {
        $document = $this->document();
        $this->seedDevice('D1', 'ai', 'confirmed');
        $before = KnxPlanDevice::query()->get()->toArray();

        $this->patchJson($this->url($document, '/D1'), ['status' => 'proposed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->assertSame($before, KnxPlanDevice::query()->get()->toArray());
        $this->assertSame('0', $this->revision($document));
    }

    public function test_a_repeated_status_is_a_no_op_that_does_not_bump(): void
    {
        $document = $this->document();
        $this->postJson($this->url($document), $this->body())->assertCreated();
        $this->patchJson($this->url($document, '/D1'), ['status' => 'rejected'])->assertOk();
        $revision = $this->revision($document);
        $updatedAt = KnxPlanDevice::query()->sole()->updated_at;

        $again = $this->patchJson($this->url($document, '/D1'), ['status' => 'rejected'])->assertOk();
        $this->assertSame('rejected', $again->json('status'));

        // Same for a field-proposed device asked to be `proposed` again (a retried restore).
        $this->patchJson($this->url($document, '/D1'), ['status' => 'proposed'])->assertOk();
        $restored = $this->revision($document);
        $this->patchJson($this->url($document, '/D1'), ['status' => 'proposed'])->assertOk()->assertJsonPath('status', 'proposed');

        $this->assertSame($restored, $this->revision($document));
        $this->assertNotSame($revision, $restored);
        $this->assertNotNull($updatedAt);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function invalidStatuses(): array
    {
        return [
            'missing' => [[]],
            'confirmed' => [['status' => 'confirmed']],
            'unknown' => [['status' => 'gone']],
            'null' => [['status' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidStatuses')]
    public function test_an_invalid_status_is_a_422_and_changes_nothing(array $body): void
    {
        $document = $this->document();
        $this->seedDevice('D1', 'ai', 'confirmed');

        $this->patchJson($this->url($document, '/D1'), $body)->assertStatus(422)->assertJsonValidationErrors(['status']);

        $this->assertSame('confirmed', KnxPlanDevice::query()->sole()->status);
        $this->assertSame('0', $this->revision($document));
    }

    // ----------------------------------------------------------------- S5 end to end

    public function test_a_stale_office_put_is_refused_after_a_field_write_and_keeps_the_field_device(): void
    {
        $document = $this->document();
        $officeBase = $this->revision($document);

        $this->postJson($this->url($document), $this->body())->assertCreated();

        // The office, which read the page before the field wrote.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->officeUser(), 'sanctum');
        $officeUrl = "/api/v1/knx/projects/C1618/plans/{$document->getKey()}/devices";
        $office = [
            'provisionalId' => 'D2', 'type' => 'bord', 'nx' => 0.1, 'ny' => 0.1,
            'bbox' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.01, 'h' => 0.01],
            'symbolId' => 's1', 'status' => 'proposed',
        ];

        $conflict = $this->putJson($officeUrl, ['page' => 1, 'baseRevision' => $officeBase, 'devices' => [$office]])->assertStatus(409);
        $this->assertSame(['D1'], array_column($conflict->json('devices'), 'provisionalId'));
        $this->assertSame(1, KnxPlanDevice::query()->count(), 'the stale PUT wrote nothing');

        // Re-read, then the PUT goes through and the field device is still there.
        $current = $this->getJson("{$officeUrl}?page=1")->assertOk()->json('devicesRevision');
        $put = $this->putJson($officeUrl, ['page' => 1, 'baseRevision' => $current, 'devices' => [$office]])->assertOk();

        $this->assertEqualsCanonicalizing(['D1', 'D2'], array_column($put->json('devices'), 'provisionalId'));
        $field = KnxPlanDevice::query()->where('client_id', self::CLIENT_ID)->sole();
        $this->assertSame('field', $field->source);
        $this->assertSame('proposed', $field->status);
    }
}
