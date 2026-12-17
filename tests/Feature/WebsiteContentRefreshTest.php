<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Models\Site;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Models\ContentEntry;
use Modules\Website\Models\PublicationState;
use Tests\TestCase;

/**
 * CLA-854 T3 / S3 S4 — website:import-content --refresh: only rows whose stored NL still equals the
 * previous export are overwritten; people's edits are listed and left alone; nothing is deleted.
 * The fixture is the `notfound` page (6 required rows) as the "previous" export; the "new" export
 * differs per case.
 */
final class WebsiteContentRefreshTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/wcr-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        Queue::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @return array<string, mixed> the previous export: the `notfound` page of the committed copy */
    private function previous(): array
    {
        $all = json_decode((string) file_get_contents(base_path('Modules/Website/database/data/content/claesen.json')), true, flags: JSON_THROW_ON_ERROR);
        $all['pages'] = ['notfound' => $all['pages']['notfound']];

        return $all;
    }

    /** The new export: the previous one with these NL/FR changes. */
    private function next(): array
    {
        $new = $this->previous();
        $new['pages']['notfound']['nl']['head']['meta_title'] = 'Nieuwe meta titel';
        $new['pages']['notfound']['fr']['head']['meta_title'] = 'Nouveau titre meta';
        $new['pages']['notfound']['en']['head']['meta_title'] = 'New meta title';
        $new['pages']['notfound']['de']['head']['meta_title'] = 'Neuer Metatitel';
        $new['pages']['notfound']['nl']['head']['meta_description'] = 'Nieuwe omschrijving';
        $new['pages']['notfound']['nl']['message']['text'] = 'Nieuwe tekst';
        $new['pages']['notfound']['fr']['message']['text'] = 'Nouveau texte';
        $new['pages']['notfound']['en']['message']['text'] = 'New text';
        $new['pages']['notfound']['de']['message']['text'] = 'Neuer Text';

        return $new;
    }

    private function write(string $name, mixed $data): string
    {
        $path = $this->dir.'/'.$name;
        file_put_contents($path, is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE));

        return $path;
    }

    /** @return array{0: int, 1: string} */
    private function importer(string $file, array $extra = []): array
    {
        $code = Artisan::call('website:import-content', ['file' => $file] + $extra);

        return [$code, Artisan::output()];
    }

    private function row(string $page, string $section, string $key, int $index = 0): ?ContentEntry
    {
        return ContentEntry::query()->where(['site_id' => Site::claesenId(), 'page' => $page, 'section' => $section, 'key' => $key, 'item_index' => $index])->first();
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            ContentEntry::query()->orderBy('id')->get(['page', 'section', 'key', 'item_index', 'value', 'translation_mode'])->toArray(),
            TranslationState::query()->orderBy('id')->get(['translatable_id', 'locale', 'status', 'source_locale', 'source_hash'])->toArray(),
        ];
    }

    /**
     * DB = the previous export, then: meta_description edited by a person, link_projects deleted,
     * one row outside the export, and the refreshable rows' translations approved.
     */
    private function seedProduction(): void
    {
        $this->importer($this->write('claesen.previous.json', $this->previous()));
        $this->row('notfound', 'head', 'meta_description')->update(['value' => ['nl' => 'Door een mens aangepast', 'fr' => 'Édité', 'en' => 'Edited', 'de' => 'Bearbeitet']]);
        $this->row('notfound', 'message', 'link_projects')->delete();
        ContentEntry::factory()->create(['page' => 'home', 'section' => 'hero', 'key' => 'title_lead', 'value' => ['nl' => 'Alleen in de database']]);
        foreach (['fr', 'en', 'de'] as $locale) {
            foreach ([['head', 'meta_title'], ['message', 'text']] as [$section, $key]) {
                app(TranslationStateService::class)->recordState($this->row('notfound', $section, $key), 'value', $locale, TranslationState::STATUS_REVIEWED, 'nl');
            }
        }
        Queue::fake(); // forget what the setup queued
    }

    private function refresh(array $extra = []): array
    {
        return $this->importer($this->write('claesen.json', $this->next()), ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json'] + $extra);
    }

    public function test_refresh_reports_exact_counts_and_lists_the_edited_address(): void
    {
        $this->seedProduction();

        [$code, $out] = $this->refresh();

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Refresh: unchanged 2, refreshed 2, translations_refreshed 0, edited 1, created 1, not_in_export 1', $out);
        $this->assertStringContainsString('notfound.head.meta_description', $out);
        $this->assertStringNotContainsString('notfound.head.meta_title', $out);
    }

    public function test_a_row_still_equal_to_the_previous_export_is_overwritten_in_every_locale_and_goes_back_to_review(): void
    {
        $this->seedProduction();

        $this->refresh();

        $title = $this->row('notfound', 'head', 'meta_title');
        $this->assertEquals(['nl' => 'Nieuwe meta titel', 'fr' => 'Nouveau titre meta', 'en' => 'New meta title', 'de' => 'Neuer Metatitel'], $title->getTranslations('value'));
        $text = $this->row('notfound', 'message', 'text');
        $this->assertEquals(['nl' => 'Nieuwe tekst', 'fr' => 'Nouveau texte', 'en' => 'New text', 'de' => 'Neuer Text'], $text->getTranslations('value'));

        foreach ([$title, $text] as $row) {
            foreach (['fr', 'en', 'de'] as $locale) {
                $state = app(TranslationStateService::class)->stateFor($row, 'value', $locale);
                $this->assertSame(TranslationState::STATUS_MACHINE, $state->status, $locale);
                $this->assertSame('nl', $state->source_locale);
                $this->assertSame(hash('sha256', $row->getTranslation('value', 'nl')), $state->source_hash);
            }
        }
    }

    public function test_an_edited_row_is_left_untouched_with_its_translations_and_states(): void
    {
        $this->seedProduction();
        $edited = $this->row('notfound', 'head', 'meta_description');
        $before = [$edited->getTranslations('value'), $edited->translationStates()->map->only(['status', 'source_hash'])->all()];

        $this->refresh();

        $edited = $this->row('notfound', 'head', 'meta_description');
        $this->assertEquals(['nl' => 'Door een mens aangepast', 'fr' => 'Édité', 'en' => 'Edited', 'de' => 'Bearbeitet'], $edited->getTranslations('value'));
        $this->assertSame($before, [$edited->getTranslations('value'), $edited->translationStates()->map->only(['status', 'source_hash'])->all()]);
    }

    public function test_unchanged_rows_missing_rows_and_rows_outside_the_export(): void
    {
        $this->seedProduction();
        $unchanged = $this->row('notfound', 'head', 'title');
        $stamp = $unchanged->updated_at;

        $this->refresh();

        $this->assertSame($stamp->toIso8601String(), $this->row('notfound', 'head', 'title')->updated_at->toIso8601String());
        $this->assertSame('Projecten', $this->row('notfound', 'message', 'link_projects')->getTranslation('value', 'nl'));
        $this->assertSame(TranslationState::STATUS_MACHINE, app(TranslationStateService::class)->stateFor($this->row('notfound', 'message', 'link_projects'), 'value', 'fr')->status);
        $this->assertSame('Alleen in de database', $this->row('home', 'hero', 'title_lead')->getTranslation('value', 'nl'));
        $this->assertSame(7, ContentEntry::query()->count()); // 6 notfound + 1 outside the export, nothing deleted
    }

    public function test_dry_run_prints_the_same_summary_and_writes_nothing(): void
    {
        $this->seedProduction();
        $before = $this->snapshot();
        [, $real] = $this->refresh(['--dry-run' => true]);

        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('Refresh: unchanged 2, refreshed 2, translations_refreshed 0, edited 1, created 1, not_in_export 1', $real);
        $this->assertStringContainsString('notfound.head.meta_description', $real);
        $this->assertStringContainsString('Dry run: nothing was written.', $real);
    }

    public function test_an_invalid_new_file_writes_nothing_and_fails(): void
    {
        $this->seedProduction();
        $before = $this->snapshot();
        $bad = $this->next();
        $bad['pages']['notfound']['nl']['head']['meta_title'] = '<b>x</b>';

        [$code, $out] = $this->importer($this->write('claesen.json', $bad), ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('notfound.head.meta_title: must not contain < or >', $out);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_unreadable_or_foreign_previous_file_writes_nothing_and_fails(): void
    {
        $this->seedProduction();
        $before = $this->snapshot();
        $new = $this->write('claesen.json', $this->next());

        [$missing, $out1] = $this->importer($new, ['--refresh' => true, '--previous' => $this->dir.'/nope.json']);
        $this->assertNotSame(0, $missing);
        $this->assertStringContainsString('Cannot read a content export from', $out1);

        $foreign = $this->previous();
        $foreign['site'] = 'electro-bertels';
        [$other, $out2] = $this->importer($new, ['--refresh' => true, '--previous' => $this->write('other.json', $foreign)]);
        $this->assertNotSame(0, $other);
        $this->assertStringContainsString('does not match --site', $out2);

        [$broken] = $this->importer($new, ['--refresh' => true, '--previous' => $this->write('broken.json', '{not json')]);
        $this->assertNotSame(0, $broken);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_the_previous_export_defaults_to_claesen_previous_json_next_to_the_file(): void
    {
        $this->seedProduction();

        [$code, $out] = $this->importer($this->write('claesen.json', $this->next()), ['--refresh' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('refreshed 2', $out);
    }

    public function test_refresh_queues_no_ai_translation_and_marks_the_site_pending_only_when_something_was_written(): void
    {
        config(['static_site.enabled' => true]);
        $this->seedProduction();
        PublicationState::current(Site::claesenId())->update(['status' => PublicationStatus::IDLE, 'pending_since' => null]);

        $this->refresh(['--dry-run' => true]);
        $this->assertNull(PublicationState::current(Site::claesenId())->fresh()->pending_since);

        $this->refresh();
        Queue::assertNotPushed(TranslateModelAttributesJob::class);
        $this->assertSame(PublicationStatus::PENDING, PublicationState::current(Site::claesenId())->fresh()->status);

        PublicationState::current(Site::claesenId())->update(['status' => PublicationStatus::IDLE, 'pending_since' => null]);
        [, $out] = $this->refresh(); // nothing left to refresh: only unchanged/edited rows
        $this->assertStringContainsString('refreshed 0', $out);
        $this->assertNull(PublicationState::current(Site::claesenId())->fresh()->pending_since);
    }

    public function test_without_refresh_an_existing_row_is_still_skipped_and_no_previous_file_is_needed(): void
    {
        $this->seedProduction();
        $before = $this->snapshot();

        [$code, $out] = $this->importer($this->write('claesen.json', $this->next()));

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('notfound: created 1, skipped 5', $out);
        $this->assertStringContainsString('Total: created 1, skipped 5 (existing)', $out);
        $this->assertStringNotContainsString('Refresh:', $out);
        $this->assertSame('Pagina niet gevonden · Claesen Verlichting', $this->row('notfound', 'head', 'meta_title')->getTranslation('value', 'nl'));
        $this->assertSame(count($before[0]) + 1, ContentEntry::query()->count());
    }

    public function test_the_committed_previous_and_new_exports_are_both_readable_by_refresh(): void
    {
        $dir = base_path('Modules/Website/database/data/content');

        [$code, $out] = $this->importer($dir.'/claesen.json', ['--refresh' => true, '--dry-run' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Refresh: unchanged 0, refreshed 0, translations_refreshed 0, edited 0, created 502, not_in_export 0', $out);
    }

    public function test_previous_without_refresh_fails_and_writes_nothing(): void
    {
        $this->seedProduction();
        $before = $this->snapshot();

        [$code, $out] = $this->importer($this->write('claesen.json', $this->next()), ['--previous' => $this->dir.'/claesen.previous.json']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('--previous only makes sense with --refresh', $out);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_refreshed_row_is_review_mode_so_its_machine_drafts_are_not_served_until_approved(): void
    {
        $this->seedProduction();
        $this->row('notfound', 'head', 'meta_title')->update(['translation_mode' => ContentEntry::TRANSLATION_MODE_AUTO]);
        $this->row('notfound', 'message', 'text')->update(['translation_mode' => ContentEntry::TRANSLATION_MODE_AUTO]);

        $this->refresh();

        $this->assertSame(ContentEntry::TRANSLATION_MODE_REVIEW, $this->row('notfound', 'message', 'text')->translation_mode);
        $served = $this->getJson('/v1/website/content?page=notfound', ['Accept-Language' => 'fr'])->assertOk()->json('data.notfound');
        $this->assertArrayNotHasKey('text', $served['message'] ?? []);
        $this->assertArrayNotHasKey('meta_title', $served['head'] ?? []);

        foreach (['fr'] as $locale) {
            app(TranslationStateService::class)->recordState($this->row('notfound', 'message', 'text'), 'value', $locale, TranslationState::STATUS_REVIEWED, 'nl');
        }
        $served = $this->getJson('/v1/website/content?page=notfound', ['Accept-Language' => 'fr'])->json('data.notfound');
        $this->assertSame('Nouveau texte', $served['message']['text']);
    }

    public function test_overwrite_replaces_the_translations_and_their_states(): void
    {
        $this->seedProduction();
        $text = $this->row('notfound', 'message', 'text');
        app(TranslationStateService::class)->recordState($text, 'value', 'nl', TranslationState::STATUS_STALE, 'de');
        $new = $this->next();
        unset($new['pages']['notfound']['de']['message']['text']);

        $this->importer($this->write('claesen.json', $new), ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json']);

        $text = $this->row('notfound', 'message', 'text');
        $this->assertEquals(['nl' => 'Nieuwe tekst', 'fr' => 'Nouveau texte', 'en' => 'New text'], $text->getTranslations('value'));
        $states = TranslationState::query()->where(['translatable_type' => $text->getMorphClass(), 'translatable_id' => $text->getKey()])->orderBy('locale')->get();
        $this->assertSame(['en', 'fr'], $states->pluck('locale')->all());
        $this->assertSame([TranslationState::STATUS_MACHINE, TranslationState::STATUS_MACHINE], $states->pluck('status')->all());
        $this->assertSame(['nl', 'nl'], $states->pluck('source_locale')->all());
    }

    public function test_a_row_whose_address_is_absent_from_the_previous_export_is_edited_even_with_an_empty_nl(): void
    {
        $this->seedProduction();
        $previous = $this->previous();
        unset($previous['pages']['notfound']['nl']['message']['text'], $previous['pages']['notfound']['fr']['message']['text'], $previous['pages']['notfound']['en']['message']['text'], $previous['pages']['notfound']['de']['message']['text']);
        $this->row('notfound', 'message', 'text')->update(['value' => ['nl' => '']]);
        $before = $this->row('notfound', 'message', 'text')->getTranslations('value');

        [, $out] = $this->importer($this->write('claesen.json', $this->next()), ['--refresh' => true, '--previous' => $this->write('prev2.json', $previous)]);

        $this->assertStringContainsString('edited 2', $out);
        $this->assertStringContainsString('notfound.message.text', $out);
        $this->assertSame($before, $this->row('notfound', 'message', 'text')->getTranslations('value'));
    }

    public function test_translation_only_improvements_update_unapproved_untouched_locales_only(): void
    {
        $this->seedProduction();
        $home = $this->row('notfound', 'message', 'link_home');
        $states = app(TranslationStateService::class);
        $states->recordState($home, 'value', 'en', TranslationState::STATUS_REVIEWED, 'nl');
        $home->update(['value' => ['nl' => 'Homepage', 'fr' => 'Accueil', 'en' => 'Homepage', 'de' => 'Von Hand']]);
        $new = $this->next();
        $new['pages']['notfound']['fr']['message']['link_home'] = 'Page d’accueil';
        $new['pages']['notfound']['en']['message']['link_home'] = 'Home page';
        $new['pages']['notfound']['de']['message']['link_home'] = 'Startseite neu';

        [, $out] = $this->importer($this->write('claesen.json', $new), ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json']);

        $this->assertStringContainsString('translations_refreshed 1', $out);
        $home = $this->row('notfound', 'message', 'link_home');
        $this->assertEquals(['nl' => 'Homepage', 'fr' => 'Page d’accueil', 'en' => 'Homepage', 'de' => 'Von Hand'], $home->getTranslations('value'));
        $this->assertSame(TranslationState::STATUS_MACHINE, $states->stateFor($home, 'value', 'fr')->status);
        $this->assertSame(TranslationState::STATUS_REVIEWED, $states->stateFor($home, 'value', 'en')->status);
        $this->assertSame(ContentEntry::TRANSLATION_MODE_REVIEW, $home->translation_mode);
    }

    /** The production seed: every row of the (pre-schema) previous export, as the old importer stored it. */
    private function seedFromPreviousExport(string $file): void
    {
        $found = [];
        foreach (json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)['pages'] as $page => $locales) {
            foreach ($locales as $locale => $sections) {
                foreach ($sections as $section => $fields) {
                    foreach ($fields as $name => $value) {
                        if (is_array($value)) {
                            foreach (array_values($value) as $i => $item) {
                                foreach ($item as $field => $text) {
                                    $found["{$page}|{$section}|{$name}.{$field}|".($i + 1)][$locale] = $text;
                                }
                            }
                        } else {
                            $found["{$page}|{$section}|{$name}|0"][$locale] = $value;
                        }
                    }
                }
            }
        }
        foreach ($found as $address => $values) {
            [$page, $section, $key, $item] = explode('|', $address);
            $entry = ContentEntry::query()->create([
                'site_id' => Site::claesenId(), 'page' => $page, 'section' => $section, 'key' => $key, 'item_index' => $item,
                'value' => $values, 'translation_mode' => ContentEntry::TRANSLATION_MODE_REVIEW,
            ]);
            foreach (array_diff(array_keys($values), ['nl']) as $locale) {
                app(TranslationStateService::class)->recordState($entry, 'value', $locale, TranslationState::STATUS_MACHINE, 'nl', hash('sha256', $values['nl']));
            }
        }
        Queue::fake();
    }

    public function test_the_committed_exports_refresh_a_production_like_database_with_the_expected_counts(): void
    {
        $dir = base_path('Modules/Website/database/data/content');
        $this->seedFromPreviousExport($dir.'/claesen.previous.json');

        [$code, $out] = $this->importer($dir.'/claesen.json', ['--refresh' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Refresh: unchanged 407, refreshed 74, translations_refreshed 1, edited 0, created 21, not_in_export 15', $out);
    }

    public function test_translation_only_refresh_never_overwrites_stateless_or_needs_review_locales(): void
    {
        $this->seedProduction();
        $home = $this->row('notfound', 'message', 'link_home');
        $states = app(TranslationStateService::class);
        TranslationState::query()->where(['translatable_id' => $home->getKey(), 'locale' => 'fr'])->delete();
        $states->recordState($home, 'value', 'en', TranslationState::STATUS_NEEDS_REVIEW, 'nl');
        $new = $this->next();
        foreach (['fr' => 'Page d’accueil', 'en' => 'Home page', 'de' => 'Startseite neu'] as $locale => $text) {
            $new['pages']['notfound'][$locale]['message']['link_home'] = $text;
        }

        [, $out] = $this->importer($this->write('claesen.json', $new), ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json']);

        $this->assertStringContainsString('translations_refreshed 1', $out);
        $home = $this->row('notfound', 'message', 'link_home');
        $this->assertEquals(['nl' => 'Homepage', 'fr' => 'Accueil', 'en' => 'Homepage', 'de' => 'Startseite neu'], $home->getTranslations('value'));
        $this->assertNull($states->stateFor($home, 'value', 'fr'));
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $states->stateFor($home, 'value', 'en')->status);
        $this->assertSame(TranslationState::STATUS_MACHINE, $states->stateFor($home, 'value', 'de')->status);
    }

    public function test_translation_only_refresh_respects_dry_run_and_switches_auto_row_to_review(): void
    {
        $this->seedProduction();
        $this->row('notfound', 'message', 'link_home')->update(['translation_mode' => ContentEntry::TRANSLATION_MODE_AUTO]);
        $new = $this->next();
        $new['pages']['notfound']['fr']['message']['link_home'] = 'Page d’accueil';
        $file = $this->write('claesen.json', $new);
        $options = ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json'];
        $before = $this->snapshot();

        [, $dry] = $this->importer($file, $options + ['--dry-run' => true]);

        $this->assertStringContainsString('translations_refreshed 1', $dry);
        $this->assertSame($before, $this->snapshot());

        $this->importer($file, $options);

        $home = $this->row('notfound', 'message', 'link_home');
        $this->assertSame(ContentEntry::TRANSLATION_MODE_REVIEW, $home->translation_mode);
        $this->assertSame('Page d’accueil', $home->getTranslation('value', 'fr'));
    }

    public function test_refresh_leaves_other_sites_untouched_and_uncounted(): void
    {
        $this->seedProduction();
        $other = ContentEntry::factory()->create([
            'site_id' => Site::factory()->create()->id, 'page' => 'notfound', 'section' => 'head', 'key' => 'meta_title',
            'value' => ['nl' => 'Pagina niet gevonden · Claesen Verlichting', 'fr' => 'Autre'],
        ]);
        $before = $other->fresh()->getTranslations('value');

        [, $out] = $this->refresh();

        $this->assertStringContainsString('Refresh: unchanged 2, refreshed 2, translations_refreshed 0, edited 1, created 1, not_in_export 1', $out);
        $this->assertEquals($before, $other->fresh()->getTranslations('value'));
    }

    public function test_an_empty_previous_option_without_refresh_fails_and_writes_nothing(): void
    {
        $this->seedProduction();
        $before = $this->snapshot();

        [$code, $out] = $this->importer($this->write('claesen.json', $this->next()), ['--previous' => '']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('--previous only makes sense with --refresh', $out);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_optional_field_exported_without_nl_is_left_alone(): void
    {
        $dir = base_path('Modules/Website/database/data/content');
        $new = json_decode((string) file_get_contents($dir.'/claesen.json'), true, flags: JSON_THROW_ON_ERROR);
        $new['pages']['home']['fr']['hero']['kicker'] = 'Seulement en français';
        $row = ContentEntry::factory()->create(['page' => 'home', 'section' => 'hero', 'key' => 'kicker', 'value' => ['nl' => 'Bestaand']]);

        [$code, $out] = $this->importer($this->write('claesen.json', $new), ['--refresh' => true, '--dry-run' => true, '--previous' => $dir.'/claesen.previous.json']);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Refresh: unchanged 1,', $out);
        $this->assertEquals(['nl' => 'Bestaand'], $row->fresh()->getTranslations('value'));
    }

    public function test_the_default_previous_file_is_derived_from_the_import_file_name(): void
    {
        $this->seedProduction();
        $other = $this->previous();
        $other['pages']['notfound']['nl']['head']['meta_title'] = 'Anders';
        $this->write('other.previous.json', $other); // differs from claesen.previous.json (written by seedProduction)
        $before = $this->snapshot();

        [$code, $out] = $this->importer($this->write('other.json', $this->next()), ['--refresh' => true, '--dry-run' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('refreshed 1, translations_refreshed 0, edited 2', $out);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_optional_field_without_nl_does_not_refresh_or_crash_without_dry_run(): void
    {
        $dir = base_path('Modules/Website/database/data/content');
        $previous = json_decode((string) file_get_contents($dir.'/claesen.previous.json'), true, flags: JSON_THROW_ON_ERROR);
        $previous['pages']['home']['fr']['hero']['kicker'] = 'Ancien';
        $new = json_decode((string) file_get_contents($dir.'/claesen.json'), true, flags: JSON_THROW_ON_ERROR);
        $new['pages']['home']['fr']['hero']['kicker'] = 'Nouveau';
        $row = ContentEntry::factory()->create(['page' => 'home', 'section' => 'hero', 'key' => 'kicker', 'value' => ['nl' => 'Bestaand', 'fr' => 'Ancien']]);
        app(TranslationStateService::class)->recordState($row, 'value', 'fr', TranslationState::STATUS_MACHINE, 'nl');

        [$code, $out] = $this->importer($this->write('claesen.json', $new), ['--refresh' => true, '--previous' => $this->write('prev.json', $previous)]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('translations_refreshed 0', $out);
        $this->assertEquals(['nl' => 'Bestaand', 'fr' => 'Ancien'], $row->fresh()->getTranslations('value'));
    }

    public function test_missing_optional_field_without_nl_does_not_crash_on_create(): void
    {
        $dir = base_path('Modules/Website/database/data/content');
        $new = json_decode((string) file_get_contents($dir.'/claesen.json'), true, flags: JSON_THROW_ON_ERROR);
        $new['pages']['home']['fr']['hero']['kicker'] = 'Seulement en français';

        [$code, $out] = $this->importer($this->write('claesen.json', $new));

        $this->assertSame(0, $code, $out);
        $row = $this->row('home', 'hero', 'kicker');
        $this->assertEquals(['fr' => 'Seulement en français'], $row->getTranslations('value'));
        $this->assertSame(TranslationState::STATUS_MACHINE, app(TranslationStateService::class)->stateFor($row, 'value', 'fr')->status);
    }

    public function test_translation_only_refresh_updates_stale_missing_and_failed_states_and_skips_published(): void
    {
        $this->seedProduction();
        $states = app(TranslationStateService::class);
        $home = $this->row('notfound', 'message', 'link_home');
        $states->recordState($home, 'value', 'fr', TranslationState::STATUS_STALE, 'nl');
        $states->recordState($home, 'value', 'en', TranslationState::STATUS_MISSING, 'nl');
        $states->recordState($home, 'value', 'de', TranslationState::STATUS_FAILED, 'nl');
        $projects = ContentEntry::factory()->create(['page' => 'notfound', 'section' => 'message', 'key' => 'link_projects', 'value' => ['nl' => 'Projecten', 'fr' => 'Projets']]);
        $states->recordState($projects, 'value', 'fr', TranslationState::STATUS_PUBLISHED, 'nl');
        $new = $this->next();
        foreach (['fr' => 'Neuf', 'en' => 'New', 'de' => 'Neu'] as $locale => $text) {
            $new['pages']['notfound'][$locale]['message']['link_home'] = $text;
        }
        $new['pages']['notfound']['fr']['message']['link_projects'] = 'Projets neufs';

        [, $out] = $this->importer($this->write('claesen.json', $new), ['--refresh' => true, '--previous' => $this->dir.'/claesen.previous.json']);

        $this->assertStringContainsString('translations_refreshed 3', $out);
        $home = $this->row('notfound', 'message', 'link_home');
        $this->assertEquals(['nl' => 'Homepage', 'fr' => 'Neuf', 'en' => 'New', 'de' => 'Neu'], $home->getTranslations('value'));
        foreach (['fr', 'en', 'de'] as $locale) {
            $this->assertSame(TranslationState::STATUS_MACHINE, $states->stateFor($home, 'value', $locale)->status, $locale);
        }
        $this->assertSame('Projets', $projects->fresh()->getTranslation('value', 'fr'));
        $this->assertSame(TranslationState::STATUS_PUBLISHED, $states->stateFor($projects, 'value', 'fr')->status);
    }
}
