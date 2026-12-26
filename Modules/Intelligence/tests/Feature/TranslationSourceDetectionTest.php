<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\TranslationStateService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-780 phase 3 (S1): the user writes in another language than the panel locale.
 *
 * A detection is reliable only when Gemini reports confidence `high` AND the source text has at
 * least 4 words AND it names another supported locale. Then the original text moves to the
 * detected locale's slot (it becomes the source), the panel-locale slot is marked stale and a
 * follow-up job (source = detected locale) translates it: the "second call only on relocation".
 * The first call keeps its frozen shape. If the detected slot already holds a value that is not
 * up for retranslation (e.g. a human-approved one, now needs_review), nothing moves and the
 * panel-locale slot goes to needs_review for a human to decide.
 */
final class TranslationSourceDetectionTest extends TestCase
{
    use RefreshDatabase;

    private const DUTCH = 'Grasveld met natuurlijke drainage en verlichting';

    private function makeType(array $translations): TerrainType
    {
        $id = DB::table('fo_terrain_types')->insertGetId([
            'type' => json_encode($translations),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return TerrainType::find($id);
    }

    /** @return array<string, string> */
    private function raw(TerrainType $model): array
    {
        return json_decode((string) DB::table('fo_terrain_types')->where('id', $model->id)->value('type'), true);
    }

    private function state(TerrainType $model, string $locale): ?TranslationState
    {
        return TranslationState::query()
            ->where('translatable_type', $model->getMorphClass())
            ->where('translatable_id', $model->id)
            ->where('attribute', 'type')
            ->where('locale', $locale)
            ->first();
    }

    /** An editor-save job (the only kind that may relocate), unless $relocate is false. */
    private function job(TerrainType $model, string $sourceLocale, bool $relocate = true): TranslateModelAttributesJob
    {
        return new TranslateModelAttributesJob(TerrainType::class, $model->id, ['type'], $sourceLocale, $relocate);
    }

    private static function jobProperty(TranslateModelAttributesJob $job, string $name): mixed
    {
        return (new \ReflectionProperty($job, $name))->getValue($job);
    }

    /** @param  array<string, string>  $translations */
    private function gemini(array $expectedLocales, array $translations, ?string $confidence, string $detected = 'nl', ?\Closure $during = null): GeminiService
    {
        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')
            ->once()
            ->withArgs(fn (string $text, array $locales) => $locales === $expectedLocales)
            ->andReturnUsing(function () use ($translations, $confidence, $detected, $during): array {
                if ($during !== null) {
                    $during();
                }

                return array_filter([
                    'detected_locale' => $detected,
                    'detected_confidence' => $confidence,
                    'translations' => $translations,
                ], fn ($value) => $value !== null);
            });

        return $gemini;
    }

    public function test_a_reliable_detection_moves_the_original_to_the_detected_slot_and_queues_the_panel_locale(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH]);

        $gemini = $this->gemini(['nl', 'fr', 'de'], ['nl' => 'Gras (herschreven)', 'fr' => 'Terrain FR', 'de' => 'Rasen DE'], 'high');
        $this->job($model, 'en')->handle($gemini);

        $raw = $this->raw($model);
        $this->assertSame(self::DUTCH, $raw['nl'], 'the original text moves to the detected locale, never the provider echo');
        $this->assertSame('Terrain FR', $raw['fr']);
        $this->assertSame('Rasen DE', $raw['de']);
        $this->assertSame(self::DUTCH, $raw['en'], 'the panel slot keeps the original until its translation lands');

        $this->assertNull($this->state($model, 'nl'), 'the detected slot is the source now: no derived state');
        $this->assertSame(TranslationState::STATUS_STALE, $this->state($model, 'en')?->status);
        $this->assertSame('nl', $this->state($model, 'en')?->source_locale);
        $this->assertSame(TranslationState::STATUS_MACHINE, $this->state($model, 'fr')?->status);
        $this->assertSame('nl', $this->state($model, 'fr')?->source_locale);
        $this->assertSame('nl', $this->state($model, 'de')?->source_locale);

        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $job): bool => self::jobProperty($job, 'sourceLocale') === 'nl'
            && self::jobProperty($job, 'attributes') === ['type']
            && self::jobProperty($job, 'modelId') === $model->id
            && self::jobProperty($job, 'relocateSource') === false);
    }

    public function test_the_follow_up_never_relocates_again_even_on_a_contradictory_detection(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH]);

        $this->job($model, 'en')->handle($this->gemini(['nl', 'fr', 'de'], ['nl' => 'X', 'fr' => 'FR', 'de' => 'DE'], 'high'));

        /** @var TranslateModelAttributesJob $followUp the job actually queued */
        $followUp = Queue::pushed(TranslateModelAttributesJob::class)->first();
        $followUp->handle($this->gemini(['en'], ['en' => 'English translation'], 'high', 'en'));

        $raw = $this->raw($model);
        $this->assertSame(self::DUTCH, $raw['nl']);
        $this->assertSame('English translation', $raw['en']);
        $this->assertSame(TranslationState::STATUS_MACHINE, $this->state($model, 'en')?->status);
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
    }

    public function test_only_an_editor_save_may_relocate(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH]);

        // Retranslate from the review page / a payload queued before this change: no flag.
        $this->job($model, 'en', relocate: false)->handle($this->gemini(['nl', 'fr', 'de'], ['nl' => 'NL', 'fr' => 'FR', 'de' => 'DE'], 'high'));

        $this->assertSame('NL', $this->raw($model)['nl']);
        $this->assertNull($this->state($model, 'en'));
        Queue::assertNothingPushed();
    }

    public function test_an_editor_save_dispatches_a_relocating_job(): void
    {
        Queue::fake();
        app()->setLocale('en');

        $model = TerrainType::create(['type' => ['en' => self::DUTCH]]);

        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $job): bool => self::jobProperty($job, 'sourceLocale') === 'en'
            && self::jobProperty($job, 'modelId') === $model->id
            && self::jobProperty($job, 'relocateSource') === true);
    }

    public function test_a_provider_answer_without_a_detected_locale_cannot_relocate(): void
    {
        Sleep::fake();
        Cache::flush();
        Http::preventStrayRequests();
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn('fake-token'));
        config(['services.gemini.url' => 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/gemini-2.5-flash:generateContent']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"confidence":"high","translations":{"en":"hi"}}']]]]]])]);

        $result = app(GeminiService::class)->translateAndDetect(self::DUTCH, ['en']);

        $this->assertSame('nl', $result['detected_locale'], 'legacy default kept');
        $this->assertNull($result['detected_confidence'], 'a guessed locale is never a reliable detection');
    }

    public function test_the_follow_up_translates_only_the_panel_locale_from_the_relocated_source(): void
    {
        Queue::fake();
        $model = $this->makeType(['nl' => self::DUTCH, 'en' => self::DUTCH, 'fr' => 'Terrain FR', 'de' => 'Rasen DE']);
        app(TranslationStateService::class)->recordState($model, 'type', 'en', TranslationState::STATUS_STALE, 'nl');

        $gemini = $this->gemini(['en'], ['en' => 'Grass field with natural drainage and lighting'], 'high');
        $this->job($model, 'nl')->handle($gemini);

        $this->assertSame('Grass field with natural drainage and lighting', $this->raw($model)['en']);
        $this->assertSame(TranslationState::STATUS_MACHINE, $this->state($model, 'en')?->status);
        $this->assertSame('nl', $this->state($model, 'en')?->source_locale);
        Queue::assertNothingPushed();
    }

    public function test_the_source_locale_is_never_requested_as_a_target(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => 'Grass field with lights and drainage', 'nl' => 'Oud']);
        // A stale/failed state on the job's own source locale must not make it translate the
        // source text into its own slot.
        app(TranslationStateService::class)->recordState($model, 'type', 'en', TranslationState::STATUS_FAILED, 'nl');
        app(TranslationStateService::class)->recordState($model, 'type', 'nl', TranslationState::STATUS_STALE, 'en');

        $gemini = $this->gemini(['fr', 'de', 'nl'], ['nl' => 'Grasveld', 'fr' => 'Terrain', 'de' => 'Rasen'], 'high', 'en');
        $this->job($model, 'en')->handle($gemini);

        $this->assertSame('Grasveld', $this->raw($model)['nl']);
        Queue::assertNothingPushed();
    }

    /** @return array<string, array{0: ?string, 1: string, 2: string}> */
    public static function unreliableDetections(): array
    {
        return [
            'medium confidence' => ['medium', self::DUTCH, 'nl'],
            'low confidence' => ['low', self::DUTCH, 'nl'],
            'no confidence (old cache entry)' => [null, self::DUTCH, 'nl'],
            'fewer than 4 words' => ['high', 'Grasveld met drainage', 'nl'],
            'four words only counting markup-free text' => ['high', '<p>Grasveld</p> <b>met</b> drainage', 'nl'],
            'unsupported detected locale' => ['high', self::DUTCH, 'es'],
            'detected locale spelled as a region tag' => ['high', self::DUTCH, 'EN-GB'],
        ];
    }

    #[DataProvider('unreliableDetections')]
    public function test_an_unreliable_detection_moves_nothing(?string $confidence, string $text, string $detected): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => $text]);

        $gemini = $this->gemini(['nl', 'fr', 'de'], ['nl' => 'NL', 'fr' => 'FR', 'de' => 'DE'], $confidence, $detected);
        $this->job($model, 'en')->handle($gemini);

        $raw = $this->raw($model);
        $this->assertSame($text, $raw['en']);
        $this->assertSame('NL', $raw['nl'], 'normal translation into the target locales');
        $this->assertNull($this->state($model, 'en'), 'the panel slot stays the untouched source');
        $this->assertSame('en', $this->state($model, 'nl')?->source_locale);
        Queue::assertNothingPushed();
    }

    /** CLA-823: a model may lower the word threshold (one-word country names, "By appointment"). */
    public function test_a_model_that_lowers_the_word_threshold_relocates_a_one_word_text(): void
    {
        Queue::fake();
        $model = ShortTextTerrainType::query()->find($this->makeType(['en' => 'Belgique'])->id);

        $gemini = $this->gemini(['nl', 'fr', 'de'], ['nl' => 'België', 'fr' => 'Belgique', 'de' => 'Belgien'], 'high', 'fr');
        (new TranslateModelAttributesJob(ShortTextTerrainType::class, $model->id, ['type'], 'en', true))->handle($gemini);

        $raw = $this->raw($model);
        $this->assertSame('Belgique', $raw['fr'], 'the original moves to the detected slot');
        $this->assertSame('België', $raw['nl']);
        $this->assertSame('Belgien', $raw['de']);
        $this->assertNull($this->state($model, 'fr'), 'the detected slot is the source now');
        $this->assertSame(TranslationState::STATUS_STALE, $this->state($model, 'en')?->status);
        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $job): bool => self::jobProperty($job, 'sourceLocale') === 'fr');
    }

    /** Without the hook the default threshold (4 words) still applies to the same one-word text. */
    public function test_a_one_word_text_does_not_move_without_the_model_hook(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => 'Belgique']);

        $gemini = $this->gemini(['nl', 'fr', 'de'], ['nl' => 'België', 'fr' => 'Belgique', 'de' => 'Belgien'], 'high', 'fr');
        $this->job($model, 'en')->handle($gemini);

        $this->assertSame('Belgique', $this->raw($model)['en']);
        $this->assertNull($this->state($model, 'en'), 'the panel slot stays the source');
        Queue::assertNothingPushed();
    }

    public function test_a_detected_slot_holding_a_kept_value_is_not_overwritten_and_the_panel_slot_goes_to_review(): void
    {
        Queue::fake();
        // The editor changed the EN text; the trait already moved the approved NL value to
        // needs_review, so NL is not up for retranslation (not empty, stale nor failed).
        $model = $this->makeType(['en' => self::DUTCH, 'nl' => 'Goedgekeurde tekst']);
        app(TranslationStateService::class)->recordState($model, 'type', 'nl', TranslationState::STATUS_NEEDS_REVIEW, 'en');

        $gemini = $this->gemini(['fr', 'de'], ['fr' => 'FR', 'de' => 'DE'], 'high');
        $this->job($model, 'en')->handle($gemini);

        $raw = $this->raw($model);
        $this->assertSame('Goedgekeurde tekst', $raw['nl']);
        $this->assertSame(self::DUTCH, $raw['en']);
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $this->state($model, 'nl')?->status);
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $this->state($model, 'en')?->status);
        $this->assertSame('FR', $raw['fr'], 'the other locales are still translated');
        Queue::assertNothingPushed();
    }

    #[DataProvider('approvedStates')]
    public function test_an_approved_panel_slot_goes_to_needs_review_when_the_detected_slot_holds_a_kept_value(string $approved): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH, 'nl' => 'Bewaarde tekst']);
        $states = app(TranslationStateService::class);
        $states->recordState($model, 'type', 'en', $approved, 'en');
        $states->recordState($model, 'type', 'nl', TranslationState::STATUS_NEEDS_REVIEW, 'en');

        $this->job($model, 'en')->handle($this->gemini(['fr', 'de'], ['fr' => 'FR', 'de' => 'DE'], 'high'));

        $raw = $this->raw($model);
        $this->assertSame('Bewaarde tekst', $raw['nl']);
        $this->assertSame(self::DUTCH, $raw['en']);
        $this->assertSame('FR', $raw['fr']);
        $this->assertSame('DE', $raw['de']);
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $this->state($model, 'en')?->status);
        $this->assertSame('nl', $this->state($model, 'en')?->source_locale);
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $this->state($model, 'nl')?->status);
        Queue::assertNothingPushed();
    }

    public function test_a_detected_slot_approved_during_the_call_is_not_overwritten(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH]);

        $gemini = $this->gemini(['nl', 'fr', 'de'], ['nl' => 'X', 'fr' => 'FR', 'de' => 'DE'], 'high', 'nl', function () use ($model): void {
            DB::table('fo_terrain_types')->where('id', $model->id)->update(['type' => json_encode(['en' => self::DUTCH, 'nl' => 'Menselijk'])]);
            app(TranslationStateService::class)->recordState($model, 'type', 'nl', TranslationState::STATUS_PUBLISHED, 'en');
        });
        $this->job($model, 'en')->handle($gemini);

        $raw = $this->raw($model);
        $this->assertSame('Menselijk', $raw['nl']);
        $this->assertSame(self::DUTCH, $raw['en']);
        $this->assertSame(TranslationState::STATUS_PUBLISHED, $this->state($model, 'nl')?->status);
        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $this->state($model, 'en')?->status);
        Queue::assertNothingPushed();
    }

    public function test_a_relocated_attribute_still_gets_its_follow_up_when_another_attribute_fails(): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH]);

        $gemini = $this->gemini(['nl', 'fr', 'de'], ['nl' => 'X', 'fr' => 'FR', 'de' => 'DE'], 'high');
        $job = new TranslateModelAttributesJob(TerrainType::class, $model->id, ['type', 'type'], 'en', true);

        // Seam: the attribute listed twice gives a second provider call in the same job (the
        // in-memory model is only synced at the final write), and that call throws. The job then
        // rethrows for a queue retry, and the retry skips the relocated attribute (nothing left
        // to translate), so the follow-up for the panel locale must be queued anyway.
        $gemini->shouldReceive('translateAndDetect')->andThrow(new \RuntimeException('boom'));

        try {
            $job->handle($gemini);
        } catch (\RuntimeException) {
            // rethrown on a real queue; the follow-up must already be queued
        }

        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $pushed): bool => self::jobProperty($pushed, 'sourceLocale') === 'nl');
    }

    public function test_the_provider_prompt_asks_for_a_confidence_and_the_result_carries_it(): void
    {
        Sleep::fake();
        Cache::flush();
        Http::preventStrayRequests();
        $this->mock(GoogleServiceAccountAuthService::class, fn ($mock) => $mock->shouldReceive('getAccessToken')->andReturn('fake-token'));
        config(['services.gemini.url' => 'https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/gemini-2.5-flash:generateContent']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"detected_locale":"NL","confidence":"High","translations":{"en":"hi"}}']]]]]])]);

        $result = app(GeminiService::class)->translateAndDetect(self::DUTCH, ['en']);

        $this->assertSame('nl', $result['detected_locale']);
        $this->assertSame('high', $result['detected_confidence']);
        $this->assertSame(['en' => 'hi'], $result['translations']);
        Http::assertSent(fn (Request $request): bool => str_contains(json_encode($request->data()), 'confidence'));

        // Served from cache: the confidence survives.
        $this->assertSame('high', app(GeminiService::class)->translateAndDetect(self::DUTCH, ['en'])['detected_confidence']);
        Http::assertSentCount(1);
    }

    /** @return array<string, array{string}> */
    public static function approvedStates(): array
    {
        return ['reviewed' => [TranslationState::STATUS_REVIEWED], 'published' => [TranslationState::STATUS_PUBLISHED]];
    }

    #[DataProvider('approvedStates')]
    public function test_a_relocation_sends_an_approved_panel_slot_to_needs_review_and_queues_no_follow_up(string $approved): void
    {
        Queue::fake();
        $model = $this->makeType(['en' => self::DUTCH]);
        // e.g. Announcement::approveHumanEditedLocale marks the edited locale reviewed on update.
        app(TranslationStateService::class)->recordState($model, 'type', 'en', $approved);

        $this->job($model, 'en')->handle($this->gemini(['nl', 'fr', 'de'], ['nl' => 'X', 'fr' => 'Terrain FR', 'de' => 'Rasen DE'], 'high'));

        $raw = $this->raw($model);
        $this->assertSame(self::DUTCH, $raw['nl'], 'the original moves to the detected slot');
        $this->assertSame(self::DUTCH, $raw['en'], 'the approved panel value is never overwritten');
        $this->assertSame('Terrain FR', $raw['fr']);
        $this->assertSame('Rasen DE', $raw['de']);

        $this->assertSame(TranslationState::STATUS_NEEDS_REVIEW, $this->state($model, 'en')?->status);
        $this->assertSame('nl', $this->state($model, 'en')?->source_locale);
        $this->assertNull($this->state($model, 'nl'));
        $this->assertSame(TranslationState::STATUS_MACHINE, $this->state($model, 'fr')?->status);
        $this->assertSame('nl', $this->state($model, 'fr')?->source_locale);
        $this->assertSame('nl', $this->state($model, 'de')?->source_locale);

        Queue::assertNothingPushed();
    }
}

/** A translatable model that opts in to relocating texts of a single word (CLA-823). */
class ShortTextTerrainType extends TerrainType
{
    public function aiRelocationMinWords(): int
    {
        return 1;
    }
}
