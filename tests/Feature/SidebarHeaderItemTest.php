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

    /** @param array<NavigationItem> $children */
    private function render(?string $url, array $children): string
    {
        return Blade::render(
            '<x-filament-panels::sidebar.item :label="$label" :url="$url" icon="heroicon-o-cog-6-tooth" :child-items="$children" />',
            ['label' => 'Site settings', 'url' => $url, 'children' => $children],
        );
    }
}
