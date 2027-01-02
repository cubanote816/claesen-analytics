<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Resources\ComplexResource;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\EditComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ListComplexes;
use Modules\FieldOps\Filament\Resources\Complexes\Pages\ViewComplex;
use Modules\FieldOps\Filament\Resources\Complexes\Support\DuplicateSiteActions;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoClient;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Services\ComplexDuplicateService;
use Modules\Intelligence\Services\GeminiService;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-938 (019 phase 3, slice R2): the backoffice side of «Duplicate of…». A person (admin / super_admin, the
 * ones who can edit complexes) marks a site as the duplicate of another one, chosen among the sites at the same
 * address or searched, after seeing what is hidden with it; the service still refuses when BOTH sites have
 * equipment (S18 (1)) and moves or deletes nothing. The list filters and badges duplicates; the view page links
 * the duplicate with the site that stays and back.
 */
class ComplexDuplicateFilamentTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = 'markDuplicate';

    private const UNMARK = 'unmarkDuplicate';

    private const COLUMNS = ['duplicate_of_complex_id', 'duplicate_marked_by_user_id', 'duplicate_marked_at'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(GeminiService::class, fn ($m) => $m->shouldReceive('translateAndDetect')->andReturn(['translations' => [], 'detected_locale' => 'nl']));
        config(['core.panel_mfa_enforced' => false]);

        // Technicians and project managers hold the FieldOps permissions too (they work in the field app), so only
        // the resource gate keeps them out of the backoffice complexes.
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

    /** @return array<string, array{0: class-string}> */
    public static function pages(): array
    {
        return ['view page' => [ViewComplex::class], 'edit page' => [EditComplex::class]];
    }

    private function page(string $page, Complex $complex): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test($page, ['record' => $complex->getRouteKey()]);
    }

    private function list(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(ListComplexes::class);
    }

    /** Two sites at the same address, of two clients (most real duplicates are of another client). */
    private function pair(): array
    {
        $kept = Complex::factory()->create([
            'name' => 'Sporthal Noord',
            'street' => 'Stadionlaan 12',
            'zipcode' => '3500',
            'city' => 'Hasselt',
            'client_id' => FoClient::factory()->create(['name' => 'Stad Hasselt'])->id,
        ]);
        $duplicate = Complex::factory()->create([
            'name' => 'Sporthal Noord (dubbel)',
            'street' => ' stadionlaan 12 ',
            'zipcode' => '3500',
            'city' => 'Hasselt',
            'client_id' => FoClient::factory()->create(['name' => 'Sport Vlaanderen'])->id,
        ]);

        return [$duplicate, $kept];
    }

    /** @return array<string, mixed> */
    private function row(Complex $complex): array
    {
        return (array) DB::table('fo_complexes')->where('id', $complex->id)->first();
    }

    private function assertNotMarked(Complex $complex): void
    {
        foreach (self::COLUMNS as $column) {
            $this->assertNull($this->row($complex)[$column], "{$column} must stay null");
        }
    }

    private function addField(Complex $complex): Terrain
    {
        return Terrain::factory()->create(['complex_id' => $complex->id]);
    }

    private function addPole(Complex $complex): Structure
    {
        return Structure::factory()->create(['complex_id' => $complex->id]);
    }

    private function addBoard(Complex $complex): ElectricalBoard
    {
        $board = ElectricalBoard::factory()->create();
        $complex->electricalBoards()->attach($board);

        return $board;
    }

    // ---------------------------------------------------------------- marking

    #[DataProvider('pages')]
    public function test_an_admin_marks_a_site_as_a_duplicate_of_a_candidate_and_it_leaves_the_map(string $page): void
    {
        [$duplicate, $kept] = $this->pair();
        $this->travelTo(now()->startOfSecond());
        $version = $duplicate->version;

        $this->assertTrue(Complex::query()->visibleOnMap()->whereKey($duplicate->id)->exists());

        $this->page($page, $duplicate)
            ->assertActionVisible(self::MARK)
            ->assertActionHidden(self::UNMARK)
            ->callAction(self::MARK, ['kept_complex_id' => $kept->id])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $row = $this->row($duplicate);
        $this->assertSame($kept->id, (int) $row['duplicate_of_complex_id']);
        $this->assertSame($this->admin->id, (int) $row['duplicate_marked_by_user_id']);
        $this->assertNotNull($row['duplicate_marked_at']);
        $this->assertSame($version, $duplicate->fresh()->version, 'Marking must not bump the version: offline changes stay valid.');
        $this->assertFalse(Complex::query()->visibleOnMap()->whereKey($duplicate->id)->exists());
        $this->assertTrue(Complex::query()->visibleOnMap()->whereKey($kept->id)->exists());
        $this->assertNotMarked($kept);
        $this->assertNull($duplicate->fresh()->deleted_at);
    }

    public function test_the_view_page_shows_the_chip_duplicate_of_linking_to_the_site_that_stays(): void
    {
        [$duplicate, $kept] = $this->pair();

        $component = $this->page(ViewComplex::class, $duplicate)->assertDontSee('Duplicate of Sporthal Noord');
        $component->callAction(self::MARK, ['kept_complex_id' => $kept->id]);

        $keptUrl = ComplexResource::getUrl('view', ['record' => $kept]);
        $component
            ->assertSee('Duplicate of Sporthal Noord')
            ->assertSeeHtml('href="'.$keptUrl.'"')
            ->assertActionHidden(self::MARK)
            ->assertActionVisible(self::UNMARK);
    }

    public function test_the_kept_site_lists_its_duplicates_with_links(): void
    {
        [$duplicate, $kept] = $this->pair();
        $other = Complex::factory()->create(['name' => 'Zaal Oost', 'street' => 'Stadionlaan 12', 'zipcode' => '3500']);
        $service = app(ComplexDuplicateService::class);
        $service->markAsDuplicate($duplicate, $kept, $this->admin);
        $service->markAsDuplicate($other, $kept, $this->admin);

        $this->page(ViewComplex::class, $kept)
            ->assertSee('Duplicate: Sporthal Noord (dubbel)')
            ->assertSee('Duplicate: Zaal Oost')
            ->assertSeeHtml('href="'.ComplexResource::getUrl('view', ['record' => $duplicate]).'"')
            ->assertSeeHtml('href="'.ComplexResource::getUrl('view', ['record' => $other]).'"')
            ->assertDontSee('Duplicate of Sporthal');
    }

    public function test_a_site_that_is_neither_shows_no_duplicate_chip(): void
    {
        [$duplicate] = $this->pair();

        $this->page(ViewComplex::class, $duplicate)
            ->assertDontSee('Duplicate of Sporthal')
            ->assertDontSee('Duplicate:');
    }

    public function test_the_dialog_shows_the_impact_and_mounting_it_changes_nothing(): void
    {
        [$duplicate, $kept] = $this->pair();
        $this->addField($duplicate);
        $this->addPole($duplicate);
        $this->addBoard($duplicate);

        $this->page(ViewComplex::class, $duplicate)
            ->mountAction(self::MARK)
            ->assertMountedActionModalSee(['1 field', '1 pole', '1 electrical board', 'Nothing is moved or deleted']);

        $this->assertNotMarked($duplicate);
        $this->assertTrue(Complex::query()->visibleOnMap()->whereKey($duplicate->id)->exists());
    }

    public function test_the_dialog_of_a_site_without_equipment_has_nothing_to_count(): void
    {
        [$duplicate] = $this->pair();

        $this->page(ViewComplex::class, $duplicate)
            ->mountAction(self::MARK)
            ->assertMountedActionModalSee('Nothing is moved or deleted')
            ->assertMountedActionModalDontSee('1 field');
    }

    #[DataProvider('pages')]
    public function test_the_dialog_select_is_prefilled_with_the_candidates_and_searches_any_other_site(string $page): void
    {
        [$duplicate, $kept] = $this->pair();
        Complex::factory()->create(['name' => 'Elsewhere', 'street' => 'Andere straat 1', 'zipcode' => '3500']);
        $far = Complex::factory()->create(['name' => 'Zwembad Zuid', 'street' => 'Badstraat 3', 'zipcode' => '9000', 'city' => 'Gent']);

        $this->page($page, $duplicate)
            ->mountAction(self::MARK)
            ->assertSchemaComponentExists('kept_complex_id', 'mountedActionSchema0', function (\Filament\Forms\Components\Select $select) use ($kept, $far): bool {
                $this->assertSame([$kept->id => 'Sporthal Noord · Stad Hasselt · Hasselt'], $select->getOptions());
                $this->assertSame([$far->id => 'Zwembad Zuid · Gent'], $select->getSearchResults('Zwembad'));
                $this->assertTrue($select->isSearchable());
                $this->assertTrue($select->isRequired());

                return true;
            });
    }

    public function test_the_kept_site_is_required(): void
    {
        [$duplicate] = $this->pair();

        $this->page(ViewComplex::class, $duplicate)
            ->callAction(self::MARK, ['kept_complex_id' => null])
            ->assertHasActionErrors(['kept_complex_id' => 'required']);

        $this->assertNotMarked($duplicate);
    }

    // ---------------------------------------------------------------- S18 (1): both with equipment

    #[DataProvider('pages')]
    public function test_both_sites_with_equipment_show_the_translated_error_and_nothing_is_stored_moved_or_deleted(string $page): void
    {
        [$duplicate, $kept] = $this->pair();
        $field = $this->addField($duplicate);
        $pole = $this->addPole($kept);

        $this->page($page, $duplicate)
            ->callAction(self::MARK, ['kept_complex_id' => $kept->id])
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->danger()
                    ->title(__('fieldops::resource.complexes.duplicates.refused'))
                    ->body(__('fieldops::resource.complexes.duplicates.errors.both_have_equipment'))
                    ->persistent(),
            );

        $this->assertStringContainsString('Choose which site stays', __('fieldops::resource.complexes.duplicates.errors.both_have_equipment'));
        $this->assertNotMarked($duplicate);
        $this->assertNotMarked($kept);
        $this->assertSame($duplicate->id, $field->fresh()->complex_id);
        $this->assertSame($kept->id, $pole->fresh()->complex_id);
        $this->assertSame(1, Terrain::query()->where('complex_id', $duplicate->id)->count());
        $this->assertSame(1, Structure::query()->where('complex_id', $kept->id)->count());
        $this->assertNull($duplicate->fresh()->deleted_at);
        $this->assertNull($kept->fresh()->deleted_at);
    }

    public function test_the_refusal_is_in_the_language_of_the_person_not_english(): void
    {
        [$duplicate, $kept] = $this->pair();
        $this->addField($duplicate);
        $this->addBoard($kept);

        app()->setLocale('nl');
        $dutch = __('fieldops::resource.complexes.duplicates.errors.both_have_equipment');
        $this->assertNotSame('fieldops::resource.complexes.duplicates.errors.both_have_equipment', $dutch);

        try {
            app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);
            $this->fail('Both sites have equipment: the service must refuse.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame($dutch, $e->errors()[ComplexDuplicateService::ERROR_KEY][0]);
        }

        $this->assertNotMarked($duplicate);
    }

    public function test_the_other_refusals_show_their_message_and_store_nothing(): void
    {
        [$duplicate, $kept] = $this->pair();
        $third = Complex::factory()->create(['street' => 'Stadionlaan 12', 'zipcode' => '3500']);
        // $kept is a duplicate itself: choosing it as the site that stays is refused.
        app(ComplexDuplicateService::class)->markAsDuplicate($kept, $third, $this->admin);

        $this->page(ViewComplex::class, $duplicate)
            ->callAction(self::MARK, ['kept_complex_id' => $kept->id])
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->danger()
                    ->title(__('fieldops::resource.complexes.duplicates.refused'))
                    ->body(__('fieldops::resource.complexes.duplicates.errors.kept_is_duplicate'))
                    ->persistent(),
            );

        $this->assertNotMarked($duplicate);
    }

    public function test_a_kept_site_that_does_not_exist_or_is_deleted_is_refused(): void
    {
        [$duplicate, $kept] = $this->pair();
        $kept->delete();

        foreach ([$kept->id, 999999] as $id) {
            $this->page(ViewComplex::class, $duplicate)
                ->callAction(self::MARK, ['kept_complex_id' => $id]);

            $this->assertNotMarked($duplicate);
        }
    }

    // ---------------------------------------------------------------- unmarking

    #[DataProvider('pages')]
    public function test_unmarking_restores_the_site_on_the_map_and_removes_the_chip(string $page): void
    {
        [$duplicate, $kept] = $this->pair();
        app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);
        $this->assertFalse(Complex::query()->visibleOnMap()->whereKey($duplicate->id)->exists());

        $this->page($page, $duplicate)
            ->assertActionVisible(self::UNMARK)
            ->assertActionHidden(self::MARK)
            ->callAction(self::UNMARK)
            ->assertHasNoActionErrors()
            ->assertNotified()
            ->assertActionVisible(self::MARK)
            ->assertActionHidden(self::UNMARK);

        $this->assertNotMarked($duplicate);
        $this->assertTrue(Complex::query()->visibleOnMap()->whereKey($duplicate->id)->exists());
        $this->assertTrue($duplicate->fresh()->is_sports_facility, 'The sports decision is independent and untouched.');

        $this->page(ViewComplex::class, $duplicate)->assertDontSee('Duplicate of Sporthal');
    }

    public function test_the_unmark_action_asks_first(): void
    {
        [$duplicate, $kept] = $this->pair();
        app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);

        $this->page(ViewComplex::class, $duplicate)
            ->mountAction(self::UNMARK)
            ->assertMountedActionModalSee(__('fieldops::resource.complexes.duplicates.unmark_heading'));

        $this->assertSame($kept->id, (int) $this->row($duplicate)['duplicate_of_complex_id']);
    }

    public function test_a_deleted_site_cannot_be_marked(): void
    {
        [$duplicate] = $this->pair();
        $duplicate->delete();

        $this->page(ViewComplex::class, $duplicate)->assertActionHidden(self::MARK);
    }

    // ---------------------------------------------------------------- candidates and search

    public function test_the_candidates_are_the_sites_at_the_same_address_with_name_client_and_city(): void
    {
        [$duplicate, $kept] = $this->pair();
        $elsewhere = Complex::factory()->create(['name' => 'Elsewhere', 'street' => 'Andere straat 1', 'zipcode' => '3500']);
        $otherZip = Complex::factory()->create(['name' => 'Other zip', 'street' => 'Stadionlaan 12', 'zipcode' => '3600']);

        $options = DuplicateSiteActions::candidateOptions($duplicate);

        $this->assertSame([$kept->id], array_keys($options));
        $this->assertSame('Sporthal Noord · Stad Hasselt · Hasselt', $options[$kept->id]);
        $this->assertArrayNotHasKey($elsewhere->id, $options);
        $this->assertArrayNotHasKey($otherZip->id, $options);
        $this->assertArrayNotHasKey($duplicate->id, $options);
    }

    public function test_the_candidates_leave_out_sites_already_marked_as_duplicates_and_deleted_sites(): void
    {
        [$duplicate, $kept] = $this->pair();
        $marked = Complex::factory()->create(['street' => 'Stadionlaan 12', 'zipcode' => '3500']);
        $deleted = Complex::factory()->create(['street' => 'Stadionlaan 12', 'zipcode' => '3500']);
        app(ComplexDuplicateService::class)->markAsDuplicate($marked, $kept, $this->admin);
        $deleted->delete();

        $this->assertSame([$kept->id], array_keys(DuplicateSiteActions::candidateOptions($duplicate)));
    }

    public function test_the_search_finds_any_other_live_non_duplicate_site_by_name_client_or_city(): void
    {
        [$duplicate, $kept] = $this->pair();
        $far = Complex::factory()->create([
            'name' => 'Zwembad Zuid',
            'street' => 'Badstraat 3',
            'zipcode' => '9000',
            'city' => 'Gent',
            'client_id' => FoClient::factory()->create(['name' => 'Stad Gent'])->id,
        ]);
        $marked = Complex::factory()->create(['name' => 'Zwembad Zuid bis', 'street' => 'Badstraat 3', 'zipcode' => '9000']);
        $deleted = Complex::factory()->create(['name' => 'Zwembad Zuid oud']);
        app(ComplexDuplicateService::class)->markAsDuplicate($marked, $far, $this->admin);
        $deleted->delete();

        $byName = DuplicateSiteActions::searchResults($duplicate, 'Zwembad');
        $this->assertSame([$far->id], array_keys($byName));
        $this->assertSame('Zwembad Zuid · Stad Gent · Gent', $byName[$far->id]);

        $this->assertSame([$far->id], array_keys(DuplicateSiteActions::searchResults($duplicate, 'Stad Gent')));
        $this->assertSame([$far->id], array_keys(DuplicateSiteActions::searchResults($duplicate, 'Gent')));
        $this->assertArrayHasKey($kept->id, DuplicateSiteActions::searchResults($duplicate, 'Noord'));
        // Never itself.
        $this->assertArrayNotHasKey($duplicate->id, DuplicateSiteActions::searchResults($duplicate, 'dubbel'));
    }

    public function test_the_search_treats_like_wildcards_as_plain_text(): void
    {
        [$duplicate] = $this->pair();
        Complex::factory()->create(['name' => 'Hall 100%']);
        Complex::factory()->create(['name' => 'Hall 1000']);

        $this->assertCount(1, DuplicateSiteActions::searchResults($duplicate, '100%'));
    }

    // ---------------------------------------------------------------- list

    public function test_the_duplicates_filter_shows_only_duplicates_excludes_them_or_shows_all(): void
    {
        [$duplicate, $kept] = $this->pair();
        app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);

        // Default: all.
        $this->list()
            ->assertCanSeeTableRecords([$duplicate, $kept])
            ->filterTable('duplicates', true)
            ->assertCanSeeTableRecords([$duplicate])
            ->assertCanNotSeeTableRecords([$kept])
            ->filterTable('duplicates', false)
            ->assertCanSeeTableRecords([$kept])
            ->assertCanNotSeeTableRecords([$duplicate])
            ->removeTableFilter('duplicates')
            ->assertCanSeeTableRecords([$duplicate, $kept]);
    }

    public function test_the_list_shows_a_small_badge_under_the_name_of_a_duplicate_only(): void
    {
        [$duplicate, $kept] = $this->pair();
        app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);

        // The badge is its own element; the filter is also called «Duplicates», so the text alone proves nothing.
        $badge = '/<span[^>]*fi-badge[^>]*>\s*(<[^>]+>\s*)*'.preg_quote(__('fieldops::resource.complexes.duplicates.badge'), '/').'\s*</';
        $html = (string) $this->list()->filterTable('duplicates', true)->html();
        $this->assertMatchesRegularExpression($badge, $html);
        $this->assertStringContainsString('Sport Vlaanderen', $html, 'The client stays under the name.');

        $html = (string) $this->list()->filterTable('duplicates', false)->html();
        $this->assertDoesNotMatchRegularExpression($badge, $html);
    }

    public function test_the_list_badge_escapes_the_client_name(): void
    {
        [$duplicate, $kept] = $this->pair();
        $duplicate->client->update(['name' => '<script>alert(1)</script>']);
        app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);

        $html = (string) $this->list()->filterTable('duplicates', true)->html();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_the_list_does_not_offer_the_duplicate_actions_on_its_rows(): void
    {
        [$duplicate] = $this->pair();

        // The list keeps its actions as they were: the duplicate actions live on the site pages.
        $this->list()->assertTableActionDoesNotExist(self::MARK);
    }

    public function test_duplicates_are_out_of_the_to_review_tab_and_the_list_still_opens(): void
    {
        [$duplicate, $kept] = $this->pair();
        $duplicate->forceFill(['sports_facility_review_reason' => 'only_non_sports_projects_at_complex'])->saveQuietly();
        app(ComplexDuplicateService::class)->markAsDuplicate($duplicate, $kept, $this->admin);

        $this->list()
            ->set('activeTab', ListComplexes::TAB_TO_REVIEW)
            ->assertCanNotSeeTableRecords([$duplicate]);
    }

    // ---------------------------------------------------------------- who can

    #[DataProvider('pages')]
    public function test_a_technician_and_a_project_manager_cannot_reach_or_run_the_actions(string $page): void
    {
        [$duplicate, $kept] = $this->pair();

        foreach (['technician', 'project_manager'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->assertFalse(ComplexResource::canAccess());

            $this->page($page, $duplicate)->assertForbidden();
            Livewire::test(ListComplexes::class)->assertForbidden();

            $this->assertFalse(DuplicateSiteActions::mark()->record($duplicate)->isVisible());
            $this->assertFalse(DuplicateSiteActions::unmark()->record($duplicate)->isVisible());
        }

        $this->assertNotMarked($duplicate);
        $this->assertNotMarked($kept);
    }

    #[DataProvider('pages')]
    public function test_a_super_admin_can_mark_and_unmark_too(string $page): void
    {
        [$duplicate, $kept] = $this->pair();
        $this->actingAs($super = $this->userWithRole('super_admin'));

        $this->page($page, $duplicate)->callAction(self::MARK, ['kept_complex_id' => $kept->id])->assertHasNoActionErrors();
        $this->assertSame($super->id, (int) $this->row($duplicate)['duplicate_marked_by_user_id']);

        $this->page($page, $duplicate)->callAction(self::UNMARK)->assertHasNoActionErrors();
        $this->assertNotMarked($duplicate);
    }

    public function test_the_handler_itself_refuses_a_person_who_lost_access(): void
    {
        [$duplicate, $kept] = $this->pair();
        $component = $this->page(ViewComplex::class, $duplicate)->mountAction(self::MARK);

        $this->actingAs($this->userWithRole('technician'));

        $component->callMountedAction(['kept_complex_id' => $kept->id])->assertForbidden();

        $this->assertNotMarked($duplicate);
    }

    // ---------------------------------------------------------------- four locales

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['en' => ['en'], 'nl' => ['nl'], 'fr' => ['fr'], 'de' => ['de']];
    }

    #[DataProvider('locales')]
    public function test_every_duplicate_text_exists_in_the_language(string $locale): void
    {
        app()->setLocale($locale);

        $keys = [
            'actions.mark_duplicate', 'actions.unmark_duplicate',
            'duplicates.refused', 'duplicates.kept_label', 'duplicates.kept_help',
            'duplicates.mark_heading', 'duplicates.impact', 'duplicates.impact_none',
            'duplicates.marked_notification', 'duplicates.unmark_heading', 'duplicates.unmark_description',
            'duplicates.unmarked_notification', 'duplicates.chip_of', 'duplicates.chip_has', 'duplicates.chip_more',
            'duplicates.badge', 'duplicates.filter.label', 'duplicates.filter.all', 'duplicates.filter.only',
            'duplicates.filter.exclude',
            'duplicates.errors.itself', 'duplicates.errors.deleted', 'duplicates.errors.kept_is_duplicate',
            'duplicates.errors.has_duplicates', 'duplicates.errors.both_have_equipment',
        ];

        foreach ($keys as $key) {
            $full = 'fieldops::resource.complexes.'.$key;
            $text = __($full);

            $this->assertNotSame($full, $text, "{$locale}: {$key} is missing");
            $this->assertNotSame('', trim($text), "{$locale}: {$key} is empty");

            if ($locale !== 'en') {
                $english = trans($full, [], 'en');
                $this->assertNotSame($english, $text, "{$locale}: {$key} is still the English text");
            }
        }
    }

    public function test_the_english_messages_keep_the_wording_the_service_tests_pin(): void
    {
        foreach (['itself' => 'itself', 'deleted' => 'deleted', 'kept_is_duplicate' => 'already a duplicate',
            'has_duplicates' => 'marked as duplicates of this site', 'both_have_equipment' => 'Choose which site stays'] as $key => $fragment) {
            $this->assertStringContainsString($fragment, __("fieldops::resource.complexes.duplicates.errors.{$key}"));
        }
    }

    #[DataProvider('locales')]
    public function test_the_view_page_shows_the_actions_in_the_language(string $locale): void
    {
        app()->setLocale($locale);
        [$duplicate] = $this->pair();

        $this->page(ViewComplex::class, $duplicate)->assertSee(__('fieldops::resource.complexes.actions.mark_duplicate'));
    }
}
