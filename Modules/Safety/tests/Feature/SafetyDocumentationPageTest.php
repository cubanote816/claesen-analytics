<?php

namespace Modules\Safety\Tests\Feature;

use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Safety\Filament\Pages\SafetyDocumentation;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-721: the Safety guide. Access follows the inspections resource (every panel user except
 * the technician role); the guide renders every UI name from live keys.
 */
class SafetyDocumentationPageTest extends TestCase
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

    public static function allowedRoles(): iterable
    {
        yield 'super_admin' => ['super_admin'];
        yield 'admin' => ['admin'];
        yield 'viewer' => ['viewer'];
    }

    #[DataProvider('allowedRoles')]
    public function test_panel_roles_can_read_the_guide(string $role): void
    {
        $this->actingAsRole($role);

        $this->assertTrue(SafetyDocumentation::canAccess());
        $this->get(SafetyDocumentation::getUrl())
            ->assertOk()
            ->assertSee('Regenerate PDF')
            ->assertSee('Add question');
    }

    public function test_technician_is_denied(): void
    {
        $this->actingAsRole('technician');

        $this->assertFalse(SafetyDocumentation::canAccess());
        $this->get(SafetyDocumentation::getUrl())->assertForbidden();
    }

    public function test_both_guides_resolve_every_placeholder(): void
    {
        $directory = ModuleGuide::directoryFor('Safety');

        foreach (['en', 'nl'] as $locale) {
            $guide = ModuleGuide::render($directory, $locale);

            $this->assertSame($locale, $guide->locale);
            $this->assertSame([], $guide->missingKeys, "Unresolved keys in {$locale}.md");
            $this->assertSame('Safety', $guide->meta['module']);
            $this->assertNotEmpty($guide->toc);
        }
    }

    public function test_page_is_in_the_documentation_navigation_group(): void
    {
        $this->actingAsRole('admin');

        $this->assertSame(__('navigation.groups.documentation'), SafetyDocumentation::getNavigationGroup());
        $this->assertSame('documentation/safety', SafetyDocumentation::getSlug());
    }

    public function test_dutch_locale_renders_the_dutch_guide(): void
    {
        $this->actingAsRole('admin');
        app()->setLocale('nl');

        $page = Livewire::test(SafetyDocumentation::class)->assertOk()->assertSee('PDF regenereren');
        $this->assertSame('Veiligheid', $page->instance()->getTitle());
    }
}
