<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Support\ComplexLocationState;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Structure;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-909 (022 part C, PR7): tabs of the Sites list. S14 (2) / 027 point 2: «Location to check» = no coordinates, OR the
 * fake point 50.503887, 4.469936, OR no street, OR a street without a house number (no digit) — not «everything
 * not confirmed». S14 (3): «All» includes the hidden sites. «To review» (CLA-912: review reason and no manual
 * decision) is covered in ComplexSportsReviewFilamentTest; here it is only counted among the tabs.
 * The badges come from one aggregate query; the tabs narrow the same list that search and filters narrow.
 */
class ComplexSitesTabsFilamentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        config(['core.panel_mfa_enforced' => false]);

        foreach (['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['super_admin', 'admin', 'technician', 'project_manager'] as $role) {
            Role::findOrCreate($role, 'web')->syncPermissions(['fieldops.view-all-clients', 'fieldops.create', 'fieldops.update']);
        }

        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function list(?string $tab = null): Testable
    {
        $component = Livewire::test(ListComplexes::class);

        return $tab === null ? $component : $component->set('activeTab', $tab);
    }

    /** @param  array<string, mixed>  $attributes */
    private function site(array $attributes = []): Complex
    {
        return Complex::factory()->create($attributes);
    }

    private function confirmed(array $attributes = []): Complex
    {
        return $this->site($attributes + ['street' => 'Dorpsstraat 1', 'lat' => 51.1, 'lng' => 5.1, 'location_confirmed_at' => now()]);
    }

    private function approximate(array $attributes = []): Complex
    {
        return $this->site($attributes + ['street' => 'Dorpsstraat 2', 'lat' => 51.2, 'lng' => 5.2, 'location_confirmed_at' => null]);
    }

    private function toLocate(array $attributes = []): Complex
    {
        return $this->site($attributes + ['street' => 'Dorpsstraat 3', 'lat' => null, 'lng' => null, 'location_confirmed_at' => null]);
    }

    /** @return array<int, int> ids shown by the list in the given tab */
    private function ids(?string $tab = null): array
    {
        return $this->list($tab)->instance()->getTableRecords()->pluck('id')->sort()->values()->all();
    }

    /** @param  array<int, Complex>  $sites @return array<int, int> */
    private function idsOf(array $sites): array
    {
        return collect($sites)->pluck('id')->sort()->values()->all();
    }

    /** @return array<string, int> badge of each tab (the tab hands it over as text) */
    private function badges(Testable $component): array
    {
        return collect($component->instance()->getCachedTabs())->map(fn ($tab) => (int) $tab->getBadge())->all();
    }

    // ---------------------------------------------------------------- the tabs

    public function test_the_page_has_the_tabs_all_to_review_location_to_check_and_hidden_in_that_order(): void
    {
        $component = $this->list()->assertSuccessful();

        $tabs = $component->instance()->getCachedTabs();
        $this->assertSame(['all', 'to_review', 'location_to_check', 'hidden'], array_keys($tabs));
        $this->assertSame('all', $component->get('activeTab'));
        $this->assertSame(
            ['All', 'To review', 'Location to check', 'Hidden in LightAtlas'],
            collect($tabs)->map(fn ($tab) => $tab->getLabel())->values()->all(),
        );
        $component->assertSee('Location to check');
    }

    public function test_all_includes_the_hidden_sites(): void
    {
        $shown = $this->confirmed();
        $hidden = $this->confirmed(['is_sports_facility' => false]);
        $hiddenToLocate = $this->toLocate(['is_sports_facility' => false]);

        $this->assertSame($this->idsOf([$shown, $hidden, $hiddenToLocate]), $this->ids('all'));
        $this->list('all')->assertCanSeeTableRecords([$shown, $hidden, $hiddenToLocate]);
    }

    public function test_the_default_view_lists_what_it_listed_before(): void
    {
        $confirmed = $this->confirmed(['name' => 'A confirmed']);
        $approximate = $this->approximate(['name' => 'B approximate']);
        $toLocate = $this->toLocate(['name' => 'C to locate']);
        $hidden = $this->confirmed(['name' => 'D hidden', 'is_sports_facility' => false]);
        $deletedBefore = $this->confirmed(['name' => 'E deleted']);
        $deletedBefore->delete();

        // The page opens on every site (hidden and deleted-before ones too), by name, 25 per page.
        $component = $this->list();
        $this->assertSame(
            [$confirmed->id, $approximate->id, $toLocate->id, $hidden->id, $deletedBefore->id],
            $component->instance()->getTableRecords()->pluck('id')->all(),
        );
        $this->assertSame(25, $component->instance()->getTableRecordsPerPage());
        $this->assertSame(
            Complex::withTrashed()->orderBy('name')->pluck('id')->all(),
            $component->instance()->getTableRecords()->pluck('id')->all(),
        );
    }

    public function test_location_to_check_shows_a_site_for_each_of_the_four_conditions(): void
    {
        $noCoordinates = $this->toLocate();
        $noLng = $this->site(['street' => 'Dorpsstraat 4', 'lat' => 51.3, 'lng' => null, 'location_confirmed_at' => null]);
        $noLat = $this->site(['street' => 'Dorpsstraat 5', 'lat' => null, 'lng' => 5.3, 'location_confirmed_at' => null]);
        $fakePoint = $this->approximate(['lat' => '50.5038870', 'lng' => '4.4699360']);
        $noStreet = $this->approximate(['street' => null]);
        $blankStreet = $this->approximate(['street' => '   ']);
        $emptyStreet = $this->approximate(['street' => '']);
        $noNumber = $this->approximate(['street' => 'Dorpsstraat']);

        $inTab = [$noCoordinates, $noLng, $noLat, $fakePoint, $noStreet, $blankStreet, $emptyStreet, $noNumber];
        $this->assertSame($this->idsOf($inTab), $this->ids('location_to_check'));
        $this->list('location_to_check')->assertCanSeeTableRecords($inTab);
    }

    public function test_an_approximate_site_with_a_real_point_and_a_street_number_is_not_in_the_tab(): void
    {
        // The old rule («everything not confirmed») listed it; the owner's rule does not (027 point 2).
        $approximate = $this->approximate();
        $confirmed = $this->confirmed();
        $nearFake = $this->approximate(['lat' => '50.5038871', 'lng' => '4.4699360']);
        $onlyLatFake = $this->approximate(['lat' => '50.5038870', 'lng' => '4.4699361']);
        $numberFirst = $this->approximate(['street' => '12 Rue de la Gare']);
        $numberWithLetter = $this->approximate(['street' => 'Dorpsstraat 12/b']);

        $this->assertSame([], $this->ids('location_to_check'));
        $this->list('location_to_check')->assertCanNotSeeTableRecords([$approximate, $confirmed, $nearFake, $onlyLatFake, $numberFirst, $numberWithLetter]);
        $this->assertSame(0, $this->badges($this->list())['location_to_check']);
    }

    public function test_a_confirmed_site_is_not_excluded_for_being_confirmed(): void
    {
        $confirmedNoNumber = $this->confirmed(['street' => 'Dorpsstraat']);
        $confirmedNoStreet = $this->confirmed(['street' => null]);
        $confirmedFakePoint = $this->confirmed(['lat' => '50.5038870', 'lng' => '4.4699360']);
        $confirmedOk = $this->confirmed();

        $this->assertSame($this->idsOf([$confirmedNoNumber, $confirmedNoStreet, $confirmedFakePoint]), $this->ids('location_to_check'));
        $this->list('location_to_check')->assertCanNotSeeTableRecords([$confirmedOk]);
    }

    public function test_a_street_without_a_digit_counts_as_no_number_including_zonder_nummer(): void
    {
        // «z/n» / «zn» (zonder nummer) has no digit, so it is «no number».
        $zn = $this->confirmed(['street' => 'Kerkstraat z/n']);
        $znShort = $this->confirmed(['street' => 'Kerkstraat zn']);
        $withNumber = $this->confirmed(['street' => 'Kerkstraat 7']);

        $this->assertSame($this->idsOf([$zn, $znShort]), $this->ids('location_to_check'));
        $this->list('location_to_check')->assertCanNotSeeTableRecords([$withNumber]);
    }

    public function test_the_location_column_states_do_not_change_with_the_tab_rule(): void
    {
        $approximateOk = $this->approximate(['name' => 'A']);
        $confirmedNoNumber = $this->confirmed(['name' => 'B', 'street' => 'Dorpsstraat']);
        $toLocate = $this->toLocate(['name' => 'C']);

        $this->assertSame(
            ['approximate', 'confirmed', 'to_locate'],
            [
                ComplexLocationState::for($approximateOk)->value,
                ComplexLocationState::for($confirmedNoNumber)->value,
                ComplexLocationState::for($toLocate)->value,
            ],
        );
    }

    public function test_location_to_check_includes_hidden_sites_with_a_location_to_check(): void
    {
        $hiddenToLocate = $this->toLocate(['is_sports_facility' => false]);
        $hiddenApproximateOk = $this->approximate(['is_sports_facility' => false]);
        $hiddenConfirmed = $this->confirmed(['is_sports_facility' => false]);

        $this->assertSame([$hiddenToLocate->id], $this->ids('location_to_check'));
        $this->list('location_to_check')->assertCanNotSeeTableRecords([$hiddenApproximateOk, $hiddenConfirmed]);
    }

    public function test_hidden_shows_the_sites_that_are_not_sports_facilities(): void
    {
        $shown = $this->confirmed();
        $shownToLocate = $this->toLocate();
        $hiddenConfirmed = $this->confirmed(['is_sports_facility' => false]);
        $hiddenToLocate = $this->toLocate(['is_sports_facility' => false]);

        $this->assertSame($this->idsOf([$hiddenConfirmed, $hiddenToLocate]), $this->ids('hidden'));
        $this->list('hidden')->assertCanNotSeeTableRecords([$shown, $shownToLocate]);
    }

    public function test_going_back_to_all_shows_everything_again(): void
    {
        $shown = $this->confirmed();
        $hidden = $this->confirmed(['is_sports_facility' => false]);

        $component = $this->list('hidden')->assertCanNotSeeTableRecords([$shown]);
        $component->set('activeTab', 'all')->assertCanSeeTableRecords([$shown, $hidden]);
    }

    public function test_an_unknown_tab_does_not_narrow_the_list(): void
    {
        $shown = $this->confirmed();
        $hidden = $this->confirmed(['is_sports_facility' => false]);

        $this->list('no_such_tab')->assertSuccessful()->assertCanSeeTableRecords([$shown, $hidden]);
    }

    public function test_a_tab_can_be_opened_from_the_url(): void
    {
        $this->confirmed();
        $this->get('/complexes?tab=hidden')->assertOk();

        Livewire::withQueryParams(['tab' => 'hidden'])->test(ListComplexes::class)
            ->assertSuccessful()
            ->assertSet('activeTab', 'hidden');
    }

    // ---------------------------------------------------------------- badges

    public function test_the_badges_count_the_sites_of_each_tab(): void
    {
        $this->confirmed();
        $this->approximate();
        $this->toLocate();
        $this->confirmed(['is_sports_facility' => false]);
        $this->approximate(['is_sports_facility' => false]);
        $this->toLocate(['is_sports_facility' => false]);
        $this->confirmed();

        // All 7 (hidden ones included); to check = only the 2 without coordinates (1 shown + 1 hidden); hidden = 3.
        // The approximate sites have a real point and a street number: the old rule counted them (4), this one does not.
        $this->assertSame(['all' => 7, 'to_review' => 0, 'location_to_check' => 2, 'hidden' => 3], $this->badges($this->list()));
    }

    public function test_the_badges_are_zero_when_there_are_no_sites(): void
    {
        $this->assertSame(['all' => 0, 'to_review' => 0, 'location_to_check' => 0, 'hidden' => 0], $this->badges($this->list()));
    }

    public function test_the_badges_match_what_each_tab_lists(): void
    {
        $this->confirmed();
        $this->approximate();
        $this->toLocate(['is_sports_facility' => false]);
        $this->confirmed(['is_sports_facility' => false]);

        $badges = $this->badges($this->list());
        foreach ($badges as $tab => $count) {
            $this->assertSame($count, $this->list($tab)->instance()->getTableRecords()->total(), "badge of {$tab}");
        }
    }

    public function test_the_location_badge_equals_the_rows_for_every_condition(): void
    {
        $this->toLocate();
        $this->approximate(['lat' => '50.5038870', 'lng' => '4.4699360']);
        $this->approximate(['street' => null]);
        $this->confirmed(['street' => 'Dorpsstraat z/n', 'is_sports_facility' => false]);
        $this->approximate();
        $this->approximate();
        $this->confirmed();

        $badges = $this->badges($this->list());
        $this->assertSame(4, $badges['location_to_check']);
        $this->assertSame(4, $this->list('location_to_check')->instance()->getTableRecords()->total());
        $this->assertSame(7, $badges['all']);
    }

    public function test_the_badges_count_the_same_sites_the_list_can_show(): void
    {
        $deleted = $this->toLocate(['is_sports_facility' => false]);
        $deleted->delete();
        $this->confirmed();

        // A site deleted before still appears in the list, so it counts too.
        $this->assertSame(['all' => 2, 'to_review' => 0, 'location_to_check' => 1, 'hidden' => 1], $this->badges($this->list()));
    }

    public function test_the_badges_do_not_follow_the_search_or_the_filters(): void
    {
        $client = FoClient::factory()->create(['name' => 'Bocholt VV']);
        $this->toLocate(['client_id' => $client->id]);
        $this->toLocate();
        $this->confirmed(['is_sports_facility' => false]);

        $component = $this->list()->searchTable('Bocholt')->filterTable('client_id', $client->id);

        $this->assertSame(['all' => 3, 'to_review' => 0, 'location_to_check' => 2, 'hidden' => 1], $this->badges($component));
    }

    public function test_the_badges_come_from_one_aggregate_query(): void
    {
        $this->site(['is_sports_facility' => false]);
        $this->toLocate();
        $page = new ListComplexes(); // a page that has not counted anything yet

        DB::enableQueryLog();
        DB::flushQueryLog();
        // CLA-933: the badges are read when the tabs are drawn (after the action of the request), not when they are built.
        $tabs = $page->getTabs();
        $badges = collect($tabs)->map(fn ($tab) => $tab->getBadge())->all();
        $queries = DB::getQueryLog();

        $this->assertCount(4, $tabs);
        $this->assertSame(['all' => 2, 'to_review' => 0, 'location_to_check' => 1, 'hidden' => 1], array_map('intval', $badges));
        $this->assertCount(1, $queries, 'the four badges must come from one query: '.json_encode(array_column($queries, 'query')));
        $this->assertStringContainsString('fo_complexes', $queries[0]['query']);
    }

    // ---------------------------------------------------------------- CLA-933: language and badges after an update

    /** @var array<int, string> */
    private const ENGLISH_TABS = ['All', 'To review', 'Location to check', 'Hidden in LightAtlas'];

    /** @var array<int, string> */
    private const DUTCH_TABS = ['Alle', 'Te beoordelen', 'Locatie controleren', 'Verborgen in LightAtlas'];

    /** @return array<int, string> */
    private function tabLabels(Testable $component): array
    {
        return collect($component->instance()->getCachedTabs())->map(fn ($tab) => $tab->getLabel())->values()->all();
    }

    /** The page as the browser got it: English (the locale middleware ran on that request). */
    private function englishList(): Testable
    {
        app()->setLocale('en');

        return $this->list();
    }

    /**
     * A Livewire update is a new request: the locale middleware of the panel does not run on it (Livewire puts the
     * language of the page back only while it hydrates the component), so it starts in the application default.
     */
    private function startANewRequest(): void
    {
        app()->setLocale('nl');
    }

    private function assertTabsAreEnglish(Testable $component): void
    {
        $this->assertSame(self::ENGLISH_TABS, $this->tabLabels($component));
        $component->assertSee(self::ENGLISH_TABS[1])->assertSee(self::ENGLISH_TABS[2]);
        foreach (self::DUTCH_TABS as $dutch) {
            $component->assertDontSee($dutch);
        }
    }

    public function test_the_tab_labels_stay_in_the_language_of_the_page_after_changing_tab(): void
    {
        $this->site(['is_sports_facility' => false]);
        $component = $this->englishList();
        $this->assertTabsAreEnglish($component);

        foreach (['hidden', 'to_review', 'location_to_check', 'all'] as $tab) {
            $this->startANewRequest();
            $component->set('activeTab', $tab);

            $this->assertTabsAreEnglish($component);
        }
    }

    public function test_the_tab_labels_stay_in_the_language_of_the_page_after_a_table_action(): void
    {
        $site = $this->confirmed();
        $component = $this->englishList();

        $this->startANewRequest();
        $component->callTableAction('toggleSportsSite', $site)->assertHasNoTableActionErrors();

        $this->assertTabsAreEnglish($component);
    }

    public function test_the_tab_labels_follow_another_language_of_the_page_too(): void
    {
        app()->setLocale('nl');
        $component = $this->list();

        app()->setLocale('en'); // the update starts in another language than the page
        $component->set('activeTab', 'hidden');

        $this->assertSame(self::DUTCH_TABS, $this->tabLabels($component));
    }

    public function test_a_real_livewire_update_draws_the_tabs_in_the_language_of_the_page(): void
    {
        $html = $this->withHeaders(['Accept-Language' => 'en'])->get('/complexes')->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $snapshot = collect($matches[1])->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES))
            ->first(fn (string $json): bool => str_contains((string) data_get(json_decode($json, true), 'memo.name'), 'ListComplexes'));
        $this->assertNotNull($snapshot, 'the page snapshot was not found');

        $this->startANewRequest();
        $payload = ['components' => [['snapshot' => $snapshot, 'updates' => ['activeTab' => 'hidden'], 'calls' => []]]];
        $response = $this->postJson(app(HandleRequests::class)->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();

        $drawn = (string) data_get($response->json(), 'components.0.effects.html');
        $this->assertStringContainsString('To review', $drawn);
        $this->assertStringContainsString('Location to check', $drawn);
        foreach (['Alle', 'Te beoordelen', 'Locatie controleren'] as $dutch) {
            $this->assertStringNotContainsString($dutch, $drawn);
        }
    }

    public function test_the_hidden_badge_counts_a_site_hidden_in_the_same_session(): void
    {
        $site = $this->confirmed();
        $other = $this->confirmed();
        $component = $this->list();
        $this->assertSame(['all' => 2, 'to_review' => 0, 'location_to_check' => 0, 'hidden' => 0], $this->badges($component));

        $component->callTableAction('toggleSportsSite', $site)->assertHasNoTableActionErrors();

        $this->assertFalse($site->fresh()->is_sports_facility);
        $this->assertSame(['all' => 2, 'to_review' => 0, 'location_to_check' => 0, 'hidden' => 1], $this->badges($component));

        $component->callTableAction('toggleSportsSite', $site)->assertHasNoTableActionErrors();

        $this->assertSame(['all' => 2, 'to_review' => 0, 'location_to_check' => 0, 'hidden' => 0], $this->badges($component));
        $this->assertTrue($other->fresh()->is_sports_facility);
    }

    public function test_the_badges_count_after_a_bulk_action_and_after_confirming_a_site_to_review(): void
    {
        $a = $this->confirmed();
        $b = $this->confirmed();
        $review = $this->confirmed(['sports_facility_review_reason' => 'only_non_sports_projects_at_complex']);
        $component = $this->list();
        $this->assertSame(['all' => 3, 'to_review' => 1, 'location_to_check' => 0, 'hidden' => 0], $this->badges($component));

        $component->callTableBulkAction('hideInLightAtlas', [$a, $b])->assertHasNoTableBulkActionErrors();
        $this->assertSame(['all' => 3, 'to_review' => 1, 'location_to_check' => 0, 'hidden' => 2], $this->badges($component));

        $component->set('activeTab', ListComplexes::TAB_TO_REVIEW)
            ->callTableBulkAction('confirmNotSportsSite', [$review])->assertHasNoTableBulkActionErrors();
        $this->assertSame(['all' => 3, 'to_review' => 0, 'location_to_check' => 0, 'hidden' => 3], $this->badges($component));
    }

    public function test_the_badges_are_still_one_aggregate_query_per_render_after_an_action(): void
    {
        $site = $this->confirmed();
        $component = $this->list();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $component->callTableAction('toggleSportsSite', $site)->assertHasNoTableActionErrors();
        $aggregates = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'as all_count'));

        $this->assertCount(1, $aggregates, 'the badges must be counted once per request: '.json_encode($aggregates->pluck('query')->all()));
    }

    public function test_the_queries_of_the_page_do_not_depend_on_the_number_of_sites_or_the_tab(): void
    {
        $client = FoClient::factory()->create();
        $build = function (int $count) use ($client): void {
            foreach (range(1, $count) as $i) {
                $site = $this->toLocate(['client_id' => $client->id, 'is_sports_facility' => $i % 2 === 0]); // rows in every tab
                // Every site is also «To review», so that tab is not an empty list (an empty list costs fewer queries).
                DB::table('fo_complexes')->where('id', $site->id)->update(['sports_facility_review_reason' => 'client_only_non_sports_projects']);
            }
        };

        $queries = function (string $tab): int {
            DB::flushQueryLog();
            $this->list($tab)->assertSuccessful();

            return count(DB::getQueryLog());
        };

        DB::enableQueryLog();
        $build(10);
        $queries('all'); // warm-up: permission and config caches
        $ten = ['all' => $queries('all'), 'to_review' => $queries('to_review'), 'location_to_check' => $queries('location_to_check'), 'hidden' => $queries('hidden')];

        $build(40);
        $this->assertSame(50, Complex::query()->count());
        $fifty = ['all' => $queries('all'), 'to_review' => $queries('to_review'), 'location_to_check' => $queries('location_to_check'), 'hidden' => $queries('hidden')];

        $this->assertSame($ten, $fifty, 'the page must not run a query per row, with or without a tab');
        // A tab only adds a condition to the list query: the four tabs cost the same.
        $this->assertSame(1, count(array_unique($fifty)), 'a tab must not add queries: '.json_encode($fifty));
    }

    // ---------------------------------------------------------------- tabs + search and filters

    public function test_a_tab_combines_with_the_search(): void
    {
        $client = FoClient::factory()->create(['name' => 'Bocholt VV']);
        $byClient = $this->toLocate(['name' => 'Terreinen', 'client_id' => $client->id]);
        $byName = $this->toLocate(['name' => 'Bocholt Zuid']);
        $byCity = $this->toLocate(['name' => 'Elsewhere', 'city' => 'Bocholt']);
        $confirmed = $this->confirmed(['name' => 'Bocholt confirmed']);
        $unrelated = $this->toLocate(['name' => 'Genk']);

        $this->list('location_to_check')
            ->searchTable('Bocholt')
            ->assertCanSeeTableRecords([$byClient, $byName, $byCity])
            ->assertCanNotSeeTableRecords([$confirmed, $unrelated]);

        $this->list('all')
            ->searchTable('Bocholt')
            ->assertCanSeeTableRecords([$byClient, $byName, $byCity, $confirmed])
            ->assertCanNotSeeTableRecords([$unrelated]);
    }

    public function test_the_hidden_tab_combines_with_the_search(): void
    {
        $hiddenMatch = $this->confirmed(['name' => 'Old terrain', 'is_sports_facility' => false]);
        $hiddenOther = $this->confirmed(['name' => 'Other', 'is_sports_facility' => false]);
        $shownMatch = $this->confirmed(['name' => 'Old shown']);

        $this->list('hidden')
            ->searchTable('Old')
            ->assertCanSeeTableRecords([$hiddenMatch])
            ->assertCanNotSeeTableRecords([$hiddenOther, $shownMatch]);
    }

    public function test_a_tab_combines_with_the_client_and_the_equipment_filters(): void
    {
        $client = FoClient::factory()->create();
        $other = FoClient::factory()->create();
        $withEquipment = $this->toLocate(['client_id' => $client->id]);
        Structure::factory()->create(['complex_id' => $withEquipment->id]);
        $withoutEquipment = $this->toLocate(['client_id' => $client->id]);
        $otherClient = $this->toLocate(['client_id' => $other->id]);
        $confirmedSameClient = $this->confirmed(['client_id' => $client->id]);

        $this->list('location_to_check')
            ->filterTable('client_id', $client->id)
            ->assertCanSeeTableRecords([$withEquipment, $withoutEquipment])
            ->assertCanNotSeeTableRecords([$otherClient, $confirmedSameClient]);

        $this->list('location_to_check')
            ->filterTable('client_id', $client->id)
            ->filterTable('equipment', true)
            ->assertCanSeeTableRecords([$withEquipment])
            ->assertCanNotSeeTableRecords([$withoutEquipment, $otherClient, $confirmedSameClient]);
    }

    public function test_a_tab_combines_with_the_sports_site_filter(): void
    {
        $shown = $this->toLocate();
        $hidden = $this->toLocate(['is_sports_facility' => false]);

        // «Hidden» + «Sports sites only» cannot match anything; «Hidden» + «Hidden in LightAtlas» is the tab itself.
        $this->list('hidden')->filterTable('is_sports_facility', true)->assertCanNotSeeTableRecords([$shown, $hidden]);
        $this->list('hidden')->filterTable('is_sports_facility', false)->assertCanSeeTableRecords([$hidden])->assertCanNotSeeTableRecords([$shown]);
        $this->list('location_to_check')->filterTable('is_sports_facility', true)->assertCanSeeTableRecords([$shown])->assertCanNotSeeTableRecords([$hidden]);
    }

    public function test_changing_tab_goes_back_to_the_first_page(): void
    {
        foreach (range(1, 30) as $i) {
            $this->toLocate();
        }

        $component = $this->list('all')->call('gotoPage', 2);
        $this->assertSame(5, $component->instance()->getTableRecords()->count());

        $component->set('activeTab', 'location_to_check');
        $this->assertSame(25, $component->instance()->getTableRecords()->count());
        $this->assertSame(30, $component->instance()->getTableRecords()->total());
    }

    public function test_hiding_a_site_moves_it_to_the_hidden_tab_and_updates_the_badges(): void
    {
        $site = $this->confirmed();

        $component = $this->list()->callTableAction('toggleSportsSite', $site)->assertHasNoTableActionErrors();

        $this->assertFalse($site->fresh()->is_sports_facility);
        $this->assertSame([$site->id], $this->ids('hidden'));
        $this->assertSame(['all' => 1, 'to_review' => 0, 'location_to_check' => 0, 'hidden' => 1], $this->badges($this->list()));
        $this->assertNotNull($component);
    }

    // ---------------------------------------------------------------- «Confirm location» (#274) x «Location to check» (#280)
    //
    // 050 point 3. The tab rule (`ComplexLocationState::sqlNeedsCheck()`) reads lat, lng and street only; the action
    // (`ComplexLocationService::confirm()`) writes `location_confirmed_at` only and is hidden without coordinates. So
    // confirming can never change tab membership: «not confirmed» is no longer a reason to be in the tab. These tests
    // run the real action and then read the real list tab and its badge.

    /** Runs the real «Confirm location» action on the given page and asserts it went through. */
    private function confirmLocation(Complex $site, string $page = ViewComplex::class): void
    {
        Livewire::test($page, ['record' => $site->getRouteKey()])
            ->assertActionVisible('confirmLocation')
            ->callAction('confirmLocation')
            ->assertHasNoActionErrors();

        $this->assertNotNull($site->fresh()->location_confirmed_at, 'the action must have confirmed the location');
    }

    /** @return array<string, array{0: class-string}> */
    public static function confirmPages(): array
    {
        return [
            'view page' => [ViewComplex::class],
            'edit page' => [EditComplex::class],
        ];
    }

    public function test_confirming_a_site_at_the_fake_point_keeps_it_in_location_to_check(): void
    {
        $fake = $this->approximate(['street' => 'Dorpsstraat 10', 'lat' => 50.5038870, 'lng' => 4.4699360]);
        $this->assertSame([$fake->id], $this->ids('location_to_check'));
        $this->assertSame(1, $this->badges($this->list())['location_to_check']);

        $this->confirmLocation($fake);

        $this->assertSame([$fake->id], $this->ids('location_to_check'));
        $this->assertSame(1, $this->badges($this->list())['location_to_check']);
        $this->list('location_to_check')->assertCanSeeTableRecords([$fake]);
        $this->assertSame(ComplexLocationState::Confirmed, ComplexLocationState::for($fake->fresh()));
    }

    /** @return array<string, array{0: ?string}> */
    public static function noStreets(): array
    {
        return [
            'null street' => [null],
            'empty street' => [''],
            'blank street' => ['   '],
        ];
    }

    #[DataProvider('noStreets')]
    public function test_confirming_a_site_with_no_street_keeps_it_in_location_to_check(?string $street): void
    {
        $noStreet = $this->approximate(['street' => $street]);
        $this->assertSame([$noStreet->id], $this->ids('location_to_check'));

        $this->confirmLocation($noStreet);

        $this->assertSame([$noStreet->id], $this->ids('location_to_check'));
        $this->assertSame(1, $this->badges($this->list())['location_to_check']);
        $this->list('location_to_check')->assertCanSeeTableRecords([$noStreet]);
    }

    public function test_confirming_a_site_whose_street_has_no_number_keeps_it_in_location_to_check(): void
    {
        $noNumber = $this->approximate(['street' => 'Kerkstraat z/n']);
        $this->assertSame([$noNumber->id], $this->ids('location_to_check'));

        $this->confirmLocation($noNumber);

        $this->assertSame([$noNumber->id], $this->ids('location_to_check'));
        $this->assertSame(1, $this->badges($this->list())['location_to_check']);
        $this->list('location_to_check')->assertCanSeeTableRecords([$noNumber]);
        $this->assertSame('Kerkstraat z/n', $noNumber->fresh()->street);
    }

    public function test_a_site_with_no_coordinates_cannot_be_confirmed_and_stays_in_location_to_check(): void
    {
        $toLocate = $this->toLocate();

        Livewire::test(ViewComplex::class, ['record' => $toLocate->getRouteKey()])->assertActionHidden('confirmLocation');
        Livewire::test(EditComplex::class, ['record' => $toLocate->getRouteKey()])->assertActionHidden('confirmLocation');

        $this->assertNull($toLocate->fresh()->location_confirmed_at);
        $this->assertSame([$toLocate->id], $this->ids('location_to_check'));
        $this->assertSame(1, $this->badges($this->list())['location_to_check']);
    }

    #[DataProvider('confirmPages')]
    public function test_confirming_a_site_with_a_real_point_and_a_street_number_was_not_and_is_not_in_the_tab(string $page): void
    {
        $ok = $this->approximate(['street' => 'Dorpsstraat 12', 'lat' => 50.8292083, 'lng' => 4.7488961]);
        $this->assertSame([], $this->ids('location_to_check'));
        $this->assertSame(0, $this->badges($this->list())['location_to_check']);
        $this->assertSame(ComplexLocationState::Approximate, ComplexLocationState::for($ok->fresh()));
        $this->list()->assertTableColumnStateSet('location_state', 'approximate', $ok);

        $this->confirmLocation($ok, $page);

        $this->assertSame([], $this->ids('location_to_check'));
        $this->assertSame(0, $this->badges($this->list())['location_to_check']);
        $this->list('location_to_check')->assertCanNotSeeTableRecords([$ok]);
        $this->assertSame(ComplexLocationState::Confirmed, ComplexLocationState::for($ok->fresh()));
        $this->list()->assertTableColumnStateSet('location_state', 'confirmed', $ok);
    }

    #[DataProvider('confirmPages')]
    public function test_confirming_never_changes_the_membership_or_the_badge_of_any_site(string $page): void
    {
        $fake = $this->approximate(['street' => 'Dorpsstraat 20', 'lat' => 50.5038870, 'lng' => 4.4699360]);
        $noStreet = $this->approximate(['street' => null]);
        $noNumber = $this->approximate(['street' => 'Kerkstraat z/n']);
        $ok = $this->approximate(['street' => 'Dorpsstraat 21']);
        $toLocate = $this->toLocate();

        $before = $this->ids('location_to_check');
        $badgeBefore = $this->badges($this->list());
        $this->assertSame($this->idsOf([$fake, $noStreet, $noNumber, $toLocate]), $before);

        foreach ([$fake, $noStreet, $noNumber, $ok] as $site) {
            $this->confirmLocation($site, $page);
        }

        $this->assertSame($before, $this->ids('location_to_check'));
        $this->assertSame($badgeBefore, $this->badges($this->list()));
        $this->assertSame(4, $this->badges($this->list())['location_to_check']);
        $this->assertNull($toLocate->fresh()->location_confirmed_at);
    }

    // ---------------------------------------------------------------- mobile

    public function test_the_row_still_shows_the_client_and_the_location_on_mobile_with_tabs(): void
    {
        $client = FoClient::factory()->create(['name' => 'Bocholt VV']);
        $this->approximate(['name' => 'Terreinen', 'street' => 'Dorpsstraat', 'client_id' => $client->id]);

        $component = $this->list('location_to_check');
        $table = $component->instance()->getTable();

        $this->assertTrue($table->isStackedOnMobile());
        foreach (['name', 'location_state'] as $name) {
            $column = $table->getColumn($name);
            $this->assertNull($column->getHiddenFrom(), "{$name} must not be hidden on mobile");
            $this->assertNull($column->getVisibleFrom(), "{$name} must not wait for a wider screen");
        }
        $component->assertSeeInOrder(['Terreinen', 'Bocholt VV'])->assertSee(__('fieldops::resource.complexes.location_state.approximate'));
    }

    // ---------------------------------------------------------------- access

    public function test_technician_and_project_manager_cannot_reach_the_page_or_a_tab(): void
    {
        $this->site();

        foreach (['technician', 'project_manager'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->assertFalse(ComplexResource::canAccess());

            foreach (['/complexes', '/complexes?tab=hidden', '/complexes?tab=location_to_check'] as $url) {
                $status = $this->get($url)->getStatusCode();
                $this->assertContains($status, [302, 403], "{$role} got {$status} on {$url}");
            }

            Livewire::test(ListComplexes::class)->assertForbidden();
        }
    }

    // ---------------------------------------------------------------- texts

    public function test_the_tab_texts_exist_in_en_nl_fr_and_de(): void
    {
        foreach (['tabs.all', 'tabs.to_review', 'tabs.location_to_check', 'tabs.hidden'] as $key) {
            $full = "fieldops::resource.complexes.{$key}";
            foreach (['en', 'nl', 'fr', 'de'] as $locale) {
                $this->assertTrue(Lang::has($full, $locale, false), "{$full} is missing in {$locale}");
                $this->assertNotSame($full, trans($full, [], $locale));
            }
        }

        // Part A vocabulary: «Location to check» and «Hidden in LightAtlas» keep the words of the design.
        $this->assertSame('Location to check', trans('fieldops::resource.complexes.tabs.location_to_check', [], 'en'));
        $this->assertSame('Hidden in LightAtlas', trans('fieldops::resource.complexes.tabs.hidden', [], 'en'));
        $this->assertSame(trans('fieldops::resource.complexes.status.hidden_in_lightatlas', [], 'nl'), trans('fieldops::resource.complexes.tabs.hidden', [], 'nl'));
        $this->assertSame(trans('fieldops::resource.complexes.status.hidden_in_lightatlas', [], 'fr'), trans('fieldops::resource.complexes.tabs.hidden', [], 'fr'));
        $this->assertSame(trans('fieldops::resource.complexes.status.hidden_in_lightatlas', [], 'de'), trans('fieldops::resource.complexes.tabs.hidden', [], 'de'));
    }
}
