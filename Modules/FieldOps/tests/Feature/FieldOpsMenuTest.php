<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Navigation\CatalogsNavigation;
use Modules\FieldOps\Filament\Pages\MyWorkOrders;
use Modules\FieldOps\Filament\Resources\Catalogs\AccessTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\ElectricalBoardTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\FoMaintenanceTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\LuminaireFrameTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\LuminaireSubgroupResource;
use Modules\FieldOps\Filament\Resources\Catalogs\LuminaireTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\SafetyTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\StructureTypeResource;
use Modules\FieldOps\Filament\Resources\Catalogs\TerrainTypeResource;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\FoClientResource;
use Modules\FieldOps\Filament\Resources\FoMaintenancePlanResource;
use Modules\FieldOps\Filament\Resources\FoMaintenanceRequestResource;
use Modules\FieldOps\Filament\Resources\FoMaintenanceWorkOrderResource;
use Modules\FieldOps\Filament\Resources\StructureResource;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-935 (022 part B, slice B1): the Field Operations menu.
 *
 * Order Sites, Clients, Requests, Work orders, Maintenance plans, Catalogs; the group has no icon so
 * every entry shows its own; the nine catalogs hang under one «Catalogs» parent (super admin only)
 * that keeps the `/catalogs/...` URLs; the pole resource uses the approved conical-pole drawing.
 *
 * Labels are read from the lang files, never hard-coded: part A renames the texts in another PR.
 * One role per test method: Filament's NavigationManager is a scoped binding the test client reuses
 * across ->get() calls.
 */
final class FieldOpsMenuTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<class-string<\Filament\Resources\Resource>> */
    private const CATALOGS = [
        TerrainTypeResource::class,
        StructureTypeResource::class,
        FoMaintenanceTypeResource::class,
        LuminaireFrameTypeResource::class,
        LuminaireSubgroupResource::class,
        LuminaireTypeResource::class,
        AccessTypeResource::class,
        SafetyTypeResource::class,
        ElectricalBoardTypeResource::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach (['super_admin', 'admin', 'technician'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The five entries an admin sees, in the order the owner asked for. */
    private function adminLabels(): array
    {
        return [
            __('fieldops::resource.complexes.navigation'),
            __('fieldops::resource.clients.navigation'),
            __('fieldops::resource.maintenance_requests.navigation_label'),
            __('fieldops::resource.work_orders.navigation'),
            __('fieldops::resource.maintenance_plans.navigation'),
        ];
    }

    private function catalogLabels(): array
    {
        return array_map(fn (string $resource): string => $resource::getNavigationLabel(), self::CATALOGS);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function sidebarAs(string $role, string $path = '/'): string
    {
        return $this->actingAs($this->userWithRole($role))->get($path)->assertSuccessful()->getContent();
    }

    // ── Order ──

    public function test_admin_sees_the_fieldops_entries_in_the_requested_order(): void
    {
        $html = $this->sidebarAs('admin');

        $positions = [];
        foreach ($this->adminLabels() as $label) {
            $positions[$label] = strpos($html, $this->itemButton($html, $label));
        }

        $sorted = $positions;
        asort($sorted);
        $this->assertSame(array_keys($positions), array_keys($sorted), 'Sidebar order is not Sites, Clients, Requests, Work orders, Maintenance plans.');

        $this->assertFalse($this->hasItem($html, __('fieldops::resource.catalogs.navigation')), 'An admin must not see Catalogs.');
        $this->assertFalse($this->hasItem($html, __('fieldops::resource.work_orders.my_work_orders.navigation')), 'My work orders is for technicians.');
    }

    public function test_super_admin_sees_catalogs_after_maintenance_plans(): void
    {
        $html = $this->sidebarAs('super_admin');

        $plans = strpos($html, $this->itemButton($html, __('fieldops::resource.maintenance_plans.navigation')));
        $catalogs = strpos($html, $this->itemButton($html, __('fieldops::resource.catalogs.navigation')));

        $this->assertGreaterThan($plans, $catalogs, 'Catalogs must come after Maintenance plans.');
    }

    // ── Catalogs: one parent, nine children ──

    public function test_catalogs_is_one_parent_with_the_first_catalog_as_url(): void
    {
        $parent = collect(Filament::getPanel('admin')->getNavigationItems())
            ->first(fn (NavigationItem $item): bool => $item->getKey() === CatalogsNavigation::KEY);

        $this->assertNotNull($parent, 'The admin panel has no «Catalogs» item.');
        $this->assertSame(__('fieldops::resource.catalogs.navigation'), $parent->getLabel());
        $this->assertSame(__('navigation.groups.field_operations'), $parent->getGroup());
        $this->assertNotEmpty($parent->getIcon(), 'A parent item needs an icon.');
        $this->assertSame(TerrainTypeResource::getUrl(), $parent->getUrl());
    }

    public function test_the_nine_catalogs_point_at_the_parent_and_keep_their_urls(): void
    {
        $this->assertCount(9, self::CATALOGS);

        foreach (self::CATALOGS as $resource) {
            $this->assertSame(CatalogsNavigation::KEY, $resource::getNavigationParentItem(), "{$resource} is not under Catalogs.");
            $this->assertStringStartsWith('catalogs/', $resource::getSlug(), "{$resource} lost its /catalogs/ URL.");
            $this->assertTrue($resource::shouldRegisterNavigation(), "{$resource} left the navigation.");
        }

        // Unique sort values keep the children in a fixed order.
        $sorts = array_map(fn (string $resource): ?int => $resource::getNavigationSort(), self::CATALOGS);
        $this->assertSame($sorts, array_values(array_unique($sorts)), 'Two catalogs share a sort value.');
    }

    public function test_super_admin_sees_catalogs_with_nine_children_inside_a_catalog(): void
    {
        $html = $this->sidebarAs('super_admin', '/catalogs/terrain-types');

        $parent = $this->itemButton($html, __('fieldops::resource.catalogs.navigation'));
        $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $parent, 'Catalogs is a parent, not a leaf.');

        $parentAt = strpos($html, $parent);
        foreach ($this->catalogLabels() as $label) {
            $child = $this->itemButton($html, $label);
            $this->assertStringContainsString('fi-sidebar-item-grouped-border', $child, "{$label} has no tree marker.");
            $this->assertGreaterThan($parentAt, strpos($html, $child), "{$label} is not rendered after Catalogs.");
        }
    }

    public function test_the_nine_catalogs_stay_folded_outside_the_catalogs(): void
    {
        $html = $this->sidebarAs('super_admin');

        $this->itemButton($html, __('fieldops::resource.catalogs.navigation'));
        foreach ($this->catalogLabels() as $label) {
            $this->assertFalse($this->hasItem($html, $label), "{$label} is open outside the catalogs.");
        }
    }

    public function test_admin_sees_none_of_the_catalogs(): void
    {
        $html = $this->sidebarAs('admin');

        foreach ([__('fieldops::resource.catalogs.navigation'), ...$this->catalogLabels()] as $label) {
            $this->assertFalse($this->hasItem($html, $label), "An admin sees «{$label}».");
        }
    }

    public function test_every_catalog_url_is_200_for_super_admin(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        foreach (self::CATALOGS as $resource) {
            $this->get('/' . $resource::getSlug())->assertOk();
        }
    }

    public function test_every_catalog_url_is_403_for_admin(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        foreach (self::CATALOGS as $resource) {
            $this->get('/' . $resource::getSlug())->assertForbidden();
        }
    }

    // ── Technician ──

    public function test_a_technician_still_only_sees_my_work_orders(): void
    {
        $html = $this->sidebarAs('technician');

        $this->itemButton($html, __('fieldops::resource.work_orders.my_work_orders.navigation'));

        foreach ([...$this->adminLabels(), __('fieldops::resource.catalogs.navigation'), ...$this->catalogLabels()] as $label) {
            $this->assertFalse($this->hasItem($html, $label), "A technician sees «{$label}».");
        }
    }

    // ── Icons ──

    public function test_the_group_has_no_icon_and_keeps_its_key(): void
    {
        $group = collect(Filament::getPanel('admin')->getNavigationGroups())
            ->first(fn ($group): bool => $group instanceof NavigationGroup && $group->getLabel() === __('navigation.groups.field_operations'));

        $this->assertNotNull($group, 'The «Field Operations» group is gone.');
        $this->assertNull($group->getIcon(), 'A group icon makes Filament hide the icon of every entry.');
    }

    public function test_every_fieldops_entry_has_an_icon(): void
    {
        foreach ([
            ComplexResource::class,
            FoClientResource::class,
            FoMaintenanceRequestResource::class,
            FoMaintenanceWorkOrderResource::class,
            FoMaintenancePlanResource::class,
            MyWorkOrders::class,
            ...self::CATALOGS,
        ] as $class) {
            $this->assertNotEmpty($class::getNavigationIcon(), "{$class} has no navigation icon.");
        }

        $html = $this->sidebarAs('super_admin', '/catalogs/terrain-types');

        foreach ([...$this->adminLabels(), __('fieldops::resource.catalogs.navigation'), ...$this->catalogLabels()] as $label) {
            $this->assertStringContainsString('fi-sidebar-item-icon', $this->itemButton($html, $label), "«{$label}» shows no icon.");
        }
    }

    public function test_the_technician_entry_has_an_icon(): void
    {
        $html = $this->sidebarAs('technician');

        $this->assertStringContainsString(
            'fi-sidebar-item-icon',
            $this->itemButton($html, __('fieldops::resource.work_orders.my_work_orders.navigation')),
        );
    }

    // ── Pole icon ──

    public function test_the_structure_resource_uses_the_conical_pole_drawing(): void
    {
        $icon = StructureResource::getNavigationIcon();

        $this->assertSame('fieldops-pole-conical', $icon);

        $svg = svg($icon)->toHtml();
        $this->assertStringContainsString('viewBox="0 0 32 46"', $svg);
        $this->assertStringContainsString('currentColor', $svg, 'The icon must follow the sidebar colours.');

        $file = base_path('Modules/FieldOps/resources/icons/pole-conical.svg');
        $this->assertFileExists($file);
        $this->assertFalse(is_executable($file), 'The icon file must not be executable.');
    }

    // ── helpers (same approach as AiManagementNavigationTest) ──

    private function hasItem(string $html, string $label): bool
    {
        return $this->findItemButton($html, $label) !== null;
    }

    private function itemButton(string $html, string $label): string
    {
        return $this->findItemButton($html, $label) ?? $this->fail("The sidebar has no item labelled \"{$label}\".");
    }

    /** The `<a class="fi-sidebar-item-btn">` of the sidebar item with exactly this label. */
    private function findItemButton(string $html, string $label): ?string
    {
        foreach (preg_split('/<a\b/', $html) as $chunk) {
            $chunk = strstr($chunk, '</a>', true) ?: $chunk;

            if (str_contains($chunk, 'fi-sidebar-item-btn')
                && preg_match('/class="fi-sidebar-item-label"[^>]*>\s*' . preg_quote(e($label), '/') . '\s*<\//', $chunk) === 1) {
                return '<a' . $chunk;
            }
        }

        return null;
    }
}
