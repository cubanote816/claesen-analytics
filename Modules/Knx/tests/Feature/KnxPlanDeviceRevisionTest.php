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
use Modules\Knx\Models\KnxPlanDeviceSet;
use Modules\Knx\Models\KnxProject;
use Tests\TestCase;

/**
 * KNX-68 S5 — a field edit is never lost by the office: the page's `devicesRevision` and the
 * office PUT's `baseRevision` precondition (409 with the current set, nothing written).
 */
final class KnxPlanDeviceRevisionTest extends TestCase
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
            'doubts' => [],
            'analysisId' => null,
        ], $overrides);
    }

    private function revision(KnxDocument $document, int $page = 1): string
    {
        return $this->getJson($this->url($document, "?page={$page}"))->assertOk()->json('devicesRevision');
    }

    /** @param  array<string, mixed>  $extra */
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

    public function test_get_exposes_the_initial_revision_of_an_empty_page(): void
    {
        $document = $this->document();

        $this->getJson($this->url($document))->assertOk()
            ->assertExactJson(['devicesRevision' => '0', 'devices' => []]);
        $this->assertSame(0, KnxPlanDeviceSet::query()->count(), 'a GET never writes');
    }

    public function test_put_with_the_current_base_revision_succeeds_and_moves_the_revision(): void
    {
        $document = $this->document();
        $base = $this->revision($document);

        $put = $this->putDevices($document, [$this->device()], ['baseRevision' => $base])->assertOk();

        $this->assertIsString($put->json('devicesRevision'));
        $this->assertNotSame($base, $put->json('devicesRevision'));
        $this->assertSame(['devicesRevision', 'devices'], array_keys($put->json()));
        $this->assertSame(['D1'], array_column($put->json('devices'), 'provisionalId'));
        $this->assertSame($put->json('devicesRevision'), $this->revision($document));

        // The new revision is the next precondition.
        $this->putDevices($document, [$this->device(), $this->device('D2')], ['baseRevision' => $put->json('devicesRevision')])->assertOk();
    }

    public function test_a_stale_base_revision_is_a_409_with_the_current_set_and_writes_nothing(): void
    {
        $document = $this->document();
        $stale = $this->revision($document);
        $this->putDevices($document, [$this->device('D1', ['label' => 'Field-seen'])], ['baseRevision' => $stale])->assertOk();
        $current = $this->getJson($this->url($document))->assertOk();
        $before = $this->rawSnapshot();

        $response = $this->putDevices($document, [$this->device('D1', ['label' => 'Lost']), $this->device('D2')], ['baseRevision' => $stale])
            ->assertStatus(409);

        $this->assertIsString($response->json('message'));
        $this->assertSame(['message', 'devicesRevision', 'devices'], array_keys($response->json()));
        $this->assertSame($current->json('devicesRevision'), $response->json('devicesRevision'));
        $this->assertSame($current->json('devices'), $response->json('devices'));
        $this->assertSame($before, $this->rawSnapshot());
    }

    public function test_a_garbage_base_revision_is_also_a_409(): void
    {
        $document = $this->document();
        $this->putDevices($document, [$this->device()])->assertOk();
        $before = $this->rawSnapshot();

        $this->putDevices($document, [], ['baseRevision' => 'nonsense'])->assertStatus(409);
        $this->assertSame($before, $this->rawSnapshot());
    }

    public function test_a_put_without_base_revision_is_accepted_and_increments(): void
    {
        $document = $this->document();
        $first = $this->putDevices($document, [$this->device()])->assertOk()->json('devicesRevision');
        $second = $this->putDevices($document, [$this->device(), $this->device('D2')])->assertOk()->json('devicesRevision');

        $this->assertNotSame('0', $first);
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $this->revision($document));
    }

    public function test_a_422_never_changes_the_revision(): void
    {
        $document = $this->document();
        $revision = $this->putDevices($document, [$this->device()])->assertOk()->json('devicesRevision');
        $before = $this->rawSnapshot();

        $this->putDevices($document, [$this->device('D1', ['nx' => 7])], ['baseRevision' => $revision])
            ->assertUnprocessable()->assertJsonValidationErrors('devices.0.nx');
        // The same on an untouched page: no set row appears either.
        $this->putDevices($document, [$this->device('D1', ['nx' => 7])], [], 2)->assertUnprocessable();

        $this->assertSame($before, $this->rawSnapshot());
        $this->assertSame($revision, $this->revision($document));
    }

    public function test_revisions_are_per_page_and_per_document(): void
    {
        $document = $this->document();
        $sibling = KnxDocument::factory()->create(['project_id' => $document->project_id]);
        $page1 = $this->revision($document);

        $this->putDevices($document, [$this->device()], [], 2)->assertOk();
        $siblingPut = $this->putJson("/api/v1/knx/projects/C1618/plans/{$sibling->getKey()}/devices", ['page' => 1, 'devices' => [$this->device()]])->assertOk();

        $this->assertSame($page1, $this->revision($document, 1));
        $this->assertNotSame('0', $this->revision($document, 2));
        $this->assertNotSame('0', $siblingPut->json('devicesRevision'));

        // A page-1 write leaves page 2 alone.
        $page2 = $this->revision($document, 2);
        $this->putDevices($document, [$this->device()])->assertOk();
        $this->assertSame($page2, $this->revision($document, 2));
    }

    public function test_a_field_write_through_the_bump_helper_makes_an_old_base_revision_stale(): void
    {
        $document = $this->document();
        $seen = $this->putDevices($document, [$this->device()])->assertOk()->json('devicesRevision');

        // What B5 does: its own transaction writes the field row and bumps the page counter.
        DB::transaction(function () use ($document): void {
            KnxPlanDevice::query()->create([
                'project_id' => $document->project_id, 'document_id' => $document->getKey(), 'page' => 1,
                'document_revision' => $document->revision, 'provisional_id' => 'D7', 'type' => 'pushbutton',
                'nx' => 0.5, 'ny' => 0.5, 'bbox' => null, 'symbol_id' => null, 'status' => 'proposed',
                'source' => 'field', 'client_id' => 'client-field-rev', 'doubts' => [],
            ]);
            KnxPlanDeviceSet::bumpFor($document, 1);
        });
        $this->assertNotSame($seen, $this->revision($document));
        $before = $this->rawSnapshot();

        $response = $this->putDevices($document, [$this->device()], ['baseRevision' => $seen])->assertStatus(409);

        $this->assertSame(['D1', 'D7'], array_column($response->json('devices'), 'provisionalId'));
        $this->assertSame($this->revision($document), $response->json('devicesRevision'));
        $this->assertSame($before, $this->rawSnapshot());
    }

    public function test_bumping_a_page_with_no_set_row_creates_it_once(): void
    {
        $document = $this->document();

        $first = KnxPlanDeviceSet::bumpFor($document, 3);
        $second = KnxPlanDeviceSet::bumpFor($document, 3);

        $this->assertSame(1, KnxPlanDeviceSet::query()->where('document_id', $document->getKey())->where('page', 3)->count());
        $this->assertSame('1', $first);
        $this->assertSame('2', $second);
        $this->assertSame('2', $this->revision($document, 3));
    }

    public function test_two_puts_with_the_same_base_revision_yield_one_200_and_one_409(): void
    {
        // Sequential on purpose: RefreshDatabase wraps the test in one transaction on one
        // connection, so a truly concurrent pair needs the DatabaseMigrations + second-connection
        // setup of KnxFieldIdempotencyRaceTest. The row lock (lockForUpdate) is what serialises the
        // real pair; the loser then sees the winner's revision, exactly as here.
        $document = $this->document();
        $base = $this->revision($document);

        $first = $this->putDevices($document, [$this->device('D1', ['label' => 'A'])], ['baseRevision' => $base]);
        $second = $this->putDevices($document, [$this->device('D1', ['label' => 'B'])], ['baseRevision' => $base]);

        $this->assertSame([200, 409], [$first->status(), $second->status()]);
        $this->assertSame('A', $second->json('devices.0.label'));
        $this->assertSame('A', KnxPlanDevice::query()->sole()->label);
    }

    public function test_the_revision_endpoints_keep_requiring_an_office_account(): void
    {
        $document = $this->document();
        $this->app['auth']->forgetGuards();

        $this->getJson($this->url($document))->assertUnauthorized();
        $this->putDevices($document, [], ['baseRevision' => '0'])->assertUnauthorized();

        $this->actingAs(
            User::query()->where('email', 'jan.van.dyck@electrobertels.be')->sole(),
            'sanctum',
        );
        $this->getJson($this->url($document))->assertUnauthorized();
        $this->putDevices($document, [], ['baseRevision' => '0'])->assertUnauthorized();
    }
}
