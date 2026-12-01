<?php

declare(strict_types=1);

namespace Tests\Feature;

use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Blade;
use Livewire\Component;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * CLA-754: characterization of the Filament view overrides that had no coverage (page header,
 * breadcrumbs, nested sidebar item). They pin the observable markup so a vendor upgrade that
 * changes the base view, or silently stops using our override, shows up as a failing test.
 *
 * DB-free on purpose: the views are rendered directly (the header through a throwaway Livewire
 * component, since the vendor view calls `$this->getRenderHookScopes()`).
 */
final class FilamentOverridesCharacterizationTest extends TestCase
{
    private function headerHtml(array $breadcrumbs, ?string $heading, ?string $subheading): string
    {
        $component = new class extends Component
        {
            public array $crumbs = [];

            public ?string $heading = null;

            public ?string $subheading = null;

            public function getRenderHookScopes(): array
            {
                return [];
            }

            public function render(): string
            {
                return <<<'BLADE'
                <div>
                    <x-filament-panels::header :breadcrumbs="$crumbs" :heading="$heading" :subheading="$subheading" />
                </div>
                BLADE;
            }
        };

        return Livewire::test($component, [
            'crumbs' => $breadcrumbs,
            'heading' => $heading,
            'subheading' => $subheading,
        ])->html();
    }

    public function test_the_header_override_renders_breadcrumbs_in_their_own_row_above_heading_and_subheading(): void
    {
        $html = $this->headerHtml(
            ['/panel/complexes' => 'Complexes', '/panel/complexes/1' => 'Stadium', 'Current'],
            'Edit stadium',
            'Fix the details',
        );

        $this->assertStringContainsString('claesen-page-header-wrap', $html);
        $this->assertStringContainsString('claesen-page-header-breadcrumbs', $html);
        $this->assertStringContainsString('fi-header-heading', $html);

        // Drop the wire:snapshot attribute (it repeats the props) so offsets reflect the markup.
        $html = substr($html, (int) strpos($html, '<div class="claesen-page-header-wrap"'));
        $this->assertStringContainsString('fi-header-subheading', $html);

        // Order: wrap, breadcrumbs row, then the <header> carrying heading and subheading.
        $positions = array_map(
            fn (string $needle): int|false => strpos($html, $needle),
            ['claesen-page-header-wrap', 'claesen-page-header-breadcrumbs', 'fi-breadcrumbs', '<header', 'Edit stadium', 'Fix the details'],
        );
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'The breadcrumbs row must sit above the heading/subheading header.');

        // The breadcrumbs row is outside the <header> element (the whole point of the override).
        $this->assertLessThan(strpos($html, '<header'), strpos($html, 'fi-breadcrumbs'));
        $this->assertMatchesRegularExpression('/<h1[^>]*class="[^"]*fi-header-heading[^"]*"[^>]*>\s*Edit stadium\s*<\/h1>/', $html);
        $this->assertMatchesRegularExpression('/<p[^>]*class="[^"]*fi-header-subheading[^"]*"[^>]*>\s*Fix the details\s*<\/p>/', $html);
    }

    public function test_the_header_override_omits_the_breadcrumbs_row_without_breadcrumbs(): void
    {
        $html = $this->headerHtml([], 'Dashboard', null);

        $this->assertStringContainsString('claesen-page-header-wrap', $html);
        $this->assertStringNotContainsString('claesen-page-header-breadcrumbs', $html);
        $this->assertStringNotContainsString('fi-header-subheading', $html);
        $this->assertStringContainsString('Dashboard', $html);
    }

    public function test_the_breadcrumbs_override_renders_links_labels_and_the_alpine_hook(): void
    {
        $unlinked = 'fieldops-breadcrumb-unlinked:type';

        // Inside a Livewire component: the override's @script block needs a component context.
        $component = new class extends Component
        {
            public array $crumbs = [];

            public function render(): string
            {
                return <<<'BLADE'
                <div><x-filament::breadcrumbs :breadcrumbs="$crumbs" /></div>
                BLADE;
            }
        };

        $html = Livewire::test($component, [
            'crumbs' => ['/panel/complexes' => 'Complexes', $unlinked => 'Terrains', 'Current page'],
        ])->html();

        $this->assertStringContainsString('fieldopsBreadcrumbs(', $html);
        $normalized = str_replace('\\u0022', '"', html_entity_decode($html));
        $this->assertStringContainsString('"typeLabelIndexes":[1]', $normalized);
        $this->assertStringContainsString('"totalEntries":3', $normalized);
        $this->assertStringContainsString('fi-breadcrumbs-list', $html);

        $this->assertMatchesRegularExpression('/<a[^>]*href="\/panel\/complexes"[^>]*class="fi-breadcrumbs-item-label"[^>]*>\s*Complexes\s*<\/a>/', $html);
        // "Type" segment and current page render as plain labels, not links.
        $this->assertMatchesRegularExpression('/<span class="fi-breadcrumbs-item-label">\s*Terrains\s*<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<span class="fi-breadcrumbs-item-label">\s*Current page\s*<\/span>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]*>\s*(Terrains|Current page)\s*<\/a>/', $html);
        $this->assertMatchesRegularExpression("/Alpine\\.data\\('fieldopsBreadcrumbs'/", $normalized);
    }

    public function test_a_nested_sidebar_item_renders_its_label_and_its_icon(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = NavigationItem::make('Nested page')->icon(Heroicon::Cog6Tooth)->url('/panel/nested');
        $group = NavigationItem::make('Nested group')->icon(Heroicon::Folder)->childItems([$page]);
        $root = NavigationItem::make('Website root')->icon(Heroicon::GlobeAlt)->childItems([$group]);

        $html = Blade::render(
            '<x-filament-panels::sidebar.item :label="$item->getLabel()" :icon="$item->getIcon()" :child-items="$item->getChildItems()" :url="$item->getUrl()" />',
            ['item' => $root],
        );

        foreach (['Website root', 'Nested group', 'Nested page'] as $label) {
            $this->assertMatchesRegularExpression(
                '/<span[^>]*class="fi-sidebar-item-label"[^>]*>\s*'.preg_quote($label, '/').'\s*<\/span>/',
                $html,
                "The sidebar item label '{$label}' must render (3 levels deep).",
            );
        }

        // One icon per item, including the nested ones, and no placeholder dot beside them.
        $this->assertSame(3, preg_match_all('/<svg[^>]*class="[^"]*fi-sidebar-item-icon[^"]*"/', $html));
        $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $html);
        $this->assertStringContainsString('href="/panel/nested"', $html);
    }
}
