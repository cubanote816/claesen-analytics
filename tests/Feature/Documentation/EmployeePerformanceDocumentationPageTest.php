<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Employee\Filament\Pages\EmployeeDocumentation;
use Modules\Performance\Filament\Pages\PerformanceDocumentation;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-724: the Employee guide (which also covers the Cafca ERP data) and the Performance guide.
 * Both follow their screens: every admin panel user except the technician role.
 */
class EmployeePerformanceDocumentationPageTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $role): void
    {
        $this->withoutVite();
        // MFA enrolment is covered elsewhere; it would redirect before the page.
        config(['core.panel_mfa_enforced' => false]);
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function guides(): iterable
    {
        yield 'employee' => [EmployeeDocumentation::class, 'Sync SAP/ERP'];
        yield 'performance' => [PerformanceDocumentation::class, 'Repeat Analysis'];
    }

    #[DataProvider('guides')]
    public function test_panel_users_read_the_guide(string $page, string $buttonName): void
    {
        foreach (['viewer', 'admin'] as $role) {
            $this->actingAsRole($role);

            $this->assertTrue($page::canAccess(), $role);
            $this->get($page::getUrl())->assertOk()->assertSee($buttonName);
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function pages(): iterable
    {
        foreach (self::guides() as $name => [$page]) {
            yield $name => [$page];
        }
    }

    #[DataProvider('pages')]
    public function test_technician_is_denied(string $page): void
    {
        $this->actingAsRole('technician');

        $this->assertFalse($page::canAccess());
        $this->get($page::getUrl())->assertForbidden();
    }

    public function test_both_guides_resolve_every_placeholder_in_both_locales(): void
    {
        foreach (['Employee', 'Performance'] as $module) {
            foreach (['en', 'nl'] as $locale) {
                $guide = ModuleGuide::render(ModuleGuide::directoryFor($module), $locale);

                $this->assertSame($locale, $guide->locale);
                $this->assertSame([], $guide->missingKeys, "{$module}: unresolved keys in {$locale}.md");
                $this->assertSame($module, $guide->meta['module']);
            }
        }
    }
}
