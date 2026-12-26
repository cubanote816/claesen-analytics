<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\ContentEntry;
use Tests\TestCase;

/**
 * CLA-823 T2 (S3 S5): a CMS text is typed once, in any of the four languages. The engine relocates
 * it to its detected locale (even a one-word kicker) and the public content API treats THAT slot as
 * the source: an unapproved draft in nl is never served in review mode, and placeholders are
 * checked against the real source text.
 */
final class ContentEntrySourceLocaleTest extends TestCase
{
    use RefreshDatabase;

    private function state(ContentEntry $entry, string $locale, string $status, string $source): void
    {
        app(TranslationStateService::class)->recordState($entry, 'value', $locale, $status, $source);
    }

    /** A kicker relocated from nl to fr: fr is the stateless human source, nl a machine draft. */
    private function relocatedKicker(string $mode): ContentEntry
    {
        Queue::fake();
        $entry = ContentEntry::factory()->create([
            'section' => 'hero', 'key' => 'kicker', 'translation_mode' => $mode,
            'value' => ['fr' => 'Bienvenue', 'nl' => 'Welkom'],
        ]);
        $this->state($entry, 'nl', TranslationState::STATUS_MACHINE, 'fr');

        return $entry;
    }

    public function test_a_one_word_text_relocates_to_its_detected_locale(): void
    {
        Queue::fake();
        app()->setLocale('nl');
        $entry = ContentEntry::factory()->create(['section' => 'hero', 'key' => 'kicker', 'value' => ['nl' => 'Bienvenue']]);
        /** @var TranslateModelAttributesJob $job */
        $job = Queue::pushed(TranslateModelAttributesJob::class)->last();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn([
            'detected_locale' => 'fr',
            'detected_confidence' => 'high',
            'translations' => ['fr' => 'Bienvenue', 'en' => 'Welcome', 'de' => 'Willkommen'],
        ]);
        $job->handle($gemini);

        $fresh = $entry->fresh();
        $this->assertSame('Bienvenue', $fresh->getTranslations('value')['fr']);
        $this->assertSame('fr', $fresh->sourceLocale());
        $this->assertSame('Bienvenue', $fresh->sourceText());
        Queue::assertPushed(
            TranslateModelAttributesJob::class,
            fn (TranslateModelAttributesJob $followUp): bool => (fn () => $this->sourceLocale === 'fr')->call($followUp),
        );
    }

    public function test_review_mode_never_serves_an_unapproved_nl_draft_when_the_source_is_another_locale(): void
    {
        $entry = $this->relocatedKicker(ContentEntry::TRANSLATION_MODE_REVIEW);

        $this->getJson('/v1/website/content', ['Accept-Language' => 'nl'])
            ->assertOk()->assertExactJson(['data' => [], 'locale' => 'nl']);
        $this->getJson('/v1/website/content', ['Accept-Language' => 'fr'])
            ->assertOk()->assertExactJson(['data' => ['home' => ['hero' => ['kicker' => 'Bienvenue']]], 'locale' => 'fr']);

        // Approving nl in Translation review serves it.
        $this->state($entry, 'nl', TranslationState::STATUS_REVIEWED, 'fr');
        $this->getJson('/v1/website/content', ['Accept-Language' => 'nl'])
            ->assertOk()->assertExactJson(['data' => ['home' => ['hero' => ['kicker' => 'Welkom']]], 'locale' => 'nl']);
    }

    public function test_auto_mode_still_serves_the_machine_nl_translation(): void
    {
        $this->relocatedKicker(ContentEntry::TRANSLATION_MODE_AUTO);

        $this->getJson('/v1/website/content', ['Accept-Language' => 'nl'])
            ->assertOk()->assertExactJson(['data' => ['home' => ['hero' => ['kicker' => 'Welkom']]], 'locale' => 'nl']);
    }

    public function test_placeholders_are_checked_against_the_real_source_text(): void
    {
        Queue::fake();
        $entry = ContentEntry::factory()->create(['page' => 'ui', 'section' => 'projects', 'key' => 'proj_count', 'value' => [
            'fr' => '{n} sur {total}', 'nl' => '{n} van {x}', 'en' => '{total} of {n}',
        ]]);
        $this->state($entry, 'nl', TranslationState::STATUS_MACHINE, 'fr');
        $this->state($entry, 'en', TranslationState::STATUS_MACHINE, 'fr');

        $get = fn (string $locale) => $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => $locale]);

        $get('fr')->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => '{n} sur {total}']]], 'locale' => 'fr']);
        $get('en')->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => '{total} of {n}']]], 'locale' => 'en']);
        $get('nl')->assertExactJson(['data' => [], 'locale' => 'nl']);
    }

    public function test_the_editor_copy_no_longer_asks_for_dutch(): void
    {
        foreach (['nl', 'fr', 'en', 'de'] as $locale) {
            foreach (['website.content.editor.description', 'website.content.editor.source_note'] as $key) {
                $text = trans($key, [], $locale);
                $this->assertDoesNotMatchRegularExpression('/\bNL\b/', $text, "{$locale}: {$key}");
            }
        }
    }

    /** CLA-850: without a human source text the registered placeholders are the reference. */
    public function test_placeholders_are_checked_against_the_field_when_there_is_no_source_text(): void
    {
        Queue::fake();
        $broken = ContentEntry::factory()->review()->create(['page' => 'ui', 'section' => 'projects', 'key' => 'proj_count', 'value' => ['fr' => '{n} sur {x}']]);
        $this->state($broken, 'fr', TranslationState::STATUS_REVIEWED, 'nl');

        $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => 'fr'])
            ->assertOk()->assertExactJson(['data' => [], 'locale' => 'fr']);

        ContentEntry::withoutAiTranslation(fn () => $broken->forceFill(['value' => ['fr' => '{n} sur {total}']])->save());

        $this->getJson('/v1/website/content?page=ui', ['Accept-Language' => 'fr'])
            ->assertOk()->assertExactJson(['data' => ['ui' => ['projects' => ['proj_count' => '{n} sur {total}']]], 'locale' => 'fr']);
    }
}
