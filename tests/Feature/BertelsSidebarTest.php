<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\WebsiteCluster;
use App\Filament\Clusters\Website\WebsiteNavigationGroups;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Website\Models\ConsultationRequest;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The Electro Bertels sidebar (design source of truth: odd/tasks/bertels-sidebar.reference.html).
 *
 * Real HTTP GETs, not Livewire::test: the sidebar is panel layout, which only a full request
 * renders. Each panel gets its own test method because Filament's NavigationManager is a scoped
 * binding the test client reuses across ->get() calls (see BertelsPanelAccessTest).
 */
final class BertelsSidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // The Website cluster only shows once the panel's own site row exists (CLA-598), so the
        // bertels sidebar has nothing to group without it.
        $organization = Organization::factory()->create(['slug' => 'electro-bertels']);
        Site::factory()->create(['organization_id' => $organization->id, 'key' => 'electro-bertels']);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_the_bertels_sidebar_renders_the_four_groups_in_the_reference_order(): void
    {
        $response = $this->actingAs($this->superAdmin())
            ->get('/bertels/website/settings-general')
            ->assertSuccessful();

        $groupMarker = fn (string $label): string => 'data-group-label="' . e($label) . '"';

        // Top-level items first (Dashboard, KNX), then the sections; panel switching moved to the topbar (CLA-644).
        $response->assertSeeInOrder([
            'fi-sidebar-nav',
            __('filament-panels::pages/dashboard.title'),
            __('navigation.knx'),
            $groupMarker(__('navigation.groups.content_website')),
            $groupMarker(__('navigation.groups.user_management')),
            $groupMarker(__('navigation.groups.magazijn')),
            $groupMarker(__('navigation.groups.guides_procedures')),
            $groupMarker(__('navigation.groups.documentation')),
        ], escape: false);

        // KNX-87 A4: the four sub-groups are parents inside «Content & Website», in the reference order.
        $response->assertSeeInOrder([
            $groupMarker(__('navigation.groups.content_website')),
            ...array_map(fn (string $group): string => e(WebsiteNavigationGroups::label($group)), WebsiteNavigationGroups::all()),
            $groupMarker(__('navigation.groups.user_management')),
        ], escape: false);

        $html = $response->getContent();

        // They are nested items (parents without URL), never top-level groups of their own.
        foreach (WebsiteNavigationGroups::all() as $group) {
            $this->assertStringNotContainsString($groupMarker(WebsiteNavigationGroups::label($group)), $html);
        }

        $this->assertStringContainsString('fi-sidebar-sub-group-items', $html);

        // Exactly one active item (General): the sub-group parents are active only through their child.
        $this->assertSame(1, substr_count($html, 'fi-sidebar-item fi-active'));

        // The groups are Filament's collapsible navigation groups, with their collapse button.
        $response->assertSee('fi-sidebar-group-collapse-btn', escape: false);
    }

    /** MAG-21: «Missing data» (Aanvullingen) sits between New products and Archive; MAG-24: «Zones» between Missing data and Archive. */
    public function test_the_warehouse_menu_lists_stock_sync_new_products_missing_data_zones_and_archive_in_that_order(): void
    {
        $response = $this->actingAs($this->superAdmin())
            ->get('/bertels/website/settings-general')
            ->assertSuccessful();

        $response->assertSeeInOrder([
            'data-group-label="' . e(__('navigation.groups.magazijn')) . '"',
            e(__('magazijn.stock.navigation_label')),
            e(__('magazijn.sync.navigation_label')),
            e(__('magazijn.candidates.navigation_label')),
            e(__('magazijn.suggestions.navigation_label')),
            e(__('magazijn.zones.navigation_label')),
            e(__('magazijn.archive.navigation_label')),
            'data-group-label="' . e(__('navigation.groups.guides_procedures')) . '"',
        ], escape: false);
        $response->assertSee('/bertels/magazijn-aanvullingen', escape: false);
        $response->assertSee('/bertels/magazijn-zones', escape: false);
    }

    public function test_the_bertels_sidebar_style_hook_is_present_and_the_width_is_the_admin_width(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/bertels')
            ->assertSuccessful()
            ->assertSee('<style id="bertels-sidebar-theme">', escape: false)
            ->assertSee('--sidebar-width: 20rem', escape: false)
            ->assertDontSee('--sidebar-width: 11.25rem', escape: false);
    }

    /**
     * Only the colours are Bertels' own. Switching panels must not change a single dimension, so the
     * layout settings are read from both panels and compared instead of being restated here.
     */
    public function test_the_bertels_panel_shares_the_admin_panel_layout_settings(): void
    {
        $admin = Filament::getPanel('admin');
        $bertels = Filament::getPanel('bertels');

        $this->assertSame($admin->getSidebarWidth(), $bertels->getSidebarWidth());
        $this->assertSame($admin->getFontFamily(), $bertels->getFontFamily());
        $this->assertSame($admin->getFontProvider(), $bertels->getFontProvider());
        $this->assertSame($admin->getFontUrl(), $bertels->getFontUrl());
        $this->assertSame($admin->getBrandLogoHeight(), $bertels->getBrandLogoHeight());
        $this->assertSame('Outfit', $bertels->getFontFamily());
    }

    /**
     * Regression: an unterminated Blade comment in the theme view printed its raw text as visible
     * content above the layout, pushing the Bertels topbar/sidebar/content ~48px lower than Claesen.
     * Nothing but the style block may come out of the hook.
     */
    public function test_the_bertels_theme_view_renders_only_its_style_block_and_no_stray_text(): void
    {
        $html = view('filament.bertels.sidebar-theme')->render();

        $this->assertStringStartsWith('<style id="bertels-sidebar-theme">', ltrim($html));
        $this->assertStringEndsWith('</style>', rtrim($html));
        $this->assertStringNotContainsString('{{--', $html);
        $this->assertStringNotContainsString('--}}', $html);

        $page = $this->actingAs($this->superAdmin())->get('/bertels/website/settings-general')->assertSuccessful()->getContent();

        $this->assertStringNotContainsString('{{--', $page);
        $this->assertStringNotContainsString('Bertels panel sidebar (design source', $page);
    }

    /**
     * The shared header override renders `.claesen-page-header-*` on both panels, but only the Claesen Vite
     * theme styled them. Bertels must carry the same spacing rules (scoped), and Claesen must not get them twice.
     */
    public function test_the_bertels_panel_ports_the_claesen_page_header_spacing(): void
    {
        $theme = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));
        $this->assertStringContainsString('.claesen-page-header-breadcrumbs {', $theme);
        $this->assertSame(1, preg_match('/\.claesen-page-header-breadcrumbs \{\s*display: none;\s*margin-bottom: 0\.75rem;/', $theme));

        $bertels = $this->actingAs($this->superAdmin())->get('/bertels')->assertSuccessful()->getContent();
        $this->assertSame(1, preg_match('/<style id="bertels-layout-theme">(.*?)<\/style>/s', $bertels, $match));
        $this->assertMatchesRegularExpression('/body\.fi-panel-bertels \.claesen-page-header-breadcrumbs \{\s*display: none;\s*margin-bottom: 0\.75rem;/', $match[1]);
        $this->assertMatchesRegularExpression('/@media \(min-width: 640px\) \{\s*body\.fi-panel-bertels \.claesen-page-header-breadcrumbs \{\s*display: block;/', $match[1]);
        $this->assertDoesNotMatchRegularExpression('/(^|[},])\s*\.claesen-page-header/m', $match[1]);
    }

    /**
     * The theme is a colour skin: no size, spacing or typography declaration may survive in it, or
     * the Bertels sidebar would drift from the Claesen one again.
     */
    public function test_the_bertels_theme_does_not_hard_code_dimensions_or_typography(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/bertels')->assertSuccessful()->getContent();

        $this->assertSame(1, preg_match('/<style id="bertels-sidebar-theme">(.*?)<\/style>/s', $html, $match));

        $css = (string) preg_replace('/\/\*.*?\*\//s', '', $match[1]);

        foreach (['180px', '11px', '10px', '8px', '13px', '11.25rem'] as $oldSize) {
            $this->assertStringNotContainsString($oldSize, $css, "The old Bertels size {$oldSize} is still hard-coded.");
        }

        $this->assertDoesNotMatchRegularExpression(
            '/(?<![\w-])(font-size|font-weight|font-family|line-height|letter-spacing|padding[\w-]*|margin[\w-]*|width|height|min-height|min-width|gap|column-gap|row-gap|border-radius)\s*:/',
            $css,
            'The Bertels theme must only set colours; dimensions and typography come from the shared panel layout.',
        );
    }

    public function test_the_claesen_admin_sidebar_does_not_get_the_bertels_style_or_flat_items(): void
    {
        $response = $this->actingAs($this->superAdmin())
            ->get('/')
            ->assertSuccessful()
            ->assertDontSee('bertels-sidebar-theme', escape: false)
            ->assertSee('--sidebar-width: 20rem', escape: false);

        // Claesen keeps its single "Content & Website" group; the cluster's four sections are not
        // promoted to top-level groups there.
        $response->assertSee('data-group-label="' . e(__('navigation.groups.content_website')) . '"', escape: false);

        foreach (WebsiteNavigationGroups::all() as $group) {
            $response->assertDontSee('data-group-label="' . e(WebsiteNavigationGroups::label($group)) . '"', escape: false);
        }
    }

    /**
     * Both panels run in SPA mode, and Livewire's navigate merges <head> instead of replacing it, so
     * an unscoped theme <style> survives a panel switch and restyles the other panel. Every rule
     * must hang off the bertels body class (Filament puts `fi-panel-{id}` on <body>).
     */
    public function test_the_bertels_theme_style_is_scoped_to_the_bertels_panel_body(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/bertels')->assertSuccessful()->getContent();

        $this->assertSame(1, preg_match('/<style id="bertels-sidebar-theme">(.*?)<\/style>/s', $html, $match));

        $css = (string) preg_replace('/\/\*.*?\*\//s', '', $match[1]);

        $this->assertStringNotContainsString(':root', $css);
        $this->assertStringNotContainsString('html .fi-', $css);
        $this->assertStringContainsString('body.fi-panel-bertels {', $css);

        // Every selector of every rule (incl. those inside @media) starts with the scope.
        preg_match_all('/([^{}]+)\{/', (string) preg_replace('/@media[^{]*\{/', '', $css), $rules);
        $selectors = collect($rules[1])
            ->flatMap(fn (string $list): array => explode(',', $list))
            ->map(fn (string $selector): string => trim($selector))
            ->filter();

        $this->assertNotEmpty($selectors);

        foreach ($selectors as $selector) {
            $this->assertStringStartsWith('body.fi-panel-bertels', $selector, "Unscoped selector in the bertels theme: {$selector}");
        }
    }

    public function test_the_panel_switch_links_are_excluded_from_spa_navigation_on_both_panels(): void
    {
        $user = $this->superAdmin();

        foreach (['admin', 'bertels'] as $panelId) {
            $panel = Filament::getPanel($panelId);

            $this->assertTrue($panel->hasSpaMode(), "{$panelId} is expected to run in SPA mode.");
            $this->assertContains('*/switch-panel/*', $panel->getSpaUrlExceptions(), "{$panelId} must exclude the panel switch from SPA navigation.");
        }

        $html = $this->actingAs($user)->get('/bertels')->assertSuccessful()->getContent();

        $this->assertSame(1, preg_match('/<a\b[^>]*href="[^"]*\/switch-panel\/admin[^"]*"[^>]*>/', $html, $link));
        $this->assertStringNotContainsString('wire:navigate', $link[0], 'The switch link must be a full page load.');
    }

    /**
     * Every class sidebar-theme.blade.php styles must exist in Filament's rendered sidebar, and every
     * item must carry its label text: the app overrides Filament's sidebar item view, and after the
     * 5.10 upgrade that override rendered empty labels (Filament passes `label`, not the slot) while
     * every colour and contrast check still passed.
     */
    public function test_the_bertels_sidebar_markup_has_every_class_the_theme_targets_and_visible_labels(): void
    {
        $html = $this->actingAs($this->superAdmin())
            ->get('/bertels/website/settings-general')
            ->assertSuccessful()
            ->getContent();

        foreach ([
            'fi-sidebar', 'fi-sidebar-header', 'fi-sidebar-nav', 'fi-sidebar-nav-groups', 'fi-sidebar-group-items',
            'fi-sidebar-group-btn', 'fi-sidebar-group-label', 'fi-sidebar-group-collapse-btn', 'fi-sidebar-item-btn',
            'fi-sidebar-item-label', 'fi-sidebar-item-icon', 'fi-sidebar-item fi-active',
        ] as $class) {
            $this->assertStringContainsString($class, $html, "The theme targets .{$class}, but Filament no longer renders it.");
        }

        $this->assertSidebarItemLabelsAreRendered($html);
    }

    public function test_the_claesen_admin_sidebar_items_render_their_label_text(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/')->assertSuccessful()->getContent();

        $this->assertSidebarItemLabelsAreRendered($html);
    }

    private function assertSidebarItemLabelsAreRendered(string $html): void
    {
        $count = preg_match_all('/<span\b[^>]*\bclass="fi-sidebar-item-label"[^>]*>(.*?)<\/span>/s', $html, $matches);

        $this->assertGreaterThan(0, $count, 'The sidebar renders no item labels at all.');

        foreach ($matches[1] as $inner) {
            $text = trim(html_entity_decode(strip_tags((string) preg_replace('/<!--.*?-->/s', '', $inner))));

            $this->assertNotSame('', $text, 'A sidebar item renders an empty label: ' . trim($inner));
        }
    }

    /**
     * KNX-87 A4: the cluster nests its four sections on BOTH panels (no flat mode any more), with no
     * «Website» root item, and Bertels only lists the pages its user can open.
     */
    public function test_the_cluster_items_are_nested_on_both_panels(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['bertels', 'admin'] as $panelId) {
            Filament::setCurrentPanel(Filament::getPanel($panelId));

            $items = WebsiteCluster::getNavigationItems();

            $this->assertSame(
                array_map(fn (string $group): string => WebsiteNavigationGroups::label($group), WebsiteNavigationGroups::all()),
                array_map(fn ($item): string => (string) $item->getLabel(), $items),
                "{$panelId}: the four sections, in the reference order, with no «Website» root.",
            );

            foreach ($items as $group) {
                $this->assertSame(__('navigation.groups.content_website'), $group->getGroup());
                $this->assertNotEmpty($group->getChildItems(), "{$group->getLabel()} must nest its pages on {$panelId}.");
            }
        }

        $this->assertSame(__('navigation.groups.content_website'), WebsiteCluster::getNavigationGroup());
        $this->assertFalse(method_exists(WebsiteCluster::class, 'flatNavigationItems'));
    }

    public function test_the_claesen_only_content_pages_are_not_listed_on_bertels(): void
    {
        $this->actingAs($this->superAdmin());

        Filament::setCurrentPanel(Filament::getPanel('bertels'));

        $components = WebsiteCluster::getClusteredComponents();
        $forbidden = array_values(array_filter($components, fn (string $component): bool => ! ($component::shouldRegisterNavigation() && $component::canAccess())));

        $this->assertNotEmpty($forbidden, 'The cluster is expected to hold pages Bertels cannot open.');

        $listed = collect(WebsiteCluster::getNavigationItems())
            ->flatMap(fn ($group): array => $group->getChildItems())
            ->map(fn ($item): string => (string) $item->getLabel())
            ->all();

        foreach ($forbidden as $component) {
            foreach ($component::getNavigationItems() as $item) {
                $this->assertNotContains((string) $item->getLabel(), $listed, "{$component} answers 403 on Bertels and must not be in its menu.");
            }
        }

        $allowed = array_filter($components, fn (string $component): bool => $component::shouldRegisterNavigation() && $component::canAccess());
        $this->assertNotEmpty($allowed);
        $this->assertNotEmpty($listed);
    }

    public function test_the_bertels_panel_is_collapsible_on_desktop_and_no_group_has_an_icon(): void
    {
        $panel = Filament::getPanel('bertels');

        $this->assertTrue($panel->isSidebarCollapsibleOnDesktop());
        $this->assertSame(Filament::getPanel('admin')->getSidebarWidth(), $panel->getSidebarWidth());
        $this->assertSame(Filament::getPanel('admin')->getCollapsedSidebarWidth(), $panel->getCollapsedSidebarWidth());

        $groups = $panel->getNavigationGroups();
        $this->assertNotEmpty($groups);

        foreach ($groups as $group) {
            $this->assertInstanceOf(NavigationGroup::class, $group);
            $this->assertNull($group->getIcon(), 'No Bertels group may carry an icon: collapsed, each page shows its own.');
        }
    }

    public function test_the_initial_open_state_of_the_bertels_groups(): void
    {
        $groups = collect(Filament::getPanel('bertels')->getNavigationGroups())
            ->mapWithKeys(fn (NavigationGroup $group): array => [(string) $group->getLabel() => $group->isCollapsed()]);

        $this->assertTrue($groups->get(__('navigation.groups.user_management')));
        $this->assertTrue($groups->get(__('navigation.groups.guides_procedures')));
        $this->assertTrue($groups->get(__('navigation.groups.documentation')));
        $this->assertFalse($groups->get(__('navigation.groups.content_website')));
        $this->assertFalse($groups->get(__('navigation.groups.magazijn')));
    }

    public function test_every_bertels_sidebar_item_has_an_icon(): void
    {
        $html = $this->actingAs($this->superAdmin())
            ->get('/bertels/website/settings-general')
            ->assertSuccessful()
            ->getContent();

        $count = preg_match_all('/<a\b[^>]*class="fi-sidebar-item-btn"[^>]*>(.*?)<\/a>/s', $html, $matches);

        $this->assertGreaterThan(10, $count);

        foreach ($matches[1] as $inner) {
            $this->assertStringContainsString('fi-sidebar-item-icon', $inner, 'A sidebar item has no icon: ' . trim(strip_tags($inner)));
        }
    }

    public function test_the_collapsed_pending_dot_exists_on_bertels_only(): void
    {
        ConsultationRequest::factory()->create(['site_id' => Site::query()->where('key', 'electro-bertels')->value('id')]);

        $user = $this->superAdmin();

        $bertels = $this->actingAs($user)->get('/bertels/website/settings-general')->assertSuccessful()->getContent();

        $this->assertStringContainsString('class="fi-sidebar-item-badge-ctn"', $bertels, 'The fixture must render a badge.');
        $this->assertMatchesRegularExpression('/<span[^>]*class="bertels-sidebar-badge-dot"[^>]*>/', $bertels);
        $this->assertMatchesRegularExpression('/<span[^>]*x-show="! \$store\.sidebar\.isOpen"[^>]*class="bertels-sidebar-badge-dot"|<span[^>]*class="bertels-sidebar-badge-dot"[^>]*x-show="! \$store\.sidebar\.isOpen"/', $bertels);
        $this->assertMatchesRegularExpression('/<span[^>]*aria-hidden="true"[^>]*class="bertels-sidebar-badge-dot"|<span[^>]*class="bertels-sidebar-badge-dot"[^>]*aria-hidden="true"/', $bertels);
        // The collapsed link announces the number.
        $this->assertMatchesRegularExpression('/x-bind:aria-label="\$store\.sidebar\.isOpen \? null : \'[^\']*\(1\)\'"/', $bertels);
    }

    public function test_the_claesen_sidebar_has_no_pending_dot(): void
    {
        ConsultationRequest::factory()->create();

        $admin = $this->actingAs($this->superAdmin())->get('/')->assertSuccessful()->getContent();

        $this->assertStringContainsString('class="fi-sidebar-item-badge-ctn"', $admin, 'The fixture must render a badge.');
        $this->assertStringNotContainsString('class="bertels-sidebar-badge-dot"', $admin);
    }

    /**
     * KNX-87 A2: the content theme (palette tokens, tables, buttons, badges) is a second plain
     * <style> on this panel only, and every selector of it hangs off the Bertels body class.
     */
    public function test_the_bertels_content_theme_is_rendered_on_bertels_only_and_fully_scoped(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/bertels')->assertSuccessful()->getContent();

        $this->assertSame(1, preg_match_all('/<style id="bertels-content-theme">/', $html));
        $this->assertSame(1, preg_match('/<style id="bertels-content-theme">(.*?)<\/style>/s', $html, $match));

        $css = (string) preg_replace('/\/\*.*?\*\//s', '', $match[1]);

        $this->assertStringContainsString('body.fi-panel-bertels:where(.dark *)', $css);
        $this->assertStringNotContainsString(':root', $css);

        preg_match_all('/([^{}]+)\{/', (string) preg_replace('/@media[^{]*\{/', '', $css), $rules);
        $selectors = collect($rules[1])
            ->flatMap(fn (string $list): array => explode(',', $list))
            ->map(fn (string $selector): string => trim($selector))
            ->filter();

        $this->assertNotEmpty($selectors);

        foreach ($selectors as $selector) {
            $this->assertStringStartsWith('body.fi-panel-bertels', $selector, "Unscoped selector in the bertels content theme: {$selector}");
        }

        // Page-wide dark tokens of the approved palette.
        foreach (['#18181a', '#202022', '#333336', '#f07a2a', '#ee7203', '#16301f', '#372c12', '#3b1d1d', '#2b1e15'] as $token) {
            $this->assertStringContainsString($token, $css, "Palette token {$token} is missing.");
        }
    }

    /**
     * MAG-25 S6: the column resizer (CSS + plain JS, no Vite theme) is registered on the Bertels panel only, its CSS is
     * scoped to the Bertels body, the script only touches the tables that carry the marker and keeps the widths in the browser.
     */
    public function test_the_column_resizer_is_rendered_on_bertels_only_and_scoped(): void
    {
        $html = $this->actingAs($this->superAdmin())->get('/bertels')->assertSuccessful()->getContent();

        $this->assertSame(1, preg_match_all('/<style id="bertels-resizable-columns">/', $html));
        $this->assertSame(1, preg_match('/<style id="bertels-resizable-columns">(.*?)<\/style>/s', $html, $style));
        $this->assertSame(1, preg_match('/<script id="bertels-resizable-columns-script"[^>]*>(.*?)<\/script>/s', $html, $script));

        $css = (string) preg_replace('/\/\*.*?\*\//s', '', $style[1]);
        $this->assertStringNotContainsString(':root', $css);
        preg_match_all('/([^{}]+)\{/', (string) preg_replace('/@media[^{]*\{/', '', $css), $rules);
        $selectors = collect($rules[1])
            ->flatMap(fn (string $list): array => explode(',', $list))
            ->map(fn (string $selector): string => trim($selector))
            ->filter();
        $this->assertNotEmpty($selectors);
        foreach ($selectors as $selector) {
            $this->assertStringStartsWith('body.fi-panel-bertels', $selector, "Unscoped selector in the column resizer: {$selector}");
        }

        foreach (['data-bertels-resize', 'localStorage', 'dblclick'] as $needle) {
            $this->assertStringContainsString($needle, $script[1]);
        }
        $this->assertStringContainsString('fi-panel-bertels', $script[1], 'the script works on the Bertels panel only');
    }

    public function test_the_claesen_admin_panel_does_not_get_the_column_resizer(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/')
            ->assertSuccessful()
            ->assertDontSee('bertels-resizable-columns', escape: false)
            ->assertDontSee('data-bertels-resize', escape: false);
    }

    public function test_the_claesen_admin_panel_does_not_get_the_bertels_content_theme(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/')
            ->assertSuccessful()
            ->assertDontSee('bertels-content-theme', escape: false)
            ->assertDontSee('bertels-sidebar-badge-dot', escape: false);
    }

    public function test_the_bertels_gray_scale_is_the_explicit_palette(): void
    {
        $gray = Filament::getPanel('bertels')->getColors()['gray'];

        $this->assertIsArray($gray);
        $this->assertSame('#202022', $gray[900] ?? null);
        $this->assertSame('#18181a', $gray[950] ?? null);
        $this->assertSame('#f7f6f5', $gray[50] ?? null);
        $this->assertSame('#6f6f74', $gray[500] ?? null);
    }
}
