<?php

namespace Modules\Intelligence\Tests\Feature;

use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Intelligence\Filament\Pages\IntelligenceDocumentation;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-722: the Intelligence and billing control guide. Access follows the billing control page
 * (super admins and admins); the guide renders every UI name from live keys.
 */
class IntelligenceDocumentationPageTest extends TestCase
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
    }

    #[DataProvider('allowedRoles')]
    public function test_billing_control_roles_can_read_the_guide(string $role): void
    {
        $this->actingAsRole($role);

        $this->assertTrue(IntelligenceDocumentation::canAccess());
        $this->get(IntelligenceDocumentation::getUrl())
            ->assertOk()
            ->assertSee('Run Guardian')
            ->assertSee('Dismiss');
    }

    public static function deniedRoles(): iterable
    {
        yield 'financial_manager' => ['financial_manager'];
        yield 'viewer' => ['viewer'];
        yield 'technician' => ['technician'];
    }

    #[DataProvider('deniedRoles')]
    public function test_roles_that_cannot_open_billing_control_are_denied(string $role): void
    {
        $this->actingAsRole($role);

        $this->assertFalse(IntelligenceDocumentation::canAccess());
        $this->get(IntelligenceDocumentation::getUrl())->assertForbidden();
    }

    public function test_both_guides_resolve_every_placeholder(): void
    {
        $directory = ModuleGuide::directoryFor('Intelligence');

        foreach (['en', 'nl'] as $locale) {
            $guide = ModuleGuide::render($directory, $locale);

            $this->assertSame($locale, $guide->locale);
            $this->assertSame([], $guide->missingKeys, "Unresolved keys in {$locale}.md");
            $this->assertSame('Intelligence', $guide->meta['module']);
            $this->assertNotEmpty($guide->toc);
        }
    }

    public function test_page_is_in_the_documentation_navigation_group(): void
    {
        $this->actingAsRole('admin');

        $this->assertSame(__('navigation.groups.documentation'), IntelligenceDocumentation::getNavigationGroup());
        $this->assertSame('documentation/intelligence', IntelligenceDocumentation::getSlug());
    }

    public function test_dutch_locale_renders_the_dutch_guide(): void
    {
        $this->actingAsRole('admin');
        app()->setLocale('nl');

        $page = Livewire::test(IntelligenceDocumentation::class)->assertOk()->assertSee('Guardian uitvoeren')->assertSee('Afwijzen');
        $this->assertSame('Intelligentie en facturatiecontrole', $page->instance()->getTitle());
    }
}
