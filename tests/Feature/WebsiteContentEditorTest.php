<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Pages\AboutContentPage;
use App\Filament\Clusters\Website\Pages\HomeContentPage;
use App\Filament\Clusters\Website\Pages\KennisContentPage;
use App\Filament\Clusters\Website\Pages\PrivacyContentPage;
use App\Filament\Clusters\Website\Pages\SectorenContentPage;
use App\Filament\Clusters\Website\Pages\SectorIndustrieContentPage;
use App\Filament\Clusters\Website\Pages\SectorPubliekContentPage;
use App\Filament\Clusters\Website\Pages\SectorSportContentPage;
use App\Filament\Clusters\Website\Pages\SectorStadionsContentPage;
use App\Filament\Clusters\Website\WebsiteNavigationGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Content\Field;
use Modules\Website\Content\FieldKind;
use Modules\Website\Models\ContentEntry;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CLA-798 T3 / S1 S2 S3 — the Filament editor of the website copy (NL source only). */
final class WebsiteContentEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'technician', 'guard_name' => 'web']);
    }

    private function actingAsRole(string $role): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);
    }

    private function sample(Field $field): string
    {
        return match ($field->kind) {
            FieldKind::Url => 'https://example.com/page',
            FieldKind::Number => '5',
            FieldKind::Enum => $field->options[0],
            default => mb_substr('Tekst '.$field->key, 0, $field->maxLength),
        };
    }

    /** A complete valid form state: every field filled, `$items` rows in each repeater. */
    private function state(int $items = 1, string $page = 'home'): array
    {
        $state = ['review_translations' => true];

        foreach (ContentSchema::sections($page) as $section) {
            foreach ($section->fields as $field) {
                $state[$section->key][$field->key] = $this->sample($field);
            }
            foreach ($section->repeaters as $repeater) {
                for ($i = 1; $i <= $items; $i++) {
                    $state[$section->key][$repeater->key][] = array_map(
                        fn (Field $f): string => in_array($f->kind, [FieldKind::Text, FieldKind::Paragraph], true)
                            ? mb_substr($this->sample($f).' '.$i, 0, $f->maxLength)
                            : $this->sample($f),
                        $repeater->fields,
                    );
                }
            }
        }

        return $state;
    }

    private function save(array $state): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(HomeContentPage::class)->fillForm($state)->call('save');
    }

    private function nl(string $section, string $key, int $item = 0): ?string
    {
        return ContentEntry::query()
            ->where(['page' => 'home', 'section' => $section, 'key' => $key, 'item_index' => $item])
            ->first()?->getTranslations('value')['nl'] ?? null;
    }

    /** @return list<Field> every field of the home page, once (a repeater's fields count once) */
    private function allFields(): array
    {
        $fields = [];
        foreach (ContentSchema::sections('home') as $section) {
            array_push($fields, ...array_values($section->fields));
            foreach ($section->repeaters as $repeater) {
                array_push($fields, ...array_values($repeater->fields));
            }
        }

        return $fields;
    }

    public function test_the_page_renders_for_an_admin_and_is_forbidden_for_a_technician(): void
    {
        $this->actingAsRole('super_admin');
        $this->get(HomeContentPage::getUrl(panel: 'admin'))->assertOk();

        $this->actingAsRole('technician');
        $this->assertFalse(HomeContentPage::canAccess());
        $this->get(HomeContentPage::getUrl(panel: 'admin'))->assertForbidden();
    }

    /**
     * The editor is for the Claesen site (web-v5). Electro Bertels keeps its page copy in Git
     * (decision D-F, odd/tasks/website-content-seeders.md), so the page never opens there,
     * not even for a super admin, and stays out of its sidebar.
     */
    public function test_the_editor_is_not_available_in_the_bertels_panel(): void
    {
        $organization = \Modules\Core\Models\Organization::factory()->create(['slug' => 'electro-bertels']);
        Site::factory()->create(['organization_id' => $organization->id, 'key' => 'electro-bertels']);
        $this->actingAsRole('super_admin');

        $this->get('/bertels/website/content-home')->assertForbidden();
        $this->get('/bertels/website/settings-general')->assertSuccessful()
            ->assertDontSee('/bertels/website/content-home', false);
        $this->get(HomeContentPage::getUrl(panel: 'admin'))->assertOk();
    }

    public function test_the_page_lives_in_the_content_group_with_its_schema_label(): void
    {
        $this->assertSame(WebsiteNavigationGroups::label(WebsiteNavigationGroups::CONTENT), HomeContentPage::getNavigationGroup());
        $this->assertSame(__(ContentSchema::pageLabelKey('home')), HomeContentPage::getNavigationLabel());
    }

    public function test_the_form_fills_from_the_stored_nl_entries(): void
    {
        $this->actingAsRole('super_admin');
        ContentEntry::factory()->create(['section' => 'hero', 'key' => 'kicker', 'value' => ['nl' => 'Hallo', 'fr' => 'Salut']]);
        ContentEntry::factory()->review()->create(['section' => 'faq', 'key' => 'questions.question', 'item_index' => 1, 'value' => ['nl' => 'Eén']]);
        ContentEntry::factory()->review()->create(['section' => 'faq', 'key' => 'questions.question', 'item_index' => 2, 'value' => ['nl' => 'Twee']]);

        $test = Livewire::test(HomeContentPage::class)->assertFormSet(['hero.kicker' => 'Hallo']);
        $rows = array_values($test->get('data.faq.questions'));

        $this->assertSame(['Eén', 'Twee'], array_column($rows, 'question'));
    }

    public function test_the_hero_credit_round_trips_as_a_name_and_a_localized_place(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $state = $this->state();
        $state['hero']['credit_name'] = 'Ghelamco Arena';
        $state['hero']['credit_place'] = 'Gent';
        $this->save($state)->assertHasNoFormErrors();

        $this->assertSame('Ghelamco Arena', $this->nl('hero', 'credit_name'));
        $this->assertSame('Gent', $this->nl('hero', 'credit_place'));
        $this->assertNull($this->nl('hero', 'credit'));
        Livewire::test(HomeContentPage::class)->assertFormSet(['hero.credit_name' => 'Ghelamco Arena', 'hero.credit_place' => 'Gent']);

        $state['hero']['credit_place'] = '';
        $this->save($state)->assertHasFormErrors(['hero.credit_place']);
        $this->assertSame('Gent', $this->nl('hero', 'credit_place'));
    }

    public function test_saving_creates_rows_at_their_addresses_with_the_chosen_mode(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $this->save($this->state(2))->assertHasNoFormErrors();

        $this->assertSame('Tekst kicker', $this->nl('hero', 'kicker'));
        $this->assertSame('Tekst question 1', $this->nl('faq', 'questions.question', 1));
        $this->assertSame('Tekst question 2', $this->nl('faq', 'questions.question', 2));
        $this->assertNull($this->nl('faq', 'questions.question', 3));
        $this->assertSame(ContentEntry::TRANSLATION_MODE_REVIEW, ContentEntry::query()->value('translation_mode'));
        $this->assertSame(1, ContentEntry::query()->distinct()->count('site_id'));
        $this->assertSame(Site::claesenId(), (int) ContentEntry::query()->value('site_id'));
    }

    public function test_reordering_and_removing_repeater_items_rewrites_indexes_and_deletes_the_rest(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $three = $this->state(3);
        $this->save($three);

        $two = $three;
        $two['faq']['questions'] = [$three['faq']['questions'][2], $three['faq']['questions'][0]];
        $this->save($two)->assertHasNoFormErrors();

        $this->assertSame('Tekst question 3', $this->nl('faq', 'questions.question', 1));
        $this->assertSame('Tekst question 1', $this->nl('faq', 'questions.question', 2));
        $this->assertNull($this->nl('faq', 'questions.question', 3));
        $this->assertSame(0, ContentEntry::query()->where('section', 'faq')->where('item_index', 3)->count());
    }

    public function test_unchanged_values_are_not_rewritten(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $state = $this->state(2);
        $this->save($state);

        $old = now()->subDay()->startOfSecond();
        ContentEntry::query()->toBase()->update(['updated_at' => $old]);
        $activities = Activity::query()->count();

        $test = Livewire::test(HomeContentPage::class);
        $this->assertFalse($test->instance()->hasUnsavedChanges());
        $test->call('save')->assertHasNoFormErrors();

        $this->assertSame(0, ContentEntry::query()->where('updated_at', '!=', $old)->count());
        $this->assertSame($activities, Activity::query()->count());

        $changed = $state;
        $changed['hero']['kicker'] = 'Nieuw';
        $this->save($changed);
        $this->assertSame(1, ContentEntry::query()->where('updated_at', '!=', $old)->count());
        $this->assertSame('Nieuw', $this->nl('hero', 'kicker'));
    }

    public function test_other_sites_and_other_pages_are_untouched(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $otherSite = ContentEntry::factory()->create(['site_id' => Site::factory()->create()->id, 'value' => ['nl' => 'Andere site']]);
        $otherPage = ContentEntry::factory()->create(['page' => 'about', 'section' => 'x', 'key' => 'y', 'value' => ['nl' => 'Andere pagina']]);

        $this->save($this->state())->assertHasNoFormErrors();
        $this->save(array_replace($this->state(), ['hero' => ['kicker' => 'Aangepast'] + $this->state()['hero']]));

        $this->assertSame('Andere site', $otherSite->fresh()->getTranslations('value')['nl']);
        $this->assertSame('Andere pagina', $otherPage->fresh()->getTranslations('value')['nl']);
        $this->assertEquals($otherSite->updated_at, $otherSite->fresh()->updated_at);
    }

    public function test_invalid_input_is_rejected_and_nothing_is_stored(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $long = $this->state();
        $long['hero']['kicker'] = str_repeat('a', 81);
        $this->save($long)->assertHasFormErrors(['hero.kicker']);

        $html = $this->state();
        $html['hero']['title_lead'] = 'Hello <b>bold</b>';
        $this->save($html)->assertHasFormErrors(['hero.title_lead']);

        $url = $this->state();
        $url['timeline']['entries'][0]['source_url'] = 'javascript:alert(1)';
        $this->save($url)->assertHasFormErrors();

        $this->assertSame(0, ContentEntry::query()->count());
    }

    public function test_the_review_toggle_maps_to_translation_mode(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $state = $this->state();
        $state['review_translations'] = false;
        $this->save($state);
        $this->assertSame([ContentEntry::TRANSLATION_MODE_AUTO], ContentEntry::query()->pluck('translation_mode')->unique()->all());

        $state['review_translations'] = true;
        $this->save($state);
        $this->assertSame([ContentEntry::TRANSLATION_MODE_REVIEW], ContentEntry::query()->pluck('translation_mode')->unique()->all());

        Livewire::test(HomeContentPage::class)->assertFormSet(['review_translations' => true]);
    }

    public function test_saving_queues_the_ai_translation_only_for_translatable_changes(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $state = $this->state();
        $this->save($state);

        // state() fills one item per repeater, so one row per field.
        $translatable = count(array_filter($this->allFields(), fn (Field $f): bool => $f->translatable));
        Queue::assertPushed(TranslateModelAttributesJob::class, $translatable);

        Queue::fake();
        $state['hero']['credit_name'] = 'Andere arena';
        $this->save($state);
        Queue::assertNotPushed(TranslateModelAttributesJob::class);

        $state['hero']['kicker'] = 'Nieuwe kicker';
        $this->save($state);
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
    }

    /** @return array<string, array{0: class-string, 1: string, 2: string}> */
    public static function newPages(): array
    {
        return [
            'over-ons' => [AboutContentPage::class, 'over-ons', 'content-over-ons'],
            'kennis' => [KennisContentPage::class, 'kennis', 'content-kennis'],
            'sector-sport' => [SectorSportContentPage::class, 'sector-sport', 'content-sector-sport'],
            'sectoren' => [SectorenContentPage::class, 'sectoren', 'content-sectoren'],
            'privacy' => [PrivacyContentPage::class, 'privacy', 'content-privacy'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('newPages')]
    public function test_over_ons_and_kennis_pages_render_for_an_admin_only(string $class, string $page, string $slug): void
    {
        $this->assertSame($page, $class::contentPage());
        $this->assertSame(__(ContentSchema::pageLabelKey($page)), $class::getNavigationLabel());

        $organization = \Modules\Core\Models\Organization::factory()->create(['slug' => 'electro-bertels']);
        Site::factory()->create(['organization_id' => $organization->id, 'key' => 'electro-bertels']);
        $this->actingAsRole('super_admin');
        $this->get($class::getUrl(panel: 'admin'))->assertOk();
        $this->assertStringEndsWith("/website/{$slug}", $class::getUrl(panel: 'admin'));
        $this->get("/bertels/website/{$slug}")->assertForbidden();

        $this->actingAsRole('technician');
        $this->assertFalse($class::canAccess());
        $this->get($class::getUrl(panel: 'admin'))->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('newPages')]
    public function test_over_ons_and_kennis_save_round_trips_within_every_max_length(string $class, string $page, string $slug): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $state = $this->state(3, $page);

        Livewire::test($class)->fillForm($state)->call('save')->assertHasNoFormErrors();

        $this->assertSame($page, ContentEntry::query()->distinct()->value('page'));
        $this->assertSame(1, ContentEntry::query()->distinct()->count('page'));
        // The first field of the first section stands for the page (sectoren has no seo section).
        $section = array_key_first(ContentSchema::sections($page));
        $field = array_key_first(ContentSchema::section($page, $section)->fields);
        $max = ContentSchema::field($page, $section, $field)->maxLength;
        Livewire::test($class)->assertFormSet(["{$section}.{$field}" => $state[$section][$field]]);

        $long = $state;
        $long[$section][$field] = str_repeat('a', $max + 1);
        Livewire::test($class)->fillForm($long)->call('save')->assertHasFormErrors(["{$section}.{$field}"]);
    }

    /** The other three sector editors are the same one-line subclasses: slug, page and admin-only access. */
    public function test_the_remaining_sector_pages_render_for_an_admin_only(): void
    {
        $this->actingAsRole('super_admin');
        foreach (['stadions' => SectorStadionsContentPage::class, 'industrie' => SectorIndustrieContentPage::class, 'publiek' => SectorPubliekContentPage::class] as $sector => $class) {
            $this->assertSame("sector-{$sector}", $class::contentPage());
            $this->get($class::getUrl(panel: 'admin'))->assertOk();
            $this->assertStringEndsWith("/website/content-sector-{$sector}", $class::getUrl(panel: 'admin'));
        }
        $this->assertGreaterThan(KennisContentPage::getNavigationSort(), SectorSportContentPage::getNavigationSort());
        $this->assertGreaterThan(SectorPubliekContentPage::getNavigationSort(), SectorenContentPage::getNavigationSort());
    }

    /** A positional list can be edited but not reordered or emptied item by item; a free list can. */
    public function test_positional_lists_cannot_be_reordered_or_have_items_deleted(): void
    {
        $this->actingAsRole('super_admin');
        $test = Livewire::test(HomeContentPage::class);

        $test->assertFormFieldExists('sectors.cards', 'form', fn (\Filament\Forms\Components\Repeater $r): bool => ! $r->isReorderable() && ! $r->isDeletable());
        $test->assertFormFieldExists('method.steps', 'form', fn (\Filament\Forms\Components\Repeater $r): bool => ! $r->isReorderable() && ! $r->isDeletable());
        $test->assertFormFieldExists('faq.questions', 'form', fn (\Filament\Forms\Components\Repeater $r): bool => $r->isReorderable() && $r->isDeletable());
    }

    /**
     * CLA-798 T10: production may still hold rows at the removed address home.hero.credit. They
     * become orphans: the import, the API, the editor and the badge must ignore them without errors.
     */
    public function test_legacy_credit_orphan_survives_import_editor_and_badge(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $legacy = ContentEntry::factory()->create([
            'site_id' => Site::claesenId(),
            'page' => 'home',
            'section' => 'hero',
            'key' => 'credit',
            'value' => ['nl' => 'Legacy caption'],
        ]);
        $original = $legacy->fresh()->getRawOriginal();

        $code = \Illuminate\Support\Facades\Artisan::call('website:import-content', [
            'file' => base_path('Modules/Website/database/data/content/claesen.json'),
        ]);
        $this->assertSame(0, $code);
        $this->assertSame($original, $legacy->fresh()->getRawOriginal());

        $this->getJson('/v1/website/content?page=home')->assertOk()->assertJsonMissingPath('data.home.hero.credit');

        $form = Livewire::test(HomeContentPage::class);
        $this->assertArrayNotHasKey('credit', $form->get('data.hero'));

        $this->assertIsInt(\App\Filament\Clusters\Website\WebsiteNavigationBadges::forContentPage('home'));
        $this->get(HomeContentPage::getUrl(panel: 'admin'))->assertOk();

        $this->save($this->state())->assertHasNoFormErrors();
        $this->assertSame($original, $legacy->fresh()->getRawOriginal());

        $before = ContentEntry::query()->orderBy('id')->get()->toJson();
        $invalid = $this->state();
        $invalid['hero']['credit_place'] = '<invalid>';
        $this->save($invalid)->assertHasFormErrors(['hero.credit_place']);
        $this->assertSame($before, ContentEntry::query()->orderBy('id')->get()->toJson());
    }
}

