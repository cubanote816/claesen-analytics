<?php

declare(strict_types=1);

namespace Modules\Safety\Tests\Feature;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Safety\Models\Checklist;
use Modules\Safety\Models\Inspection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-830: the Safety app API sends the project name next to the code, as an optional,
 * additive field, so the app can show "name (code)" like the back office (CLA-827).
 */
class InspectionApiProjectNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // ChecklistObserver queries these roles on every Checklist save; they must exist first.
        Role::firstOrCreate(['name' => 'project_manager', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    /** @return array{0: User, 1: string} */
    private function projectManager(): array
    {
        $user = UserFactory::new()->create();
        $user->assignRole('project_manager');

        return [$user, $user->createToken('test', ['role:safety-access'])->plainTextToken];
    }

    private function inspection(User $owner, string $projectId): Inspection
    {
        return Inspection::factory()->create([
            'user_id' => $owner->id,
            'checklist_id' => Checklist::factory()->create()->id,
            'project_id' => $projectId,
            'pdf_path' => null,
        ]);
    }

    public function test_the_history_sends_the_project_name_next_to_the_code(): void
    {
        [$owner, $token] = $this->projectManager();
        MirrorProject::create(['id' => 'P20260044', 'name' => 'TC Tenkie', 'descr' => 'Veldverlichting Diepenbeek', 'fl_active' => true]);
        $this->inspection($owner, 'P20260044');

        $this->withToken($token)->getJson('/api/v1/safety/inspections')
            ->assertOk()
            ->assertJsonPath('data.0.project', 'P20260044')
            ->assertJsonPath('data.0.project_name', 'Veldverlichting Diepenbeek');
    }

    public function test_the_history_falls_back_to_the_client_name_when_the_description_is_empty(): void
    {
        [$owner, $token] = $this->projectManager();
        MirrorProject::create(['id' => 'P20260016', 'name' => 'Intern', 'descr' => null, 'fl_active' => false]);
        $this->inspection($owner, 'P20260016');

        $this->withToken($token)->getJson('/api/v1/safety/inspections')
            ->assertOk()
            ->assertJsonPath('data.0.project_name', 'Intern');
    }

    public function test_the_history_sends_null_when_the_project_is_not_in_the_mirror(): void
    {
        [$owner, $token] = $this->projectManager();
        $this->inspection($owner, 'P99999999');

        $this->withToken($token)->getJson('/api/v1/safety/inspections')
            ->assertOk()
            ->assertJsonPath('data.0.project', 'P99999999')
            ->assertJsonPath('data.0.project_name', null);
    }

    // Regression: the existing history fields keep their names and values.
    public function test_the_history_keeps_its_existing_fields(): void
    {
        [$owner, $token] = $this->projectManager();
        $inspection = $this->inspection($owner, 'P20260044');

        $this->withToken($token)->getJson('/api/v1/safety/inspections')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'project', 'category', 'date', 'status', 'type', 'project_name']]])
            ->assertJsonPath('data.0.id', $inspection->id)
            ->assertJsonPath('data.0.category', 'inspection')
            ->assertJsonPath('data.0.status', 'VEILIG')
            ->assertJsonPath('data.0.type', 'success');
    }

    public function test_the_detail_sends_the_project_name_next_to_the_code(): void
    {
        [$owner, $token] = $this->projectManager();
        MirrorProject::create(['id' => 'P20260044', 'name' => 'TC Tenkie', 'descr' => 'Veldverlichting Diepenbeek', 'fl_active' => true]);
        $inspection = $this->inspection($owner, 'P20260044');

        $this->withToken($token)->getJson("/api/v1/safety/inspections/{$inspection->id}")
            ->assertOk()
            ->assertJsonPath('data.project_id', 'P20260044')
            ->assertJsonPath('data.project_name', 'Veldverlichting Diepenbeek');
    }

    public function test_the_detail_sends_null_when_the_project_is_not_in_the_mirror(): void
    {
        [$owner, $token] = $this->projectManager();
        $inspection = $this->inspection($owner, 'P99999999');

        $this->withToken($token)->getJson("/api/v1/safety/inspections/{$inspection->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['project_id', 'project_name']])
            ->assertJsonPath('data.project_id', 'P99999999')
            ->assertJsonPath('data.project_name', null);
    }
}
