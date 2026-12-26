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
use Modules\Website\Database\Seeders\WebsiteContentSeeder;
use Modules\Website\App\Enums\PublicationStatus;
use Modules\Website\Models\ContentEntry;
use Modules\Website\Models\PublicationState;
use Tests\TestCase;

/** CLA-798 T5 / S1 S6 — website:import-content and the committed home copy. */
final class WebsiteContentImportTest extends TestCase
{
    use RefreshDatabase;

    private const SEED_FILE = 'Modules/Website/database/data/content/claesen.json';

    /** @var list<string> */
    private array $scratch = [];

    protected function tearDown(): void
    {
        foreach ($this->scratch as $dir) {
            File::deleteDirectory($dir);
        }
        parent::tearDown();
    }

    private function seedFile(): string
    {
        return base_path(self::SEED_FILE);
    }

    /** @return array<string, mixed> */
    private function seedData(): array
    {
        return json_decode((string) file_get_contents($this->seedFile()), true, flags: JSON_THROW_ON_ERROR);
    }

    private function writeFile(array $data): string
    {
        $dir = sys_get_temp_dir().'/wci-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $this->scratch[] = $dir;
        file_put_contents($dir.'/content.json', json_encode($data, JSON_UNESCAPED_UNICODE));

        return $dir.'/content.json';
    }

    /** @return array{0: int, 1: string} */
    private function run_(string $file, array $extra = []): array
    {
        $code = Artisan::call('website:import-content', ['file' => $file] + $extra);

        return [$code, Artisan::output()];
    }

    /** @return list<string> */
    private function violations(string $output): array
    {
        return array_values(array_filter(
            array_map('trim', explode("\n", $output)),
            fn (string $line) => str_starts_with($line, 'home.')
        ));
    }

    private function entry(string $section, string $key, int $index = 0): ?ContentEntry
    {
        return ContentEntry::query()->where(['site_id' => Site::claesenId(), 'page' => 'home', 'section' => $section, 'key' => $key, 'item_index' => $index])->first();
    }

    public function test_it_imports_the_committed_copy_as_nl_source_in_review_mode(): void
    {
        Queue::fake();
        [$code, $out] = $this->run_($this->seedFile());

        $this->assertSame(0, $code, $out);
        $this->assertSame(502, ContentEntry::query()->count());
        $this->assertStringContainsString('home: created 187, skipped 0', $out);
        $this->assertStringContainsString('over-ons: created 19, skipped 0', $out);
        $this->assertStringContainsString('kennis: created 19, skipped 0', $out);
        $this->assertStringContainsString('sector-sport: created 22, skipped 0', $out);
        $this->assertStringContainsString('sector-stadions: created 20, skipped 0', $out);
        $this->assertStringContainsString('sector-industrie: created 18, skipped 0', $out);
        $this->assertStringContainsString('sector-publiek: created 18, skipped 0', $out);
        $this->assertStringContainsString('sectoren: created 25, skipped 0', $out);
        $this->assertStringContainsString('privacy: created 28, skipped 0', $out);
        $this->assertStringContainsString('ui: created 140, skipped 0', $out);
        $this->assertStringContainsString('notfound: created 6, skipped 0', $out);
        $this->assertStringContainsString('Total: created 502, skipped 0', $out);

        // CLA-798 T6a: the no-subcontractors band and the contact labels come with the export.
        $this->assertSame('0', $this->entry('method', 'no_sub_figure')?->getTranslation('value', 'nl', false));
        $this->assertSame('onderaannemers', $this->entry('method', 'no_sub_label')?->getTranslation('value', 'nl', false));
        $this->assertSame('Téléphone', $this->entry('contact', 'phone_label')?->getTranslation('value', 'fr', false));

        $data = $this->seedData()['pages']['home'];
        $lead = $this->entry('hero', 'title_lead', 0);
        $this->assertSame($data['nl']['hero']['title_lead'], $lead->getTranslation('value', 'nl'));
        $this->assertSame(ContentEntry::TRANSLATION_MODE_REVIEW, $lead->translation_mode);
        $this->assertSame(Site::claesenId(), $lead->site_id);

        foreach ($data['nl']['faq']['questions'] as $i => $item) {
            $this->assertSame($item['question'], $this->entry('faq', 'questions.question', $i + 1)->getTranslation('value', 'nl'));
        }
        $this->assertNull($this->entry('faq', 'questions.question', count($data['nl']['faq']['questions']) + 1));
    }

    public function test_translations_are_stored_and_pending_review_not_served_until_approved(): void
    {
        Queue::fake();
        $this->run_($this->seedFile());
        $data = $this->seedData()['pages']['home'];

        $lead = $this->entry('hero', 'title_lead');
        $this->assertSame($data['fr']['hero']['title_lead'], $lead->getTranslation('value', 'fr'));
        $this->assertSame($data['de']['hero']['title_lead'], $lead->getTranslation('value', 'de'));

        foreach (['fr', 'en', 'de'] as $locale) {
            $state = app(TranslationStateService::class)->stateFor($lead, 'value', $locale);
            $this->assertSame(TranslationState::STATUS_MACHINE, $state->status);
            $this->assertSame('nl', $state->source_locale);
        }
        // Not translatable: no state, nothing but nl stored.
        $credit = $this->entry('hero', 'credit_name');
        $this->assertSame(['nl' => $data['nl']['hero']['credit_name']], $credit->getTranslations('value'));
        $this->assertSame(0, TranslationState::query()->where('translatable_id', $credit->getKey())->count());

        // S6: pending FR is not served at all (no NL in its place): the website keeps its local copy.
        $this->getJson('/v1/website/content', ['Accept-Language' => 'fr'])->assertOk()
            ->assertJsonMissingPath('data.home.hero.title_lead');

        app(TranslationStateService::class)->recordState($lead, 'value', 'fr', TranslationState::STATUS_REVIEWED, 'nl');

        $this->getJson('/v1/website/content', ['Accept-Language' => 'fr'])->assertOk()
            ->assertJsonPath('data.home.hero.title_lead', $data['fr']['hero']['title_lead']);
    }

    public function test_it_is_idempotent_and_never_overwrites_a_human_edit(): void
    {
        Queue::fake();
        $this->run_($this->seedFile());
        $this->entry('hero', 'title_lead')->update(['value' => ['nl' => 'Aangepast door een mens']]);
        $this->entry('hero', 'title_accent')->delete();

        [$code, $out] = $this->run_($this->seedFile());

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Total: created 1, skipped 501', $out);
        $this->assertSame(502, ContentEntry::query()->count());
        $this->assertSame('Aangepast door een mens', $this->entry('hero', 'title_lead')->getTranslation('value', 'nl'));
        $this->assertSame(1, TranslationState::query()->where('translatable_id', $this->entry('hero', 'title_lead')->getKey())->where('locale', 'fr')->count());

        [, $again] = $this->run_($this->seedFile());
        $this->assertStringContainsString('Total: created 0, skipped 502', $again);
    }

    public function test_an_invalid_file_reports_each_violation_and_writes_nothing(): void
    {
        $data = $this->seedData();
        $home = &$data['pages']['home'];
        $home['nl']['hero']['kicker'] = str_repeat('a', 81);
        $home['nl']['hero']['title_lead'] = '<b>Licht</b>';
        $home['nl']['hero']['bogus'] = 'x';
        $home['fr']['hero']['credit_name'] = 'Arena';
        unset($home['nl']['hero']['sub']);
        $home['nl']['faq']['questions'] = array_fill(0, 21, ['question' => 'Q?', 'answer' => 'A.']);
        unset($home);

        [$code, $out] = $this->run_($this->writeFile($data));

        $this->assertNotSame(0, $code);
        $this->assertEqualsCanonicalizing([
            'home.hero.kicker: exceeds the maximum length of 80',
            'home.hero.title_lead: must not contain < or >',
            'home.hero.bogus: unknown field',
            'home.hero.credit_name: not translatable, only allowed in nl',
            'home.hero.sub: required nl value is missing',
            'home.faq.questions[21]: more than 20 items',
        ], $this->violations($out));
        $this->assertSame(0, ContentEntry::query()->count());
    }

    public function test_unknown_page_section_and_repeater_are_violations(): void
    {
        $data = $this->seedData();
        $data['pages']['nope'] = ['nl' => ['x' => ['y' => 'z']]];
        $data['pages']['home']['nl']['ghost'] = ['title' => 'x'];
        $data['pages']['home']['nl']['faq']['phantoms'] = [['a' => 'b']];

        [$code, $out] = $this->run_($this->writeFile($data));

        $this->assertNotSame(0, $code);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $out)), fn ($l) => str_contains($l, ': unknown ')));
        $this->assertEqualsCanonicalizing([
            'nope: unknown page',
            'home.ghost: unknown section',
            'home.faq.phantoms: unknown repeater',
        ], $lines);
        $this->assertSame(0, ContentEntry::query()->count());
    }

    public function test_a_file_for_another_site_is_refused(): void
    {
        $data = $this->seedData();
        $data['site'] = 'electro-bertels';

        [$code, $out] = $this->run_($this->writeFile($data));

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('does not match --site', $out);
        $this->assertSame(0, ContentEntry::query()->count());
    }

    public function test_dry_run_prints_the_summary_and_writes_nothing(): void
    {
        [$code, $out] = $this->run_($this->seedFile(), ['--dry-run' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Total: created 502, skipped 0', $out);
        $this->assertStringContainsString('Dry run', $out);
        $this->assertSame(0, ContentEntry::query()->count());
        $this->assertSame(0, TranslationState::query()->count());
    }

    public function test_import_queues_no_ai_translation_and_marks_the_site_pending(): void
    {
        config(['static_site.enabled' => true]);
        Queue::fake();
        $this->assertNull(PublicationState::current(Site::claesenId())->pending_since);

        $this->run_($this->seedFile());

        Queue::assertNotPushed(TranslateModelAttributesJob::class);
        $state = PublicationState::current(Site::claesenId())->fresh();
        $this->assertSame(PublicationStatus::PENDING, $state->status);
        $this->assertNotNull($state->pending_since);

        // The suppression is scoped: a normal save still queues the translation again.
        $this->entry('hero', 'title_lead')->update(['value' => ['nl' => 'x']]);
        Queue::assertPushed(TranslateModelAttributesJob::class);
    }

    public function test_the_seeder_imports_for_claesen_and_is_a_no_op_without_the_site(): void
    {
        Queue::fake();
        $this->seed(WebsiteContentSeeder::class);
        $this->assertSame(502, ContentEntry::query()->count());

        ContentEntry::query()->delete();
        Site::query()->where('key', Site::CLAESEN_KEY)->update(['key' => 'renamed']);
        $this->seed(WebsiteContentSeeder::class);
        $this->assertSame(0, ContentEntry::query()->count());
    }
}
