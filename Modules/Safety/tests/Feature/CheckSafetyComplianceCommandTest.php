<?php

namespace Modules\Safety\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Safety\Services\ComplianceService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-742: the daily compliance alert (safety:check-compliance, 08:00) called
 * getNonCompliantProjects() with a `userId:` argument the method does not have, so PHP threw
 * "Unknown named parameter" and the super admins were never told about overdue projects.
 */
class CheckSafetyComplianceCommandTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_the_alert_notifies_super_admins_about_projects_without_a_recent_inspection(): void
    {
        $admin = $this->superAdmin();
        MirrorProject::create(['id' => 'P1', 'name' => 'Veldverlichting', 'fl_active' => true]);

        $this->artisan('safety:check-compliance')
            ->expectsOutputToContain('1 projects are missing inspections.')
            ->assertSuccessful();

        $this->assertSame(1, $admin->fresh()->notifications()->count());
    }

    public function test_without_overdue_projects_nobody_is_notified(): void
    {
        $admin = $this->superAdmin();

        $this->artisan('safety:check-compliance')
            ->expectsOutputToContain('All projects are compliant.')
            ->assertSuccessful();

        $this->assertSame(0, $admin->fresh()->notifications()->count());
    }

    public function test_missing_inspections_honours_the_days_threshold(): void
    {
        MirrorProject::create(['id' => 'P1', 'name' => 'Veldverlichting', 'fl_active' => true]);

        $missing = app(ComplianceService::class)->getMissingInspections(30);

        $this->assertSame(['P1'], $missing->pluck('project_id')->all());
    }
}
