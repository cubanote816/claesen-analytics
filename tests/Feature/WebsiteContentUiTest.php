<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Clusters\Website\Pages\HomeContentPage;
use App\Filament\Clusters\Website\Pages\NotFoundContentPage;
use App\Filament\Clusters\Website\Pages\UiContentPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Content\Field;
use Modules\Website\Content\FieldKind;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\ContentEntry;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CLA-798 T8 / S1 S2 S3 — the site chrome (`ui`) and the 404 page (`notfound`), with their placeholders. */
final class WebsiteContentUiTest extends TestCase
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

    /** @return array<string, array<string, Field>> section => key => field of a top-level-only page */
    private function fields(string $page): array
    {
        $fields = [];
        foreach (ContentSchema::sections($page) as $section) {
            $fields[$section->key] = $section->fields;
            $this->assertSame([], $section->repeaters, "{$page}.{$section->key} has no repeaters");
        }

        return $fields;
    }

    private function sample(Field $field): string
    {
        return $field->key.implode('', array_map(fn (string $t): string => " {{$t}}", $field->placeholders));
    }

    /** @return array<string, mixed> a complete valid form state of a top-level-only page */
    private function state(string $page): array
    {
        $state = ['review_translations' => true];
        foreach ($this->fields($page) as $section => $fields) {
            foreach ($fields as $key => $field) {
                $state[$section][$key] = $this->sample($field);
            }
        }

        return $state;
    }

    /** The text a person typed (CLA-823: the source slot — the panel locale for a new row), not the nl slot. */
    private function source(string $page, string $section, string $key): ?string
    {
        return ContentEntry::query()
            ->where(['page' => $page, 'section' => $section, 'key' => $key, 'item_index' => 0])
            ->first()?->sourceText();
    }

    public function test_the_registry_addresses_the_chrome_by_its_website_key(): void
    {
        $this->assertContains('ui', ContentSchema::pages());
        $this->assertContains('notfound', ContentSchema::pages());

        $field = ContentSchema::field('ui', 'nav', 'nav_projects');
        $this->assertNotNull($field);
        $this->assertTrue($field->translatable);
        $this->assertTrue($field->required);
        $this->assertTrue(ContentSchema::isValidAddress('ui', 'form_errors', 'form_err_too_long', 0));
        $this->assertFalse(ContentSchema::isValidAddress('ui', 'nav', 'nav_projects', 1));
        $this->assertSame(['nav', 'footer', 'a11y', 'announcements', 'projects', 'case', 'form_quote', 'form_errors', 'form_guide', 'tool', 'meta'], array_keys(ContentSchema::sections('ui')));
        $this->assertSame(['head', 'message'], array_keys(ContentSchema::sections('notfound')));
        $this->assertSame(
            ['title', 'meta_title', 'meta_description'],
            array_keys(ContentSchema::section('notfound', 'head')->fields),
        );
        $this->assertSame(['text', 'link_home', 'link_projects'], array_keys(ContentSchema::section('notfound', 'message')->fields));
    }

    /** T10: the website's announcement carousel labels; plain labels, no tokens. */
    public function test_the_announcement_labels_are_a_section_of_six_plain_translatable_fields(): void
    {
        $keys = ['announcement_label', 'announcement_close', 'announcement_prev', 'announcement_next', 'announcement_pause', 'announcement_play'];
        $fields = ContentSchema::section('ui', 'announcements')->fields;
        $this->assertSame($keys, array_keys($fields));
        foreach ($fields as $field) {
            $this->assertTrue($field->translatable);
            $this->assertTrue($field->required);
            $this->assertSame([], $field->placeholders);
            $this->assertGreaterThanOrEqual(40, $field->maxLength);
        }
        $this->assertGreaterThanOrEqual((int) ceil(mb_strlen('Mettre les annonces en pause') * 1.6), $fields['announcement_pause']->maxLength);
    }

    public function test_the_announcements_section_renders_in_the_ui_editor_and_round_trips(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        $state = $this->state('ui');
        $state['announcements']['announcement_pause'] = 'Mededelingen pauzeren';
        Livewire::test(UiContentPage::class)
            ->assertFormExists()
            ->fillForm($state)->call('save')->assertHasNoFormErrors();
        $this->assertSame('Mededelingen pauzeren', $this->source('ui', 'announcements', 'announcement_pause'));
        Livewire::test(UiContentPage::class)->assertFormSet(['announcements.announcement_pause' => 'Mededelingen pauzeren']);
    }

    public function test_copy_registered_elsewhere_or_unused_is_not_in_the_chrome(): void
    {
        foreach (['meta_about_title', 'meta_about_desc', 'meta_knowledge_title', 'meta_knowledge_desc', 'meta_privacy_title', 'meta_privacy_desc', 'meta_sector_desc', 'case_related'] as $key) {
            foreach (array_keys($this->fields('ui')) as $section) {
                $this->assertNull(ContentSchema::field('ui', $section, $key), "{$key} must not be registered");
            }
        }
        $this->assertNotNull(ContentSchema::field('ui', 'meta', 'meta_home_desc'));
    }

    public function test_placeholders_are_recorded_for_the_keys_that_have_them(): void
    {
        $expected = [
            'projects.proj_count' => ['n', 'total'], 'projects.lb_open' => ['n'], 'projects.lb_caption' => ['n', 'title', 'total'],
            'case.case_prev' => ['title'], 'case.case_next_aria' => ['title'], 'form_errors.form_err_too_long' => ['max'],
            'form_quote.form_consent' => ['privacy'], 'form_quote.form_ok_title' => ['name'], 'form_quote.form_ok_text' => ['org', 'type'],
            'form_quote.form_quote_msg_type' => ['type'], 'form_quote.form_quote_msg_timing' => ['timing'],
            'form_quote.form_quote_msg_text' => ['text'], 'form_guide.form_guide_ok_text' => ['email'],
        ];
        $found = [];
        foreach ($this->fields('ui') as $section => $fields) {
            foreach ($fields as $key => $field) {
                if ($field->placeholders !== []) {
                    $copy = $field->placeholders;
                    sort($copy);
                    $found["{$section}.{$key}"] = $copy;
                }
            }
        }
        ksort($expected);
        ksort($found);
        $this->assertSame($expected, $found);
    }

    public function test_an_nl_value_must_keep_exactly_the_placeholders_of_the_field(): void
    {
        $rules = ContentSchema::rulesFor('ui', 'projects', 'proj_count', 0);
        $check = fn (string $nl): bool => Validator::make(['value' => ['nl' => $nl]], $rules)->passes();

        $this->assertTrue($check('{n} van {total}'));
        $this->assertTrue($check('{total} / {n}'));
        $this->assertFalse($check('{n} van'));
        $this->assertFalse($check('{n} van {total} {x}'));
        $this->assertFalse($check('{n} van {totaal}'));
        $this->assertFalse($check('geen'));

        $plain = ContentSchema::rulesFor('ui', 'nav', 'nav_about', 0);
        $this->assertTrue(Validator::make(['value' => ['nl' => 'Over ons']], $plain)->passes());
        // L20: ordinary copy accepts braces freely, as at HEAD 55193e13.
        $this->assertTrue(Validator::make(['value' => ['nl' => 'Over {n}']], $plain)->passes());
    }

    public function test_every_chrome_field_has_headroom_over_its_longest_current_value(): void
    {
        foreach ($this->fields('ui') as $fields) {
            foreach ($fields as $field) {
                $this->assertGreaterThanOrEqual(40, $field->maxLength);
                $this->assertTrue($field->translatable);
            }
        }
        $this->assertGreaterThanOrEqual(184, ContentSchema::field('ui', 'form_errors', 'form_err_throttled')->maxLength);
        $this->assertGreaterThanOrEqual(164, ContentSchema::field('ui', 'meta', 'meta_home_desc')->maxLength);
    }

    public function test_the_api_serves_ui_and_notfound_in_the_request_locale(): void
    {
        ContentEntry::factory()->create(['page' => 'ui', 'section' => 'nav', 'key' => 'nav_about', 'value' => ['nl' => 'Over ons', 'fr' => 'À propos']]);
        ContentEntry::factory()->create(['page' => 'notfound', 'section' => 'message', 'key' => 'link_home', 'value' => ['nl' => 'Naar de homepage', 'fr' => 'Vers l’accueil']]);

        $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => 'fr'])->assertOk()
            ->assertExactJson(['data' => ['ui' => ['nav' => ['nav_about' => 'À propos']]], 'locale' => 'fr']);
        $this->getJson('/v1/website/content', ['Accept-Language' => 'nl'])->assertOk()
            ->assertExactJson(['data' => [
                'ui' => ['nav' => ['nav_about' => 'Over ons']],
                'notfound' => ['message' => ['link_home' => 'Naar de homepage']],
            ], 'locale' => 'nl']);
    }

    public function test_a_translation_with_other_placeholders_than_the_nl_source_is_not_served(): void
    {
        ContentEntry::factory()->create(['page' => 'ui', 'section' => 'projects', 'key' => 'proj_count', 'value' => [
            'nl' => '{n} van {total}', 'fr' => '{n} sur {x}', 'en' => '{total} of {n}', 'de' => '{n} von',
        ]]);

        $get = fn (string $locale) => $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => $locale]);

        $get('nl')->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => '{n} van {total}']]], 'locale' => 'nl']);
        $get('en')->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => '{total} of {n}']]], 'locale' => 'en']);
        $get('fr')->assertExactJson(['data' => [], 'locale' => 'fr']);
        $get('de')->assertExactJson(['data' => [], 'locale' => 'de']);
    }

    public function test_the_ui_editor_renders_for_an_admin_and_not_for_a_technician(): void
    {
        $this->actingAsRole('super_admin');
        $this->get(UiContentPage::getUrl(panel: 'admin'))->assertOk();
        $this->get(NotFoundContentPage::getUrl(panel: 'admin'))->assertOk();

        $this->actingAsRole('technician');
        $this->assertFalse(UiContentPage::canAccess());
        $this->assertFalse(NotFoundContentPage::canAccess());
        $this->get(UiContentPage::getUrl(panel: 'admin'))->assertForbidden();
        $this->get(NotFoundContentPage::getUrl(panel: 'admin'))->assertForbidden();
    }

    public function test_the_editors_are_closed_in_the_bertels_panel(): void
    {
        $organization = Organization::factory()->create(['slug' => 'electro-bertels']);
        Site::factory()->create(['organization_id' => $organization->id, 'key' => 'electro-bertels']);
        $this->actingAsRole('super_admin');

        $this->get('/bertels/website/content-ui')->assertForbidden();
        $this->get('/bertels/website/content-notfound')->assertForbidden();
    }

    public function test_saving_round_trips_through_the_form(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        Livewire::test(UiContentPage::class)->fillForm($this->state('ui'))->call('save')->assertHasNoFormErrors();
        $this->assertSame('proj_count {n} {total}', $this->source('ui', 'projects', 'proj_count'));
        $this->assertSame('nav_about', $this->source('ui', 'nav', 'nav_about'));
        $this->assertSame(count(array_merge(...array_values($this->fields('ui')))), ContentEntry::query()->where('page', 'ui')->count());

        Livewire::test(UiContentPage::class)->assertFormSet(['projects.proj_count' => 'proj_count {n} {total}']);

        Livewire::test(NotFoundContentPage::class)->fillForm($this->state('notfound'))->call('save')->assertHasNoFormErrors();
        $this->assertSame('link_home', $this->source('notfound', 'message', 'link_home'));
        $this->assertSame(6, ContentEntry::query()->where('page', 'notfound')->count());
    }

    public function test_an_nl_value_with_missing_or_extra_placeholders_is_rejected_and_nothing_is_stored(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();

        foreach (['{n} van', '{n} van {total} {x}'] as $bad) {
            $state = $this->state('ui');
            $state['projects']['proj_count'] = $bad;

            Livewire::test(UiContentPage::class)->fillForm($state)->call('save')->assertHasFormErrors(['projects.proj_count']);
            $this->assertSame(0, ContentEntry::query()->count());
        }
    }

    public function test_the_ui_registry_has_140_fields_and_leaves_out_the_four_excluded_keys(): void
    {
        $all = array_merge(...array_values($this->fields('ui')));
        $this->assertCount(140, $all);
        foreach (['example_banner', 'todo_results', 'todo_quote', 'todo_client'] as $key) {
            $this->assertArrayNotHasKey($key, $all);
            foreach (array_keys($this->fields('ui')) as $section) {
                $this->assertNull(ContentSchema::field('ui', $section, $key));
            }
        }
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function tokenCases(): array
    {
        return [
            'literal braces' => ['literal { and }', []],
            'spaced' => ['{ n }', []],
            'double' => ['{{n}}', ['n']],
            'repeated' => ['{n}{n}', ['n']],
            'sorted' => ['{total}{n}', ['n', 'total']],
            'hyphen' => ['{first-name}', []],
            'unicode' => ['{é}', []],
            'digits and underscore' => ['{_x}{123}', ['123', '_x']],
        ];
    }

    /** @param list<string> $expected */
    #[\PHPUnit\Framework\Attributes\DataProvider('tokenCases')]
    public function test_token_boundaries(string $text, array $expected): void
    {
        $this->assertSame($expected, Field::tokens($text));
    }

    public function test_a_missing_nl_uses_the_registered_tokens_for_every_translation_and_a_stored_nl_is_served_as_stored(): void
    {
        ContentEntry::factory()->create(['page' => 'ui', 'section' => 'projects', 'key' => 'proj_count', 'value' => [
            'fr' => '{total} / {n}', 'en' => '{n}', 'de' => '{n}{total}{extra}',
        ]]);
        $get = fn (string $locale) => $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => $locale]);

        $get('fr')->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => '{total} / {n}']]], 'locale' => 'fr']);
        $get('en')->assertExactJson(['data' => [], 'locale' => 'en']);
        $get('de')->assertExactJson(['data' => [], 'locale' => 'de']);

        ContentEntry::query()->delete();
        ContentEntry::factory()->create(['page' => 'ui', 'section' => 'projects', 'key' => 'proj_count', 'value' => ['nl' => 'zonder tokens']]);
        $get('nl')->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => 'zonder tokens']]], 'locale' => 'nl']);
    }

    public function test_ordinary_copy_with_braces_saves_through_the_editor_and_is_served_without_token_filtering(): void
    {
        $this->actingAsRole('super_admin');
        Queue::fake();
        app()->setLocale('nl'); // CLA-823: a new text is stored in the panel locale; this test types Dutch.

        Livewire::test(HomeContentPage::class)
            ->fillForm(array_replace_recursive($this->homeState(), ['hero' => ['kicker' => 'Lamp {type}']]))
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Lamp {type}', $this->source('home', 'hero', 'kicker'));

        $entry = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $entry->setTranslation('value', 'fr', 'Lampe {type}')->setTranslation('value', 'en', 'Lamp')->save();
        $this->approve($entry, ['fr', 'en']);

        $get = fn (string $locale) => $this->getJson('/v1/website/content?page=home', ['Accept-Language' => $locale]);
        $get('nl')->assertJsonPath('data.home.hero.kicker', 'Lamp {type}');
        $get('fr')->assertJsonPath('data.home.hero.kicker', 'Lampe {type}');
        // Tokens differ from nl: ordinary field, so no filtering.
        $get('en')->assertJsonPath('data.home.hero.kicker', 'Lamp');
    }

    public function test_ordinary_copy_with_braces_imports(): void
    {
        Queue::fake();
        $data = json_decode((string) file_get_contents(base_path('Modules/Website/database/data/content/claesen.json')), true, flags: JSON_THROW_ON_ERROR);
        $data['pages']['home']['nl']['hero']['kicker'] = 'Lamp {type}';
        $data['pages']['home']['fr']['hero']['kicker'] = 'Lampe {type}';
        $dir = sys_get_temp_dir().'/wcui-'.bin2hex(random_bytes(4));
        mkdir($dir);

        try {
            file_put_contents($dir.'/content.json', json_encode($data, JSON_UNESCAPED_UNICODE));
            $this->assertSame(0, Artisan::call('website:import-content', ['file' => $dir.'/content.json']), Artisan::output());
        } finally {
            File::deleteDirectory($dir);
        }

        $this->assertSame('Lamp {type}', $this->source('home', 'hero', 'kicker'));
        $entry = ContentEntry::query()->where(['page' => 'home', 'section' => 'hero', 'key' => 'kicker'])->firstOrFail();
        $this->approve($entry, ['fr']);
        $this->getJson('/v1/website/content?page=home', ['Accept-Language' => 'fr'])
            ->assertJsonPath('data.home.hero.kicker', 'Lampe {type}');
    }

    public function test_a_broken_fr_of_a_placeholder_field_is_not_served_even_when_approved(): void
    {
        $entry = ContentEntry::factory()->create(['page' => 'ui', 'section' => 'projects', 'key' => 'proj_count', 'value' => [
            'nl' => '{n} van {total}', 'fr' => '{n} sur',
        ]]);
        $this->approve($entry, ['fr']);

        $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => 'fr'])->assertExactJson(['data' => [], 'locale' => 'fr']);
    }

    /** @param list<string> $locales */
    private function approve(ContentEntry $entry, array $locales): void
    {
        foreach ($locales as $locale) {
            app(TranslationStateService::class)->recordState($entry, 'value', $locale, TranslationState::STATUS_REVIEWED, 'nl');
        }
    }

    /** @return array<string, mixed> a complete valid home form state (one item per repeater) */
    private function homeState(): array
    {
        $state = ['review_translations' => true];
        $sample = fn (Field $f): string => match ($f->kind) {
            FieldKind::Url => 'https://example.com/page',
            FieldKind::Number => '5',
            FieldKind::Enum => $f->options[0],
            default => mb_substr('Tekst '.$f->key, 0, $f->maxLength),
        };
        foreach (ContentSchema::sections('home') as $section) {
            foreach ($section->fields as $field) {
                $state[$section->key][$field->key] = $sample($field);
            }
            foreach ($section->repeaters as $repeater) {
                for ($i = 0; $i < max(1, $repeater->min); $i++) {
                    $state[$section->key][$repeater->key][] = array_map($sample, $repeater->fields);
                }
            }
        }

        return $state;
    }
}
