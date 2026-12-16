<?php

declare(strict_types=1);

namespace Modules\Safety\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Safety\Filament\Resources\InspectionResource\Pages\ListInspections;
use Modules\Safety\Filament\Resources\InspectionResource\Pages\ViewInspection;
use Modules\Safety\Models\Inspection;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-827: the inspections list and view show the project name (CAFCA `descr`, as the app's
 * compliance does) with the project code underneath, instead of only the code.
 * Spec: odd/tasks/safety-correct-date.md, S10.
 */
class InspectionProjectNameColumnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['core.panel_mfa_enforced' => false]);
        Role::firstOrCreate(['name' => 'project_manager', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $this->admin->assignRole('super_admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function project(string $id, ?string $descr, string $name = 'Client NV'): MirrorProject
    {
        return MirrorProject::create(['id' => $id, 'name' => $name, 'descr' => $descr, 'fl_active' => true]);
    }

    private function list()
    {
        return Livewire::actingAs($this->admin)->test(ListInspections::class);
    }

    public function test_the_column_is_labelled_project(): void
    {
        $column = $this->list()->instance()->getTable()->getColumn('project_id');

        $this->assertSame('Project', $column->getLabel());
    }

    public function test_the_list_shows_the_project_name_with_the_code_underneath(): void
    {
        $this->project('P20260044', 'Veldverlichting Diepenbeek', 'TC Tenkie');
        $inspection = Inspection::factory()->create(['project_id' => 'P20260044']);

        $this->list()
            ->assertTableColumnFormattedStateSet('project_id', 'Veldverlichting Diepenbeek', $inspection)
            ->assertTableColumnHasDescription('project_id', 'P20260044', $inspection);
    }

    public function test_the_client_name_is_used_when_the_project_has_no_description(): void
    {
        $this->project('P20260016', null, 'Intern');
        $inspection = Inspection::factory()->create(['project_id' => 'P20260016']);

        $this->list()->assertTableColumnFormattedStateSet('project_id', 'Intern', $inspection);
    }

    public function test_the_code_is_shown_when_the_project_is_not_in_the_mirror(): void
    {
        $inspection = Inspection::factory()->create(['project_id' => 'P99999999']);

        $this->list()
            ->assertTableColumnFormattedStateSet('project_id', 'P99999999', $inspection)
            ->assertTableColumnDoesNotHaveDescription('project_id', 'P99999999', $inspection);
    }

    public function test_the_list_is_searchable_by_project_name(): void
    {
        $this->project('P20260044', 'Veldverlichting Diepenbeek');
        $this->project('P20260037', 'Sporthal Hasselt');
        $match = Inspection::factory()->create(['project_id' => 'P20260044']);
        $other = Inspection::factory()->create(['project_id' => 'P20260037']);

        $this->list()
            ->searchTable('Diepenbeek')
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other]);
    }

    // Regression: searching by the project code keeps working.
    public function test_the_list_is_still_searchable_by_project_code(): void
    {
        $this->project('P20260044', 'Veldverlichting Diepenbeek');
        $match = Inspection::factory()->create(['project_id' => 'P20260044']);
        $other = Inspection::factory()->create(['project_id' => 'P20260037']);

        $this->list()
            ->searchTable('P20260044')
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_the_list_sorts_by_project_name(): void
    {
        // Code order (044 before 116) is the opposite of name order (Alpha before Bravo).
        $this->project('P20260044', 'Bravo sporthal');
        $this->project('P20260116', 'Alpha voetbalveld');
        $bravo = Inspection::factory()->create(['project_id' => 'P20260044']);
        $alpha = Inspection::factory()->create(['project_id' => 'P20260116']);

        $this->list()
            ->sortTable('project_id')
            ->assertCanSeeTableRecords([$alpha, $bravo], inOrder: true)
            ->sortTable('project_id', 'desc')
            ->assertCanSeeTableRecords([$bravo, $alpha], inOrder: true);
    }

    public function test_the_inspection_view_shows_the_project_name_and_code(): void
    {
        $this->project('P20260044', 'Veldverlichting Diepenbeek');
        $inspection = Inspection::factory()->create(['project_id' => 'P20260044']);

        Livewire::actingAs($this->admin)
            ->test(ViewInspection::class, ['record' => $inspection->getRouteKey()])
            ->assertSee('Veldverlichting Diepenbeek')
            ->assertSee('P20260044');
    }
}
