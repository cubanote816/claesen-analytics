<?php

namespace Tests\Feature\Documentation;

use App\Filament\Bertels\Pages\BertelsUsersDocumentation;
use App\Support\Documentation\ModuleGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-735: the guide to the Electro Bertels user screens. It lives on the bertels panel only and
 * follows the users resource: super admins only.
 */
class BertelsUsersDocumentationPageTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPanelSites;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // MFA enrolment is covered elsewhere; it would redirect before the page.
        config(['core.panel_mfa_enforced' => false]);
        $this->seedPanelSites();
    }

    private function bertelsOrganizationId(): int
    {
        return Site::query()->where('key', config('organizations.panel_sites.bertels'))->firstOrFail()->organization_id;
    }

    private function actingAsRole(string $role, int $organizationId): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create(['organization_id' => $organizationId, 'is_active' => true]);
        $user->assignRole($role);

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('bertels'));

        return $user;
    }

    public function test_a_super_admin_reads_the_guide_on_the_bertels_panel(): void
    {
        $this->actingAsRole('super_admin', Organization::claesenId());

        $this->assertTrue(BertelsUsersDocumentation::canAccess());
        $this->assertSame('/bertels/documentation/bertels-users', parse_url(BertelsUsersDocumentation::getUrl(panel: 'bertels'), PHP_URL_PATH));
        $this->get(BertelsUsersDocumentation::getUrl(panel: 'bertels'))
            ->assertOk()
            ->assertSee('Change roles')
            ->assertSee('Revoke sessions');
    }

    public function test_an_electro_bertels_admin_is_denied(): void
    {
        $this->actingAsRole('admin', $this->bertelsOrganizationId());

        $this->assertFalse(BertelsUsersDocumentation::canAccess());
        $this->get(BertelsUsersDocumentation::getUrl(panel: 'bertels'))->assertForbidden();
    }

    public function test_the_page_is_not_on_the_claesen_panel(): void
    {
        $this->assertNotContains(BertelsUsersDocumentation::class, Filament::getPanel('admin')->getPages());
        $this->assertContains(BertelsUsersDocumentation::class, Filament::getPanel('bertels')->getPages());
    }

    public function test_both_guides_resolve_every_placeholder(): void
    {
        $directory = ModuleGuide::directoryFor('BertelsUsers');

        foreach (['en', 'nl'] as $locale) {
            $guide = ModuleGuide::render($directory, $locale);

            $this->assertSame($locale, $guide->locale);
            $this->assertSame([], $guide->missingKeys, "Unresolved keys in {$locale}.md");
            $this->assertSame('BertelsUsers', $guide->meta['module']);
            $this->assertNotEmpty($guide->toc);
        }
    }
}
