<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\ComplexSportsFacilityService;
use Modules\FieldOps\Support\SportsReviewReason;
use Modules\Intelligence\Services\GeminiService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-912 (019 phase 2, PR5): the «To review» tab of the Sites list. A site is in it when it has a review reason
 * (group C or E of the ERP signals) and nobody decided it by hand. Confirming it (sports site or not) records who
 * and when through ComplexSportsFacilityService and takes it out of the tab. Nothing is hidden by itself.
 */
class ComplexSportsReviewFilamentTest extends TestCase
{
    use RefreshDatabase;

    private const REASON_C = 'only_non_sports_projects_at_complex';

    private const REASON_E = 'client_only_non_sports_projects';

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

    private function list(?string $tab = 'to_review'): Testable
    {
        $component = Livewire::test(ListComplexes::class);

        return $tab === null ? $component : $component->set('activeTab', $tab);
    }

    /** A site the classifier stored for review: group C (or E) and a reason, no manual decision. */
    private function review(array $attributes = [], string $group = 'C'): Complex
    {
        $complex = Complex::factory()->create($attributes);
        $this->store($complex, $group, $group === 'C' ? self::REASON_C : self::REASON_E);

        return $complex->fresh();
    }

    private function store(Complex $complex, ?string $group, ?string $reason): void
    {
        DB::table('fo_complexes')->where('id', $complex->id)->update([
            'sports_facility_erp_group' => $group,
            'sports_facility_review_reason' => $reason,
        ]);
    }

    /** @return array<int, int> */
    private function ids(?string $tab = 'to_review'): array
    {
        return $this->list($tab)->instance()->getTableRecords()->pluck('id')->sort()->values()->all();
    }

    /** @return array<string, int> */
    private function badges(Testable $component): array
    {
        return collect($component->instance()->getCachedTabs())->map(fn ($tab) => (int) $tab->getBadge())->all();
    }

    // ---------------------------------------------------------------- the tab

    public function test_to_review_lists_sites_with_a_review_reason_and_no_manual_decision(): void
    {
        $c = $this->review();
        $e = $this->review(group: 'E');
        $decided = $this->review();
        app(ComplexSportsFacilityService::class)->setForComplexes([$decided->id], true, $this->admin);
        $classifiedSports = Complex::factory()->create();
        $this->store($classifiedSports, 'A', null);
        $unclassified = Complex::factory()->create();
        $deleted = $this->review();
        $deleted->delete();

        $this->assertSame([$c->id, $e->id], $this->ids());
        $this->list()->assertCanSeeTableRecords([$c, $e])->assertCanNotSeeTableRecords([$decided, $classifiedSports, $unclassified, $deleted]);
    }

    public function test_the_tab_comes_second_after_all_and_is_called_to_review(): void
    {
        $tabs = $this->list(null)->instance()->getCachedTabs();

        $this->assertSame(['all', 'to_review', 'location_to_check', 'hidden'], array_keys($tabs));
        $this->assertSame('To review', $tabs['to_review']->getLabel());
    }

    public function test_the_to_review_badge_counts_the_same_sites_the_tab_lists(): void
    {
        $this->review();
        $this->review(group: 'E');
        $decided = $this->review();
        app(ComplexSportsFacilityService::class)->setForComplexes([$decided->id], false, $this->admin);
        Complex::factory()->create();
        $deleted = $this->review();
        $deleted->delete();

        $badges = $this->badges($this->list(null));

        $this->assertSame(2, $badges['to_review']);
        $this->assertSame(2, $this->list()->instance()->getTableRecords()->total());
        // The badge does not follow the search.
        $this->assertSame(2, $this->badges($this->list(null)->searchTable('no such site'))['to_review']);
    }

    public function test_a_to_review_site_is_still_a_sports_site_and_still_in_all(): void
    {
        $site = $this->review();

        $this->assertTrue($site->is_sports_facility);
        $this->list('all')->assertCanSeeTableRecords([$site]);
        $this->list('hidden')->assertCanNotSeeTableRecords([$site]);
        $this->assertNull($site->sports_facility_decided_at);
    }

    public function test_the_tab_combines_with_the_search_and_the_client_filter(): void
    {
        $client = FoClient::factory()->create(['name' => 'Bocholt VV']);
        $match = $this->review(['name' => 'Terreinen', 'client_id' => $client->id]);
        $other = $this->review(['name' => 'Elsewhere']);

        $this->list()->searchTable('Bocholt')->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other]);
        $this->list()->filterTable('client_id', $client->id)->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_the_to_review_tab_costs_the_same_queries_with_ten_or_fifty_rows(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            $this->list()->assertSuccessful();

            return count(DB::getQueryLog());
        };

        DB::enableQueryLog();
        foreach (range(1, 10) as $i) {
            $this->review();
        }
        $queries();
        $ten = $queries();

        foreach (range(1, 40) as $i) {
            $this->review();
        }
        $this->assertSame($ten, $queries(), 'no query per row');
    }

    // ---------------------------------------------------------------- the reason

    public function test_the_reason_is_shown_translated_in_the_tab(): void
    {
        $c = $this->review();
        $e = $this->review(group: 'E');

        $this->list()
            ->assertTableColumnExists('sports_facility_review_reason')
            ->assertTableColumnVisible('sports_facility_review_reason')
            ->assertTableColumnStateSet('sports_facility_review_reason', self::REASON_C, $c)
            ->assertSee(SportsReviewReason::label(self::REASON_C))
            ->assertSee(SportsReviewReason::label(self::REASON_E));

        $this->assertSame('The ERP only has non-sports projects at this site.', SportsReviewReason::label(self::REASON_C));
        $this->assertSame('All the ERP projects of this client are non-sports projects.', SportsReviewReason::label(self::REASON_E));
        $this->assertNotNull($e);
    }

    public function test_the_reason_column_is_only_shown_in_the_to_review_tab(): void
    {
        $this->review();

        $this->list('all')->assertTableColumnHidden('sports_facility_review_reason');
        $this->list('hidden')->assertTableColumnHidden('sports_facility_review_reason');
    }

    public function test_an_unknown_reason_code_is_shown_as_it_is(): void
    {
        $site = Complex::factory()->create();
        $this->store($site, 'C', 'some_future_reason');

        $this->assertSame('some_future_reason', SportsReviewReason::label('some_future_reason'));
        $this->list()->assertSee('some_future_reason');
    }

    public function test_the_reason_texts_exist_in_en_nl_fr_and_de(): void
    {
        $keys = ['tabs.to_review', 'fields.review_reason', 'actions.confirm_sports', 'actions.confirm_not_sports',
            'sports_site.confirm_sports_notification', 'sports_site.confirm_not_sports_notification',
            'sports_site.confirm_not_sports_heading'];
        foreach (SportsReviewReason::ALL as $reason) {
            $keys[] = "review_reason.{$reason}";
        }

        foreach ($keys as $key) {
            $full = "fieldops::resource.complexes.{$key}";
            foreach (['en', 'nl', 'fr', 'de'] as $locale) {
                $this->assertTrue(Lang::has($full, $locale, false), "{$full} is missing in {$locale}");
                $this->assertNotSame($full, trans($full, [], $locale));
            }
        }
        $this->assertSame('To review', trans('fieldops::resource.complexes.tabs.to_review', [], 'en'));
        $this->assertSame('Sports site', trans('fieldops::resource.complexes.actions.confirm_sports', [], 'en'));
        $this->assertSame('Not a sports site', trans('fieldops::resource.complexes.actions.confirm_not_sports', [], 'en'));
    }

    // ---------------------------------------------------------------- confirm

    public function test_confirming_as_sports_site_records_who_and_when_and_leaves_to_review(): void
    {
        $a = $this->review();
        $b = $this->review(group: 'E');
        $untouched = $this->review();
        $versionA = (int) $a->version;

        $this->list()
            ->callTableBulkAction('confirmSportsSite', [$a, $b])
            ->assertHasNoTableBulkActionErrors();

        foreach ([$a, $b] as $site) {
            $fresh = $site->fresh();
            $this->assertTrue($fresh->is_sports_facility);
            $this->assertSame($this->admin->id, $fresh->sports_facility_decided_by_user_id);
            $this->assertNotNull($fresh->sports_facility_decided_at);
            // The classification stays as the history of why it was reviewed.
            $this->assertNotNull($fresh->sports_facility_review_reason);
        }
        $this->assertSame($versionA, (int) $a->fresh()->version, 'offline changes of a technician are not rejected');
        $this->assertNull($untouched->fresh()->sports_facility_decided_at);
        $this->assertSame([$untouched->id], $this->ids());
        $this->assertSame(1, $this->badges($this->list(null))['to_review']);
        $this->list('hidden')->assertCanNotSeeTableRecords([$a, $b]);
    }

    public function test_confirming_as_not_a_sports_site_hides_it_and_leaves_to_review(): void
    {
        $a = $this->review();
        $b = $this->review(group: 'E');

        $this->list()
            ->callTableBulkAction('confirmNotSportsSite', [$a, $b])
            ->assertHasNoTableBulkActionErrors();

        foreach ([$a, $b] as $site) {
            $fresh = $site->fresh();
            $this->assertFalse($fresh->is_sports_facility);
            $this->assertSame($this->admin->id, $fresh->sports_facility_decided_by_user_id);
            $this->assertNotNull($fresh->sports_facility_decided_at);
        }
        $this->assertSame([], $this->ids());
        $this->assertSame(2, $this->badges($this->list(null))['hidden']);
        $this->assertSame(0, $this->badges($this->list(null))['to_review']);
        $this->assertSame([$a->id, $b->id], $this->ids('hidden'));
    }

    public function test_confirming_as_not_a_sports_site_shows_the_impact_warning_of_cla_907(): void
    {
        $withEquipment = $this->review();
        Terrain::factory()->create(['complex_id' => $withEquipment->id]);
        Structure::factory()->create(['complex_id' => $withEquipment->id]);
        $empty = $this->review();

        $component = $this->list()->mountTableBulkAction('confirmNotSportsSite', [$withEquipment, $empty]);

        $component->assertMountedActionModalSee(['2 sites', '1 field', '1 pole', 'Nothing is deleted']);
        // Mounting alone changes nothing.
        $this->assertTrue($withEquipment->fresh()->is_sports_facility);
        $this->assertNull($withEquipment->fresh()->sports_facility_decided_at);

        $component->callMountedTableBulkAction()->assertHasNoTableBulkActionErrors();
        $this->assertFalse($withEquipment->fresh()->is_sports_facility);
        $this->assertFalse($empty->fresh()->is_sports_facility);
    }

    public function test_confirming_not_a_sports_site_without_equipment_says_how_many_sites_leave_lightatlas(): void
    {
        $a = $this->review();
        $b = $this->review();

        $this->list()
            ->mountTableBulkAction('confirmNotSportsSite', [$a, $b])
            ->assertMountedActionModalSee('2 sites will no longer show in LightAtlas')
            ->assertMountedActionModalDontSee('Nothing is deleted');
    }

    public function test_confirming_leaves_deleted_sites_and_sites_not_in_review_alone(): void
    {
        $inReview = $this->review();
        $deleted = $this->review();
        $deleted->delete();
        $notInReview = Complex::factory()->create();
        app(ComplexSportsFacilityService::class)->setForComplexes([$notInReview->id], false, $this->admin);
        $decidedAt = $notInReview->fresh()->sports_facility_decided_at;

        $this->list()->callTableBulkAction('confirmSportsSite', [$inReview, $deleted, $notInReview]);

        $this->assertNotNull($inReview->fresh()->sports_facility_decided_at);
        $this->assertNull(Complex::withTrashed()->find($deleted->id)->sports_facility_decided_at);
        $this->assertFalse($notInReview->fresh()->is_sports_facility, 'a decision of someone else is not overwritten');
        $this->assertEquals($decidedAt, $notInReview->fresh()->sports_facility_decided_at);
    }

    public function test_the_confirm_actions_are_only_offered_in_the_to_review_tab(): void
    {
        $this->review();

        $this->list()
            ->assertTableBulkActionVisible('confirmSportsSite')
            ->assertTableBulkActionVisible('confirmNotSportsSite')
            ->assertTableBulkActionHasLabel('confirmSportsSite', 'Sports site')
            ->assertTableBulkActionHasLabel('confirmNotSportsSite', 'Not a sports site');
        foreach (['all', 'hidden', 'location_to_check'] as $tab) {
            $this->list($tab)
                ->assertTableBulkActionHidden('confirmSportsSite')
                ->assertTableBulkActionHidden('confirmNotSportsSite');
        }
    }

    // ---------------------------------------------------------------- CLA-933: no repeated actions in the tab

    public function test_to_review_offers_only_the_two_confirm_actions_in_bulk(): void
    {
        $this->review();

        $this->list()
            ->assertTableBulkActionVisible('confirmSportsSite')
            ->assertTableBulkActionVisible('confirmNotSportsSite')
            ->assertTableBulkActionHidden('hideInLightAtlas')
            ->assertTableBulkActionHidden('showInLightAtlas')
            ->assertTableBulkActionHidden('restore');

        // The other tabs keep Hide / Show in LightAtlas and have no confirm actions.
        foreach (['all', 'hidden', 'location_to_check'] as $tab) {
            $this->list($tab)
                ->assertTableBulkActionVisible('hideInLightAtlas')
                ->assertTableBulkActionVisible('showInLightAtlas')
                ->assertTableBulkActionHidden('confirmSportsSite')
                ->assertTableBulkActionHidden('confirmNotSportsSite');
        }
    }

    public function test_to_review_rows_offer_only_sports_site_and_not_a_sports_site(): void
    {
        $site = $this->review();

        $this->list()
            ->assertTableActionVisible('confirmSportsSiteRow', $site)
            ->assertTableActionVisible('confirmNotSportsSiteRow', $site)
            ->assertTableActionHasLabel('confirmSportsSiteRow', 'Sports site', $site)
            ->assertTableActionHasLabel('confirmNotSportsSiteRow', 'Not a sports site', $site)
            ->assertTableActionHidden('toggleSportsSite', $site)
            ->assertTableActionVisible('view', $site)
            ->assertTableActionVisible('edit', $site);

        // Outside the tab the row keeps the «Sports site» switch and has no confirm actions.
        $this->list('all')
            ->assertTableActionHidden('confirmSportsSiteRow', $site)
            ->assertTableActionHidden('confirmNotSportsSiteRow', $site)
            ->assertTableActionVisible('toggleSportsSite', $site);
    }

    public function test_the_row_action_sports_site_records_who_and_when_and_leaves_to_review(): void
    {
        $site = $this->review();
        $other = $this->review();

        $this->list()->callTableAction('confirmSportsSiteRow', $site)->assertHasNoTableActionErrors();

        $fresh = $site->fresh();
        $this->assertTrue($fresh->is_sports_facility);
        $this->assertSame($this->admin->id, $fresh->sports_facility_decided_by_user_id);
        $this->assertNotNull($fresh->sports_facility_decided_at);
        $this->assertNull($other->fresh()->sports_facility_decided_at);
        $this->assertSame([$other->id], $this->ids());
    }

    public function test_the_row_action_not_a_sports_site_warns_first_then_hides_and_leaves_to_review(): void
    {
        $site = $this->review();
        Terrain::factory()->create(['complex_id' => $site->id]);

        $component = $this->list()->mountTableAction('confirmNotSportsSiteRow', $site);

        $component->assertMountedActionModalSee(['1 field', 'Nothing is deleted']);
        $this->assertTrue($site->fresh()->is_sports_facility, 'mounting alone changes nothing');

        $component->callMountedTableAction()->assertHasNoTableActionErrors();

        $fresh = $site->fresh();
        $this->assertFalse($fresh->is_sports_facility);
        $this->assertSame($this->admin->id, $fresh->sports_facility_decided_by_user_id);
        $this->assertNotNull($fresh->sports_facility_decided_at);
        $this->assertSame([], $this->ids());
        $this->assertSame([$site->id], $this->ids('hidden'));
    }

    public function test_the_row_confirm_actions_refuse_a_user_who_lost_access_between_mounting_and_calling(): void
    {
        $site = $this->review();
        $component = $this->list()->mountTableAction('confirmNotSportsSiteRow', $site);

        $this->actingAs($this->userWithRole('technician'));

        try {
            $component->callMountedTableAction();
        } catch (\Throwable) {
            // Forbidden is the expected outcome; what matters is that nothing was recorded or hidden.
        }
        $this->assertNull($site->fresh()->sports_facility_decided_at);
        $this->assertTrue($site->fresh()->is_sports_facility);
    }

    // ---------------------------------------------------------------- CLA-933: room for the reason

    public function test_to_review_hides_equipment_to_make_room_for_the_reason(): void
    {
        $this->review();

        $this->list()
            ->assertTableColumnVisible('sports_facility_review_reason')
            ->assertTableColumnHidden('equipment')
            ->assertTableColumnVisible('open_requests_count')
            ->assertTableColumnVisible('name')
            ->assertTableColumnVisible('city')
            ->assertTableColumnVisible('location_state')
            ->assertTableColumnVisible('is_sports_facility');

        foreach (['all', 'hidden', 'location_to_check'] as $tab) {
            $this->list($tab)->assertTableColumnVisible('equipment')->assertTableColumnVisible('open_requests_count');
        }
    }

    public function test_the_reason_column_has_a_minimum_width(): void
    {
        $column = $this->list()->instance()->getTable()->getColumn('sports_facility_review_reason');

        $this->assertMatchesRegularExpression('/min-width:\s*\d+(\.\d+)?rem/', (string) ($column->getExtraHeaderAttributes()['style'] ?? ''));
        $this->assertMatchesRegularExpression('/min-width:\s*\d+(\.\d+)?rem/', (string) ($column->getExtraCellAttributes()['style'] ?? ''));
    }

    public function test_hiding_with_the_existing_bulk_action_also_takes_a_site_out_of_to_review(): void
    {
        $site = $this->review();

        $this->list('all')->callTableBulkAction('hideInLightAtlas', [$site])->assertHasNoTableBulkActionErrors();

        $this->assertFalse($site->fresh()->is_sports_facility);
        $this->assertSame([], $this->ids());
        $this->assertSame($this->admin->id, $site->fresh()->sports_facility_decided_by_user_id);
    }

    public function test_the_existing_row_switch_also_takes_a_site_out_of_to_review(): void
    {
        $site = $this->review();

        $this->list('all')->callTableAction('toggleSportsSite', $site)->assertHasNoTableActionErrors();

        $this->assertSame([], $this->ids());
    }

    public function test_nothing_is_hidden_because_of_the_name(): void
    {
        $this->review(['name' => 'Zwembad De Vloetlijn']);
        $this->review(['name' => 'Skipiste Wilrijk']);
        $this->review(['name' => 'Sportstraat 3']);

        $this->assertSame(0, Complex::query()->where('is_sports_facility', false)->count());
        $this->assertCount(3, $this->ids());
        $this->list('hidden')->assertSuccessful();
        $this->assertSame([], $this->ids('hidden'));
    }

    // ---------------------------------------------------------------- access

    public function test_technician_and_project_manager_cannot_reach_to_review_nor_confirm(): void
    {
        $site = $this->review();

        foreach (['technician', 'project_manager'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->assertFalse(ComplexResource::canAccess());

            foreach (['/complexes?tab=to_review', '/complexes'] as $url) {
                $this->assertContains($this->get($url)->getStatusCode(), [302, 403], "{$role} on {$url}");
            }
            Livewire::test(ListComplexes::class)->assertForbidden();
        }

        $this->assertNull($site->fresh()->sports_facility_decided_at);
        $this->assertTrue($site->fresh()->is_sports_facility);
    }

    public function test_the_confirm_actions_refuse_a_user_who_lost_access_between_mounting_and_calling(): void
    {
        $site = $this->review();
        // «Not a sports site» opens a confirmation dialog, so mounting does not run it yet.
        $component = $this->list()->mountTableBulkAction('confirmNotSportsSite', [$site]);
        $this->assertNull($site->fresh()->sports_facility_decided_at);

        $this->actingAs($this->userWithRole('technician'));

        try {
            $component->callMountedTableBulkAction();
        } catch (\Throwable) {
            // Forbidden is the expected outcome; what matters is that nothing was recorded or hidden.
        }
        $this->assertNull($site->fresh()->sports_facility_decided_at);
        $this->assertTrue($site->fresh()->is_sports_facility);
    }
}
