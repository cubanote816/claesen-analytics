<?php

namespace Modules\FieldOps\Tests\Feature;

use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Pages\FieldOpsDocumentation;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-723: the FieldOps guide. Admins and super admins read it with the FieldOps screens,
 * technicians with their "My work orders" screen; the guide renders every UI name from live keys.
 */
class FieldOpsDocumentationPageTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $role): User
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

        return $user;
    }

    public static function readers(): iterable
    {
        yield 'super_admin' => ['super_admin'];
        yield 'admin' => ['admin'];
        yield 'technician' => ['technician'];
    }

    #[DataProvider('readers')]
    public function test_fieldops_users_can_read_the_guide(string $role): void
    {
        $this->actingAsRole($role);

        $this->assertTrue(FieldOpsDocumentation::canAccess());
        $this->get(FieldOpsDocumentation::getUrl())
            ->assertOk()
            ->assertSee('Validate and close')
            ->assertSee('Mark as verified');
    }

    public function test_other_panel_roles_are_denied(): void
    {
        $this->actingAsRole('viewer');

        $this->assertFalse(FieldOpsDocumentation::canAccess());
        $this->get(FieldOpsDocumentation::getUrl())->assertForbidden();
    }

    public function test_both_guides_resolve_every_placeholder(): void
    {
        $directory = ModuleGuide::directoryFor('FieldOps');

        foreach (['en', 'nl'] as $locale) {
            $guide = ModuleGuide::render($directory, $locale);

            $this->assertSame($locale, $guide->locale);
            $this->assertSame([], $guide->missingKeys, "Unresolved keys in {$locale}.md");
            $this->assertSame('FieldOps', $guide->meta['module']);
            $this->assertNotEmpty($guide->toc);
        }
    }
}
