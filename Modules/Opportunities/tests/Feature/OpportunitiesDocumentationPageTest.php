<?php

namespace Modules\Opportunities\Tests\Feature;

use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Opportunities\Filament\Pages\OpportunitiesDocumentation;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-796: the Opportunities user guide page. Access follows OpportunityResource, which is
 * gated to super_admin and admin; the guide renders every UI name from live keys.
 */
class OpportunitiesDocumentationPageTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string ...$roles): User
    {
        $this->withoutVite();
        // MFA enrolment for admin roles is covered elsewhere; it would redirect before the page.
        config(['core.panel_mfa_enforced' => false]);
        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $user->assignRole($roles);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    public static function allowedRoles(): iterable
    {
        yield 'super_admin' => ['super_admin'];
        yield 'admin' => ['admin'];
    }

    #[DataProvider('allowedRoles')]
    public function test_super_admin_and_admin_can_read_the_guide(string $role): void
    {
        $this->actingAsRole($role);

        $this->assertTrue(OpportunitiesDocumentation::canAccess());
        $this->get(OpportunitiesDocumentation::getUrl())
            ->assertOk()
            ->assertSee('Give relevance feedback')
            ->assertSee('Record cost assessment');
    }

    public static function deniedRoles(): iterable
    {
        yield 'technician' => ['technician'];
        yield 'viewer' => ['viewer'];
    }

    #[DataProvider('deniedRoles')]
    public function test_other_roles_are_denied(string $role): void
    {
        $this->actingAsRole($role);

        $this->assertFalse(OpportunitiesDocumentation::canAccess());
        $this->get(OpportunitiesDocumentation::getUrl())->assertForbidden();
    }

    public function test_a_user_without_roles_is_denied(): void
    {
        $this->withoutVite();
        config(['core.panel_mfa_enforced' => false]);
        $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertFalse(OpportunitiesDocumentation::canAccess());
        // Without any panel role the user cannot enter the panel at all: redirected, never the guide.
        $this->get(OpportunitiesDocumentation::getUrl())
            ->assertRedirect()
            ->assertDontSee('Give relevance feedback');
    }

    public function test_both_guides_resolve_every_placeholder(): void
    {
        $directory = ModuleGuide::directoryFor('Opportunities');

        foreach (['en', 'nl'] as $locale) {
            $guide = ModuleGuide::render($directory, $locale);

            $this->assertSame($locale, $guide->locale);
            $this->assertSame([], $guide->missingKeys, "Unresolved keys in {$locale}.md");
            $this->assertSame('Opportunities', $guide->meta['module']);
            $this->assertNotEmpty($guide->meta['summary']);
            $this->assertNotEmpty($guide->toc);
        }
    }

    public function test_page_is_in_the_documentation_navigation_group(): void
    {
        $this->actingAsRole('admin');

        $this->assertSame(__('navigation.groups.documentation'), OpportunitiesDocumentation::getNavigationGroup());
        $this->assertSame('documentation/opportunities', OpportunitiesDocumentation::getSlug());
    }

    public function test_dutch_locale_renders_the_dutch_guide(): void
    {
        $this->actingAsRole('admin');
        app()->setLocale('nl');

        // A real request re-resolves the locale from the user, so assert through Livewire.
        $page = Livewire::test(OpportunitiesDocumentation::class)
            ->assertOk()
            ->assertSee('Relevantiefeedback geven')
            ->assertSee('Kostenraming vastleggen');
        $this->assertSame('Handleiding Kansen', $page->instance()->getTitle());
    }
}
