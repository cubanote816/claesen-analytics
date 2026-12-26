<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\WebsiteNavigationGroups;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-808: the Claesen sidebar's "Content & Website" group.
 *
 * - The Website cluster's four groups are top-level items (no "Website" item above them).
 * - A new "Apps" parent links to the other Claesen apps: Safety Hub and the new Claesen website
 *   (marked as a demo). FIELDOPS and Client are hidden for now (2026-12-26).
 * - Nested leaves draw the tree marker (line + dot) next to their icon.
 *
 * Real HTTP GETs for the markup: the sidebar is panel layout, which only a full request renders.
 */
final class ClaesenSidebarAppsTest extends TestCase
{
    use RefreshDatabase;

    private const APPS = [
        'safety_hub' => ['label' => 'Safety Hub', 'url' => 'https://safety.claesen-verlichting.be/'],
        'website' => ['label' => 'Claesen website', 'url' => 'https://stage-claesen-v2.neluvora.com/'],
    ];

    /** Kept in the code but hidden from the sidebar. */
    private const HIDDEN_APPS = [
        'fieldops' => ['label' => 'FIELDOPS', 'url' => 'https://service.claesen-verlichting.be/app/login'],
        'client' => ['label' => 'Client', 'url' => 'https://client.claesen-verlichting.be/'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function appsItem(): NavigationItem
    {
        $apps = collect(Filament::getPanel('admin')->getNavigationItems())
            ->first(fn (NavigationItem $item): bool => $item->getLabel() === __('navigation.apps.label'));

        $this->assertNotNull($apps, 'The admin panel has no "Apps" navigation item.');

        return $apps;
    }

    public function test_apps_is_a_parent_in_content_and_website_with_safety_hub_and_the_website(): void
    {
        $apps = $this->appsItem();

        $this->assertSame(__('navigation.groups.content_website'), $apps->getGroup());
        $this->assertSame('heroicon-o-squares-2x2', $apps->getIcon());
        $this->assertNull($apps->getUrl(), 'Apps is a parent only: without a URL its links are always shown.');

        $children = array_values(array_filter(
            $apps->getChildItems(),
            fn (NavigationItem $item): bool => $item->isVisible(),
        ));

        $this->assertSame(
            array_column(self::APPS, 'label'),
            array_map(fn (NavigationItem $item): string => (string) $item->getLabel(), $children),
        );

        foreach (array_values(self::APPS) as $index => $app) {
            $this->assertSame($app['url'], $children[$index]->getUrl());
            $this->assertTrue($children[$index]->shouldOpenUrlInNewTab(), "{$app['label']} must open in a new tab.");
            $this->assertNotEmpty($children[$index]->getIcon(), "{$app['label']} needs an icon, like every leaf.");
        }

        $this->assertNull($children[0]->getBadge(), 'Safety Hub is no longer a demo.');
        $this->assertSame(__('navigation.apps.demo'), $children[1]->getBadge(), 'The Claesen website is marked as a demo.');
        $this->assertSame('warning', $children[1]->getBadgeColor($children[1]->getBadge()));
    }

    public function test_the_apps_labels_exist_in_every_locale(): void
    {
        foreach (['nl', 'en', 'fr', 'de'] as $locale) {
            foreach (['label', 'demo'] as $key) {
                $this->assertNotSame("navigation.apps.{$key}", trans("navigation.apps.{$key}", [], $locale), "Missing navigation.apps.{$key} in {$locale}.");
            }
        }
    }

    public function test_the_sidebar_renders_the_groups_and_apps_without_the_old_links(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/')->assertSuccessful()->getContent();

        // The old loose links are gone: Apps replaces them.
        $this->assertStringNotContainsString('backend.claesen-verlichting.be', $html);
        $this->assertStringNotContainsString('href="https://service.claesen-verlichting.be/"', $html);
        // And there is no "Website" item above the four groups: nothing in the sidebar links to
        // the cluster's landing page. (The label alone is not enough: the Documentation group has
        // a "Website" user guide.)
        $clusterUrl = \App\Filament\Clusters\Website\WebsiteCluster::getUrl(panel: 'admin');
        $this->assertDoesNotMatchRegularExpression(
            '/href="' . preg_quote($clusterUrl, '/') . '"[^>]*>(?:(?!<\/a>).)*fi-sidebar-item-label/s',
            $html,
            'A sidebar item still links to the Website cluster landing page.',
        );

        foreach (self::APPS as $app) {
            $button = $this->itemButton($html, $app['label']);

            $this->assertStringContainsString('href="' . $app['url'] . '"', $button);
            $this->assertStringContainsString('target="_blank"', $button);
            $this->assertStringContainsString('fi-sidebar-item-icon', $button);
            $this->assertStringContainsString('fi-sidebar-item-grouped-border', $button, "{$app['label']} lost its tree marker.");
        }

        $this->assertStringContainsString(__('navigation.apps.demo'), $this->itemButton($html, self::APPS['website']['label']));
        $this->assertStringNotContainsString(__('navigation.apps.demo'), $this->itemButton($html, self::APPS['safety_hub']['label']));

        foreach (self::HIDDEN_APPS as $app) {
            $this->assertStringNotContainsString('href="' . $app['url'] . '"', $html, "{$app['label']} must be hidden.");
        }

        // Parents: icon only, no tree marker.
        foreach ([...array_map(WebsiteNavigationGroups::label(...), WebsiteNavigationGroups::all()), __('navigation.apps.label')] as $parent) {
            $button = $this->itemButton($html, $parent);

            $this->assertStringContainsString('fi-sidebar-item-icon', $button, "{$parent} lost its icon.");
            $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $button, "{$parent} is a parent, not a leaf.");
        }

        // A Website leaf: icon and tree marker together, as in the reference image.
        $leaf = $this->itemButton($html, __('website.settings_sections.contact.label'));
        $this->assertStringContainsString('fi-sidebar-item-icon', $leaf);
        $this->assertStringContainsString('fi-sidebar-item-grouped-border', $leaf);
    }

    /**
     * Regression for the shared override: a grouped top-level item without an icon (Workforce &
     * Performance in the reference image) keeps its line and dot and draws no icon.
     */
    public function test_a_grouped_item_without_icon_still_draws_only_the_tree_marker(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = (string) $this->blade('<x-filament-panels::sidebar.item grouped label="Employees" url="#" />');

        $this->assertStringContainsString('fi-sidebar-item-grouped-border', $html);
        $this->assertStringNotContainsString('fi-sidebar-item-icon', $html);
    }

    /** The `<a class="fi-sidebar-item-btn">` of the sidebar item with exactly this label. */
    private function itemButton(string $html, string $label): string
    {
        // Filament breaks the line right after `<a`, so split on the tag, not on "<a ".
        foreach (preg_split('/<a\b/', $html) as $chunk) {
            $chunk = strstr($chunk, '</a>', true) ?: $chunk;

            if (! str_contains($chunk, 'fi-sidebar-item-btn')) {
                continue;
            }

            if (preg_match('/class="fi-sidebar-item-label"[^>]*>\s*' . preg_quote(e($label), '/') . '\s*<\//', $chunk) === 1) {
                return '<a' . $chunk;
            }
        }

        $this->fail("The sidebar has no item labelled \"{$label}\".");
    }
}
