<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Intelligence\Filament\Navigation\AiManagementNavigation;
use Modules\Intelligence\Filament\Pages\AiProvidersPage;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-810: Intelligence Hub › AI Management › AI Providers, AI Usage & Costs (Claesen panel).
 *
 * Styled like Content & Website (CLA-808): the group has no icon, so its items show theirs, and
 * the two pages hang under "AI Management" with the tree marker next to their icon. Each page keeps
 * its own access rule; the parent only shows when the user can see at least one of them.
 *
 * One role per test method: Filament's NavigationManager is a scoped binding the test client
 * reuses across ->get() calls.
 */
final class AiManagementNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach (['super_admin', 'admin', 'financial_manager'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function sidebarAs(string $role): string
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $this->actingAs($user)->get('/')->assertSuccessful()->getContent();
    }

    public function test_ai_management_is_a_parent_in_intelligence_hub(): void
    {
        $parent = collect(Filament::getPanel('admin')->getNavigationItems())
            ->first(fn (NavigationItem $item): bool => $item->getKey() === AiManagementNavigation::KEY);

        $this->assertNotNull($parent, 'The admin panel has no "AI Management" item.');
        $this->assertSame(__('navigation.ai_management'), $parent->getLabel());
        $this->assertSame(__('navigation.groups.intelligence_hub'), $parent->getGroup());
        $this->assertNotEmpty($parent->getIcon(), 'A parent item needs an icon.');
        $this->assertNull($parent->getUrl(), 'Without a URL the sidebar always shows its pages.');
    }

    public function test_both_ai_pages_hang_under_ai_management(): void
    {
        foreach ([AiProvidersPage::class, AiUsageCostsPage::class] as $page) {
            foreach ($page::getNavigationItems() as $item) {
                $this->assertSame(AiManagementNavigation::KEY, $item->getParentItem(), "{$page} is not under AI Management.");
            }
        }
    }

    public function test_the_label_exists_in_every_locale(): void
    {
        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            $this->assertNotSame('navigation.ai_management', trans('navigation.ai_management', [], $locale), "Missing in {$locale}.");
        }
    }

    public function test_super_admin_sees_the_tree_with_icons(): void
    {
        $html = $this->sidebarAs('super_admin');

        $parent = $this->itemButton($html, __('navigation.ai_management'));
        $this->assertStringContainsString('fi-sidebar-item-icon', $parent, 'AI Management lost its icon.');
        $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $parent, 'AI Management is a parent, not a leaf.');

        foreach ([__('intelligence::ai_providers.navigation_label'), __('intelligence::ai_usage.navigation_label')] as $leaf) {
            $button = $this->itemButton($html, $leaf);
            $this->assertStringContainsString('fi-sidebar-item-icon', $button, "{$leaf} lost its icon.");
            $this->assertStringContainsString('fi-sidebar-item-grouped-border', $button, "{$leaf} lost its tree marker.");
        }

        // The two pages are rendered inside AI Management's children, after the parent.
        $parentAt = strpos($html, $parent);
        $this->assertGreaterThan($parentAt, strpos($html, $this->itemButton($html, __('intelligence::ai_providers.navigation_label'))));

        // The rest of the group stays top-level and, with no group icon, shows its own icon.
        $billing = $this->itemButton($html, __('intelligence::billing.navigation_label'));
        $this->assertStringContainsString('fi-sidebar-item-icon', $billing);
        $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $billing);
    }

    public function test_admin_sees_ai_management_with_ai_providers_only(): void
    {
        $html = $this->sidebarAs('admin');

        $this->itemButton($html, __('navigation.ai_management'));
        $this->itemButton($html, __('intelligence::ai_providers.navigation_label'));
        $this->assertFalse($this->hasItem($html, __('intelligence::ai_usage.navigation_label')), 'AI Usage & Costs is super_admin only.');
    }

    public function test_a_role_without_either_page_does_not_see_ai_management(): void
    {
        $html = $this->sidebarAs('financial_manager');

        $this->assertFalse($this->hasItem($html, __('navigation.ai_management')), 'An empty AI Management must not render.');
        $this->assertFalse($this->hasItem($html, __('intelligence::ai_providers.navigation_label')));
    }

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
        // Filament breaks the line right after `<a`, so split on the tag, not on "<a ".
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
