<?php

namespace Tests\Feature;

use Filament\Navigation\NavigationItem;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The Website cluster nests its pages under four group items (Publishing,
 * Content, Site settings, Inbox) that have no URL. They are headers, not
 * links, and must look different from the clickable rows. The sidebar view
 * override marks them with `fi-sidebar-item-header` and the admin theme
 * styles that class.
 */
class SidebarHeaderItemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        filament()->setCurrentPanel(filament()->getPanel('admin'));
    }

    public function test_an_item_without_url_that_groups_children_is_rendered_as_a_header(): void
    {
        $html = $this->render(null, [NavigationItem::make('General')->url('/general')->icon('heroicon-o-home')]);

        $this->assertMatchesRegularExpression('/<li\s+class="[^"]*\bfi-sidebar-item-header\b/', $html);
        $this->assertMatchesRegularExpression('/<a[^>]*aria-disabled="true"[^>]*class="fi-sidebar-item-btn"/s', $html);
    }

    public function test_a_clickable_item_is_not_a_header(): void
    {
        $html = $this->render('/website', [NavigationItem::make('General')->url('/general')->icon('heroicon-o-home')]);

        $this->assertStringNotContainsString('fi-sidebar-item-header', $html);
        $this->assertStringNotContainsString('aria-disabled', $html);
        $this->assertStringContainsString('href="/website"', $html);
    }

    public function test_an_item_without_url_and_without_children_is_not_a_header(): void
    {
        $html = $this->render(null, []);

        $this->assertStringNotContainsString('fi-sidebar-item-header', $html);
    }

    public function test_the_admin_theme_styles_the_header_as_non_interactive(): void
    {
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertMatchesRegularExpression(
            '/\.fi-sidebar-item-header\s*>\s*\.fi-sidebar-item-btn\s*\{[^}]*cursor:\s*default/s',
            $css,
        );
        $this->assertMatchesRegularExpression(
            '/\.fi-sidebar-item-header\s*>\s*\.fi-sidebar-item-btn\s+\.fi-sidebar-item-label\s*\{[^}]*text-transform:\s*uppercase/s',
            $css,
        );
    }

    /**
     * CLA-797: Website › header › page. The header is a label: neither its icon (which Filament
     * requires on a parent item) nor a dot of its own. Each page without an icon draws the dot of
     * the tree, like the items of every other group.
     */
    public function test_a_header_draws_no_icon_nor_dot_and_its_pages_draw_the_dot_tree(): void
    {
        $header = NavigationItem::make('Publishing')->icon('heroicon-o-paper-airplane')->childItems([
            NavigationItem::make('Page publications')->url('/website/page-publications'),
            NavigationItem::make('Publications')->url('/website/publications')->badge('3'),
        ]);

        $html = Blade::render(
            '<x-filament-panels::sidebar.item label="Website" url="/website" active :child-items="$children" />',
            ['children' => [$header]],
        );

        $this->assertSame(2, substr_count($html, 'class="fi-sidebar-item-grouped-border"'), 'One dot per page, none for the header.');
        $this->assertStringNotContainsString('fi-sidebar-item-icon', $html);
        $this->assertStringContainsString('fi-sidebar-item-header', $html);
        $this->assertStringContainsString('Page publications', $html);
        $this->assertMatchesRegularExpression('/fi-sidebar-item-badge-ctn.*?>\s*.*?3/s', $html);
    }

    /** An item that keeps an icon still draws it instead of a dot (unchanged behaviour). */
    public function test_a_nested_item_with_an_icon_draws_the_icon_and_no_dot(): void
    {
        $html = Blade::render(
            '<x-filament-panels::sidebar.item label="Website" url="/website" active :child-items="$children" />',
            ['children' => [NavigationItem::make('General')->url('/general')->icon('heroicon-o-home')]],
        );

        $this->assertStringContainsString('fi-sidebar-item-icon', $html);
        $this->assertStringNotContainsString('class="fi-sidebar-item-grouped-border"', $html);
    }

    /** @param array<NavigationItem> $children */
    private function render(?string $url, array $children): string
    {
        return Blade::render(
            '<x-filament-panels::sidebar.item :label="$label" :url="$url" icon="heroicon-o-cog-6-tooth" :child-items="$children" />',
            ['label' => 'Site settings', 'url' => $url, 'children' => $children],
        );
    }
}
