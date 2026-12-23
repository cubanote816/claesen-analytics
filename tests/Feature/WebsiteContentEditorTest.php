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

/** CLA-798 T3 / S1 S2 S3 — the Filament editor of the website copy (one neutral input, CLA-823). */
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
                for ($i = 1; $i <= max($items, $repeater->min); $i++) {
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

    /** The text a person typed (CLA-823: the source slot, in the panel locale for a new row), not the nl slot. */
    private function source(string $section, string $key, int $item = 0): ?string
    {
        return ContentEntry::query()
            ->where(['page' => 'home', 'section' => $section, 'key' => $key, 'item_index' => $item])
            ->first()?->sourceText();
    }

    /** @return list<Field> every field of the home page, once per row state() saves (a repeater's fields count once per item) */
    private function allFields(): array
    {
        $fields = [];
        foreach (ContentSchema::sections('home') as $section) {
            array_push($fields, ...array_values($section->fields));
            foreach ($section->repeaters as $repeater) {
                for ($i = 0; $i < max(1, $repeater->min); $i++) { // state() fills max(1, min) items
                    array_push($fields, ...array_values($repeater->fields));
                }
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

        $this->assertSame('Ghelamco Arena', $this->source('hero', 'credit_name'));
        $this->assertSame('Gent', $this->source('hero', 'credit_place'));
        $this->assertNull($this->source('hero', 'credit'));
        Livewire::test(HomeContentPage::class)->assertFormSet(['hero.credit_name' => 'Ghelamco Arena', 'hero.credit_place' => 'Gent']);

        $state['hero']['credit_place'] = '';
        $this->save($state)->assertHasFormErrors(['hero.credit_place']);
        $this->assertSame('Gent', $this->source('hero', 'credit_place'));
    }

    public function test_saving_creates_rows_at_their_addresses_with_the_chosen_mode(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $this->save($this->state(2))->assertHasNoFormErrors();

        $this->assertSame('Tekst kicker', $this->source('hero', 'kicker'));
        $this->assertSame('Tekst question 1', $this->source('faq', 'questions.question', 1));
        $this->assertSame('Tekst question 2', $this->source('faq', 'questions.question', 2));
        $this->assertNull($this->source('faq', 'questions.question', 3));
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

        $this->assertSame('Tekst question 3', $this->source('faq', 'questions.question', 1));
        $this->assertSame('Tekst question 1', $this->source('faq', 'questions.question', 2));
        $this->assertNull($this->source('faq', 'questions.question', 3));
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
        $this->assertSame('Nieuw', $this->source('hero', 'kicker'));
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

        // state() fills max(1, min) items per repeater, so one row per field and item.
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

    public function test_saving_translatable_text_offers_a_link_to_translation_review_for_that_page_only_then(): void
    {
        $this->actingAsRole('super_admin');
        $state = $this->state();
        $this->save($state);

        $expectedUrl = \App\Filament\Clusters\Website\Pages\TranslationReviewPage::getUrl(['filters' => ['page' => ['value' => 'home']]]);

        // Only a non-translatable field changed: plain notification, no action.
        $state['hero']['credit_name'] = 'Andere arena';
        $this->save($state)->assertNotified(
            \Filament\Notifications\Notification::make()->title(__('website.content.editor.saved'))->success()
        );
        $this->assertNull($this->lastNotificationAction());

        // A translatable text changed: the notification offers the review, pointing at the page filter.
        $state['hero']['kicker'] = 'Nieuwe kicker';
        $this->save($state);
        $action = $this->lastNotificationAction();
        $this->assertNotNull($action);
        $this->assertSame(__('website.content.editor.review_translations_action'), $action['label']);
        $this->assertSame($expectedUrl, $action['url']);
        $this->assertStringContainsString('home', $expectedUrl);
    }

    /** @return ?array{label: string, url: ?string} the first action of the latest notification sent */
    private function lastNotificationAction(): ?array
    {
        app(\Filament\Notifications\NotificationMailbox::class)->flush();
        $component = new \Filament\Notifications\Livewire\Notifications;
        $component->mount();
        $component->pullNotifications();
        $last = $component->notifications->last()?->toArray();
        $actions = array_values($last['actions'] ?? []);

        return $actions === [] ? null : ['label' => (string) $actions[0]['label'], 'url' => $actions[0]['url'] ?? null];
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

    // ─── CLA-823 T2 (S3 S5): one neutral input, the source may live in any locale ─────────

    /** Replace every slot of the row's `value` (setTranslations merges, so write the whole JSON). */
    private function setSlots(ContentEntry $entry, array $slots): void
    {
        \Illuminate\Support\Facades\DB::table($entry->getTable())->where('id', $entry->id)->update(['value' => json_encode($slots)]);
    }

    /** Saves a full form, then turns hero.kicker into a text relocated to fr (nl = machine draft). */
    private function relocatedKicker(): array
    {
        $state = $this->state();
        $this->save($state);
        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->setSlots($kicker, ['fr' => 'Bienvenue', 'nl' => 'Welkom']);
        app(\Modules\Intelligence\Services\TranslationStateService::class)
            ->recordState($kicker, 'value', 'nl', \Modules\Intelligence\Models\TranslationState::STATUS_MACHINE, 'fr');
        $state['hero']['kicker'] = 'Bienvenue';

        return $state;
    }

    public function test_the_form_fills_a_relocated_text_from_its_source_locale(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $state = $this->relocatedKicker();

        $test = Livewire::test(HomeContentPage::class)->assertFormSet(['hero.kicker' => 'Bienvenue']);
        $this->assertFalse($test->instance()->hasUnsavedChanges());

        Queue::fake();
        $test->fillForm($state)->call('save')->assertHasNoFormErrors();
        Queue::assertNotPushed(TranslateModelAttributesJob::class);
    }

    public function test_editing_a_relocated_text_writes_its_source_slot_not_nl(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        $state = $this->relocatedKicker();

        Queue::fake();
        $state['hero']['kicker'] = 'Bonjour';
        $this->save($state)->assertHasNoFormErrors();

        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->assertSame(['fr' => 'Bonjour', 'nl' => 'Welkom'], $kicker->getTranslations('value'));
        $this->assertSame('fr', $kicker->sourceLocale());
        $this->assertSame(\Modules\Intelligence\Models\TranslationState::STATUS_STALE, $kicker->translationStates()->get('nl')?->status);
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $job): bool => (fn () => $this->sourceLocale === 'fr' && $this->relocateSource === true)->call($job),
        );
    }

    public function test_a_new_text_is_stored_in_the_panel_locale_and_translated_from_it(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        app()->setLocale('en');

        $this->save($this->state())->assertHasNoFormErrors();

        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->assertSame(['en' => 'Tekst kicker'], $kicker->getTranslations('value'));
        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $job): bool => (fn () => $this->modelId === $kicker->id && $this->sourceLocale === 'en')->call($job),
        );

        // Non-translatable fields (url/number/enum, untranslated names) keep living in nl.
        $credit = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'credit_name'])->firstOrFail();
        $this->assertSame(['nl' => 'Tekst credit_name'], $credit->getTranslations('value'));
    }

    /** A saved home page whose kicker holds Dutch typed text plus fr/en/de, with the given states. */
    private function approvedKicker(array $statuses): void
    {
        app()->setLocale('nl');
        Queue::fake();
        $this->save($this->state())->assertHasNoFormErrors();
        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->setSlots($kicker, ['nl' => 'Welkom', 'fr' => 'Bienvenue', 'en' => 'Welcome', 'de' => 'Willkommen']);
        $service = app(\Modules\Intelligence\Services\TranslationStateService::class);
        foreach ($statuses as $locale => $status) {
            $service->recordState($kicker, 'value', $locale, $status, 'nl');
        }
    }

    /** Edit the kicker to French, run the queued job with the engine detecting fr, and assert the relocation. */
    private function editKickerInFrenchAndRelocate(): void
    {
        $state = $this->state();
        $state['hero']['kicker'] = 'Nouveau titre';
        Queue::fake();
        $this->save($state)->assertHasNoFormErrors();

        /** @var TranslateModelAttributesJob $job */
        $job = Queue::pushed(TranslateModelAttributesJob::class)->last();
        Queue::fake();

        $gemini = $this->mock(\Modules\Intelligence\Services\GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn([
            'detected_locale' => 'fr',
            'detected_confidence' => 'high',
            'translations' => ['fr' => 'Nouveau titre', 'en' => 'New title', 'de' => 'Neuer Titel'],
        ]);
        $job->handle($gemini);

        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->assertSame('fr', $kicker->sourceLocale());
        $this->assertSame('Nouveau titre', $kicker->sourceText());
        Livewire::test(HomeContentPage::class)->assertFormSet(['hero.kicker' => 'Nouveau titre']);
    }

    public function test_editing_a_reviewed_entry_in_another_language_relocates_instead_of_serving_wrong_language(): void
    {
        $this->actingAsRole('super_admin');
        $reviewed = \Modules\Intelligence\Models\TranslationState::STATUS_REVIEWED;
        $this->approvedKicker(['fr' => $reviewed, 'en' => $reviewed, 'de' => $reviewed]);

        $this->editKickerInFrenchAndRelocate();

        $this->getJson('/v1/website/content?page=home', ['Accept-Language' => 'nl'])->assertOk()->assertJsonMissingPath('data.home.hero.kicker');
        $this->getJson('/v1/website/content?page=home', ['Accept-Language' => 'fr'])->assertOk()->assertJsonPath('data.home.hero.kicker', 'Nouveau titre');
    }

    public function test_editing_an_entry_whose_detected_target_was_reviewed_does_not_revert_source_text(): void
    {
        $this->actingAsRole('super_admin');
        $status = \Modules\Intelligence\Models\TranslationState::class;
        $this->approvedKicker(['fr' => $status::STATUS_REVIEWED, 'en' => $status::STATUS_MACHINE, 'de' => $status::STATUS_MACHINE]);

        $this->editKickerInFrenchAndRelocate();
    }

    public function test_an_unchanged_resave_of_a_fully_reviewed_entry_keeps_its_states_and_queues_nothing(): void
    {
        $this->actingAsRole('super_admin');
        $reviewed = \Modules\Intelligence\Models\TranslationState::STATUS_REVIEWED;
        $this->approvedKicker(['fr' => $reviewed, 'en' => $reviewed, 'de' => $reviewed]);
        $state = $this->state();
        $state['hero']['kicker'] = 'Welkom';
        Queue::fake();

        $this->save($state)->assertHasNoFormErrors();

        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $statuses = $kicker->translationStates()->map(fn ($state): string => $state->status)->all();
        ksort($statuses);
        $this->assertSame(['de' => $reviewed, 'en' => $reviewed, 'fr' => $reviewed], $statuses);
        Queue::assertNotPushed(TranslateModelAttributesJob::class);
    }

    /** L6: a changed text sends published translations to stale (metadata kept); auto mode serves the old one until replaced. */
    public function test_changed_text_marks_published_translations_stale_and_auto_mode_serves_old_text_until_replaced(): void
    {
        $this->actingAsRole('super_admin');
        app()->setLocale('nl');
        Queue::fake();

        $state = $this->state();
        $state['review_translations'] = false;
        $this->save($state)->assertHasNoFormErrors();

        $kicker = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->setSlots($kicker, ['nl' => 'Welkom', 'fr' => 'Bienvenue', 'en' => 'Welcome', 'de' => 'Willkommen']);
        $service = app(\Modules\Intelligence\Services\TranslationStateService::class);
        foreach (['fr', 'en', 'de'] as $locale) {
            $service->recordState($kicker, 'value', $locale, \Modules\Intelligence\Models\TranslationState::STATUS_PUBLISHED, 'nl', 'old-hash', 2);
        }

        $state['hero']['kicker'] = 'Nouveau titre';
        Queue::fake();
        $this->save($state)->assertHasNoFormErrors();

        $states = $kicker->fresh()->translationStates();
        foreach (['fr', 'en', 'de'] as $locale) {
            $this->assertSame(\Modules\Intelligence\Models\TranslationState::STATUS_STALE, $states->get($locale)?->status);
            $this->assertSame('nl', $states->get($locale)?->source_locale);
            $this->assertSame('old-hash', $states->get($locale)?->source_hash);
            $this->assertSame(2, $states->get($locale)?->glossary_version);
        }

        $this->getJson('/v1/website/content?page=home', ['Accept-Language' => 'en'])
            ->assertOk()->assertJsonPath('data.home.hero.kicker', 'Welcome');

        /** @var TranslateModelAttributesJob $job */
        $job = Queue::pushed(TranslateModelAttributesJob::class)->last();
        Queue::fake();

        $gemini = $this->mock(\Modules\Intelligence\Services\GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')
            ->once()
            ->withArgs(fn (string $text, array $locales): bool => $text === 'Nouveau titre' && array_diff(['fr', 'en', 'de'], $locales) === [])
            ->andReturn([
                'detected_locale' => 'fr',
                'detected_confidence' => 'high',
                'translations' => ['fr' => 'Nouveau titre', 'en' => 'New title', 'de' => 'Neuer Titel'],
            ]);
        $job->handle($gemini);

        $fresh = $kicker->fresh();
        $this->assertSame('New title', $fresh->getTranslations('value')['en']);
        $this->assertSame('Neuer Titel', $fresh->getTranslations('value')['de']);
        $this->getJson('/v1/website/content?page=home', ['Accept-Language' => 'en'])
            ->assertOk()->assertJsonPath('data.home.hero.kicker', 'New title');
        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $followUp): bool => (fn () => $this->sourceLocale === 'fr')->call($followUp),
        );
    }
}
