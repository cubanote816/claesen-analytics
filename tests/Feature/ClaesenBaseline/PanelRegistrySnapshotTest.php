<?php

declare(strict_types=1);

namespace Tests\Feature\ClaesenBaseline;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Panel;
use ReflectionClass;
use Tests\Feature\ClaesenBaseline\Support\MatchesBaselineSnapshot;
use Tests\TestCase;

/**
 * Freezes what the single Claesen panel registers today: its id and path, its
 * navigation groups, and every discovered resource, page and widget — plus, per
 * resource, whether it appears in the sidebar and whether it exposes a record
 * title (which is what makes it reachable through Filament's global search).
 *
 * The multi-organization plan keeps this panel untouched at path '' and adds a
 * second panel for Electro Bertels. This snapshot is what proves the first half
 * of that promise: the Claesen panel must keep exactly the same surface.
 */
final class PanelRegistrySnapshotTest extends TestCase
{
    use MatchesBaselineSnapshot;

    public function test_the_claesen_panel_registry_matches_the_baseline(): void
    {
        $panel = Filament::getPanel('admin');

        $lines = [
            'panel_id='.$panel->getId(),
            'panel_path='.($panel->getPath() === '' ? '<root>' : $panel->getPath()),
            'panel_is_default='.($panel->isDefault() ? 'yes' : 'no'),
            'spa_mode='.($panel->hasSpaMode() ? 'yes' : 'no'),
            'navigation_groups='.implode(',', array_map(
                static fn ($group): string => is_string($group) ? $group : ($group->getLabel() ?? '-'),
                $panel->getNavigationGroups()
            )),
        ];

        foreach ($this->sorted($panel->getResources()) as $resource) {
            $lines[] = sprintf(
                'resource %s | model=%s | slug=%s | navigation=%s | record_title=%s | globally_searchable=%s',
                $resource,
                $resource::getModel(),
                $resource::getSlug(),
                $resource::shouldRegisterNavigation() ? 'yes' : 'no',
                $resource::getRecordTitleAttribute() ?? '-',
                $this->isGloballySearchable($resource) ? 'yes' : 'no',
            );
        }

        foreach ($this->sorted($panel->getPages()) as $page) {
            $lines[] = 'page '.$page;
        }

        foreach ($this->sorted($panel->getWidgets()) as $widget) {
            $lines[] = 'widget '.$widget;
        }

        $this->assertMatchesBaselineSnapshot('panel-registry', implode("\n", $lines));
    }

    public function test_the_registered_panels_are_exactly_claesen_and_the_bertels_spike(): void
    {
        // F1/P6 spike (CLA-549): declared inversion. A third panel appearing
        // here without a matching phase ticket is the regression this guards.
        $this->assertSame(
            ['admin', 'bertels'],
            array_values(array_map(static fn (Panel $panel): string => $panel->getId(), Filament::getPanels())),
        );
    }

    public function test_the_bertels_panel_registers_only_the_website_cluster_of_its_own_site(): void
    {
        // Declared inversion (CLA-598, supersedes the CLA-549 spike's empty panel):
        // Bertels manages its own Website content — exactly the Website cluster's
        // three resources and its site-settings pages — and nothing else. Any other
        // resource appearing here without a phase ticket is the regression this guards.
        //
        // WU-S2 (2026-10-07): the single site-settings page became six, one per section of
        // the approved prototype. It is a declared change of the same surface, not a new one.
        //
        // Guides & Procedures (2026-10-28): the internal ETS6 Project Archive guide, shared with
        // the admin panel and gated to super_admin (Ets6ProjectArchiveGuide::canAccess()).
        //
        // CLA-704: the Users section (App\Filament\Bertels\Resources\Users\BertelsUserResource),
        // super_admin only and scoped to the Bertels organization, is registered by hand.
        //
        // CLA-720: the Website user guide (Modules\Website\Filament\Pages\WebsiteDocumentation),
        // the same page the admin panel discovers, registered by hand with its Documentation group.
        //
        // CLA-735: the Bertels users guide (App\Filament\Bertels\Pages\BertelsUsersDocumentation),
        // registered by hand on this panel only.
        //
        // KNX-75: the KNX staff section (App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource),
        // super_admin only and scoped to the Bertels organization, registered by hand.
        //
        // KNX-78: the Magazijn section (App\Filament\Bertels\Magazijn): the stock resource, the CAFCA
        // sync page and the guide, registered by hand, open only to the Electro Bertels warehouse users.
        $panel = Filament::getPanel('bertels');

        $this->assertSame('bertels', $panel->getId());
        $this->assertSame('bertels', $panel->getPath());
        $this->assertFalse($panel->isDefault());
        $this->assertSame(
            $this->sorted([
                \App\Filament\Bertels\Magazijn\Resources\ArchiveResource::class,
                \App\Filament\Bertels\Magazijn\Resources\CandidateResource::class,
                \App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource::class,
                \App\Filament\Bertels\Magazijn\Resources\StockResource::class,
                \App\Filament\Bertels\Resources\KnxStaff\KnxStaffResource::class,
                \App\Filament\Bertels\Resources\Users\BertelsUserResource::class,
                \App\Filament\Clusters\Website\Resources\AnnouncementResource::class,
                \App\Filament\Clusters\Website\Resources\ConsultationRequestResource::class,
                \App\Filament\Clusters\Website\Resources\MediaSlotResource::class,
                \App\Filament\Clusters\Website\Resources\ProjectResource::class,
            ]),
            $this->sorted($panel->getResources()),
        );
        $this->assertSame(
            $this->sorted([
                Dashboard::class,
                \App\Filament\Guides\Ets6ProjectArchiveGuide::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\AboutContentPage::class,
                \App\Filament\Clusters\Website\Pages\AddressSettingsPage::class,
                \App\Filament\Clusters\Website\Pages\ContactSettingsPage::class,
                \App\Filament\Clusters\Website\Pages\GeneralSettingsPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\HomeContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\KennisContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\SectorSportContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\SectorStadionsContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\SectorIndustrieContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\SectorPubliekContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\SectorenContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\PrivacyContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\UiContentPage::class,
                // CLA-798: discovered with the cluster, but canAccess() closes it on this panel (D-F).
                \App\Filament\Clusters\Website\Pages\NotFoundContentPage::class,
                \App\Filament\Clusters\Website\Pages\OpeningHoursSettingsPage::class,
                \App\Filament\Clusters\Website\Pages\PagePublicationReviewPage::class,
                \App\Filament\Clusters\Website\Pages\PrivacyConsentSettingsPage::class,
                \App\Filament\Clusters\Website\Pages\PublicationHistoryPage::class,
                \App\Filament\Clusters\Website\Pages\SocialLinksSettingsPage::class,
                \App\Filament\Clusters\Website\Pages\TranslationReviewPage::class,
                \App\Filament\Clusters\Website\WebsiteCluster::class, // a cluster is itself a page
                \Modules\Website\Filament\Pages\WebsiteDocumentation::class,
                \App\Filament\Bertels\Pages\BertelsUsersDocumentation::class,
                \App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage::class,
                \App\Filament\Bertels\Magazijn\Pages\MagazijnDocumentation::class,
                \App\Filament\Bertels\Magazijn\Pages\ZonesPage::class, // MAG-24
            ]),
            $this->sorted($panel->getPages()),
        );
        $this->assertSame([\App\Filament\Clusters\Website\WebsiteCluster::class], array_values($panel->getClusters()));
    }

    /**
     * @param  array<int|string, class-string>  $classes
     * @return array<int, class-string>
     */
    private function sorted(array $classes): array
    {
        $classes = array_values($classes);
        sort($classes);

        return $classes;
    }

    /**
     * Read the static opt-out without calling canGloballySearch(), which
     * evaluates canAccess() and therefore needs an authenticated user. Here we
     * only record the declared searchable surface.
     *
     * @param  class-string  $resource
     */
    private function isGloballySearchable(string $resource): bool
    {
        $property = (new ReflectionClass($resource))->getProperty('isGloballySearchable');

        return (bool) $property->getDefaultValue() && $resource::getRecordTitleAttribute() !== null;
    }
}
