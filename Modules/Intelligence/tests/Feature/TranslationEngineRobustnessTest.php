<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Models\Site;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\GlossaryService;
use Modules\Intelligence\Services\GoogleServiceAccountAuthService;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Models\LegalDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-780 phase 2 (S5, S6, S7): locked per-locale writes, one job per model at a time,
 * the 40 s time budget with continuation, and the capped nightly retry of failed states.
 */
/** Test seam: a scripted clock instead of sleeping (readings are consumed, the last one repeats). */
final class ClockedTranslateJob extends TranslateModelAttributesJob
{
    /** @var array<int, float> */
    public static array $ticks = [0.0];

    protected function clock(): float
    {
        return count(self::$ticks) > 1 ? array_shift(self::$ticks) : self::$ticks[0];
    }
}

final class TranslationEngineRobustnessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeType(array $translations): TerrainType
    {
        $id = DB::table('fo_terrain_types')->insertGetId([
            'type' => json_encode($translations),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return TerrainType::find($id);
    }

    private function makeDoc(array $title, array $body = ['nl' => 'Tekst.']): LegalDocument
    {
        Queue::fake();

        return LegalDocument::create([
            'site_id' => Site::claesenId(),
            'doc_id' => 'privacy-'.uniqid(),
            'title' => $title,
            'body' => $body,
            'version' => '2026-10-01',
            'effective_date' => '2026-10-01',
        ]);
    }

    private function typeJob(TerrainType $model): TranslateModelAttributesJob
    {
        return new TranslateModelAttributesJob(TerrainType::class, $model->id, ['type'], 'nl');
    }

    /** @return array<string, string> */
    private function rawLocales(string $table, int $id, string $column): array
    {
        return json_decode((string) DB::table($table)->where('id', $id)->value($column), true);
    }

    // ── S5: only the translated locale keys are written, under a row lock ────

    public function test_job_keeps_a_locale_edited_by_a_human_while_it_was_translating(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld', 'en' => 'Sports Field']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturnUsing(function () use ($model): array {
            // A human edits `en` after the job read the model, before it persists.
            DB::table('fo_terrain_types')->where('id', $model->id)->update([
                'type' => json_encode(['nl' => 'Sportveld', 'en' => 'Human edit']),
            ]);

            return ['translations' => ['fr' => 'Terrain', 'de' => 'Sportplatz']];
        });

        $this->typeJob($model)->handle($gemini);

        // MySQL JSON normalizes key order: compare as a map.
        $this->assertEquals(
            ['nl' => 'Sportveld', 'en' => 'Human edit', 'fr' => 'Terrain', 'de' => 'Sportplatz'],
            $this->rawLocales('fo_terrain_types', $model->id, 'type')
        );
        $this->assertSame('complete', DB::table('fo_terrain_types')->where('id', $model->id)->value('ai_translation_status'));
    }

    public function test_job_keeps_another_attribute_edited_while_it_was_translating(): void
    {
        $doc = $this->makeDoc(['nl' => 'Titel'], ['nl' => 'Tekst.']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->andReturnUsing(function () use ($doc): array {
            DB::table('website_legal_documents')->where('id', $doc->id)->update([
                'body' => json_encode(['nl' => 'Tekst.', 'en' => 'Human body']),
            ]);

            return ['translations' => ['en' => 'Title']];
        });

        (new TranslateModelAttributesJob(LegalDocument::class, $doc->id, ['title'], 'nl'))->handle($gemini);

        $this->assertSame('Title', $this->rawLocales('website_legal_documents', $doc->id, 'title')['en']);
        $this->assertSame('Human body', $this->rawLocales('website_legal_documents', $doc->id, 'body')['en']);
    }

    public function test_pending_command_keeps_a_locale_edited_while_the_batch_ran(): void
    {
        $doc = $this->makeDoc(['nl' => 'Titel']);
        app(TranslationStateService::class)->recordState($doc, 'title', 'de', TranslationState::STATUS_FAILED, 'nl');
        $stateId = TranslationState::query()->where('translatable_id', $doc->id)->value('id');

        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->once()->andReturnUsing(function () use ($doc, $stateId): array {
            DB::table('website_legal_documents')->where('id', $doc->id)->update([
                'title' => json_encode(['nl' => 'Titel', 'en' => 'Human title']),
            ]);

            return [$stateId => ['de' => 'Titel DE']];
        });

        $this->artisan('intelligence:translate-pending')->assertSuccessful();

        $this->assertEquals(
            ['nl' => 'Titel', 'en' => 'Human title', 'de' => 'Titel DE'],
            $this->rawLocales('website_legal_documents', $doc->id, 'title')
        );
    }

    // ── S5: two jobs for one model never run at once, and none is lost ───────

    public function test_a_second_job_for_the_same_model_waits_instead_of_running_or_being_dropped(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);
        $job = $this->typeJob($model);

        // A real (non-sync) queue run resolves the middleware with the queue job attached.
        $job->setJob(\Mockery::mock(\Illuminate\Contracts\Queue\Job::class, function ($queueJob): void {
            $queueJob->shouldReceive('release')->once()->with(15);
        }));
        $middleware = collect($job->middleware())->first(fn ($m) => $m instanceof WithoutOverlapping);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware);
        $this->assertGreaterThan(0, $middleware->releaseAfter, 'a blocked job is released back, not discarded');

        $lock = Cache::lock('laravel-queue-overlap:'.TranslateModelAttributesJob::class.':'.TerrainType::class.'#'.$model->id, 120);
        $this->assertTrue($lock->get());

        $ran = false;
        $middleware->handle($job, function () use (&$ran): void {
            $ran = true;
        });
        $this->assertFalse($ran, 'the job ran while another one held the model');

        $lock->release();
        $middleware->handle($job, function () use (&$ran): void {
            $ran = true;
        });
        $this->assertTrue($ran, 'the job did not run once the model was free');
    }

    public function test_the_overlap_guard_is_per_model_and_released_jobs_do_not_exhaust_the_retries(): void
    {
        $a = $this->makeType(['nl' => 'A']);
        $b = $this->makeType(['nl' => 'B']);

        $this->assertTrue(Cache::lock('laravel-queue-overlap:'.TranslateModelAttributesJob::class.':'.TerrainType::class.'#'.$a->id, 120)->get());

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn(['translations' => ['en' => 'B-en', 'fr' => 'B-fr', 'de' => 'B-de']]);

        dispatch_sync($this->typeJob($b));
        $this->assertSame('B-en', $this->rawLocales('fo_terrain_types', $b->id, 'type')['en']);

        $job = $this->typeJob($a);
        $this->assertSame(0, $job->tries, 'attempts spent on lock releases must not fail the job');
        $this->assertSame(3, $job->maxExceptions, 'real failures still stop after 3');
        $this->assertTrue($job->retryUntil()->isFuture());
    }

    // ── S6: config-derived budget, first call always, one continuation ───────

    /** @param array<int, float> $ticks clock readings: [handle start, then each later check] */
    private function clockedJob(string $class, int $id, array $attributes, array $ticks): TranslateModelAttributesJob
    {
        ClockedTranslateJob::$ticks = $ticks;

        return new ClockedTranslateJob($class, $id, $attributes, 'nl');
    }

    private function continuationPayload(TranslateModelAttributesJob $job): array
    {
        $read = fn (string $prop) => (fn () => $this->{$prop})->call($job);

        return [$read('modelClass'), $read('modelId'), $read('attributes'), $read('sourceLocale')];
    }

    private function twoAttributeDoc(): LegalDocument
    {
        return $this->makeDoc(['nl' => 'Titel'], ['nl' => 'Tekst.']);
    }

    public function test_the_first_call_always_runs_and_a_second_that_does_not_fit_goes_to_a_continuation(): void
    {
        config(['services.gemini.timeout' => 30]); // worst case = 2 x 30 + 1 + 10 = 71 s
        $doc = $this->twoAttributeDoc();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->with('Titel', \Mockery::any(), \Mockery::any(), \Mockery::any(), \Mockery::any())
            ->andReturn(['translations' => ['en' => 'Title', 'fr' => 'Titre', 'de' => 'Titel']]);

        // Setup "burned" the whole budget (500 s) before the first call: it still runs.
        $this->clockedJob(LegalDocument::class, $doc->id, ['title', 'body'], [0.0, 500.0])->handle($gemini);

        $this->assertSame('Title', $this->rawLocales('website_legal_documents', $doc->id, 'title')['en']);
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
        Queue::assertPushed(TranslateModelAttributesJob::class, fn (TranslateModelAttributesJob $c) => $this->continuationPayload($c) === [LegalDocument::class, $doc->id, ['body'], 'nl']);
    }

    public function test_a_second_call_that_exactly_fits_the_ceiling_runs_and_nothing_is_continued(): void
    {
        config(['services.gemini.timeout' => 30]);
        $doc = $this->twoAttributeDoc();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->twice()->andReturn(['translations' => ['en' => 'x', 'fr' => 'x', 'de' => 'x']]);

        // 9 + 71 = 80 <= 80: fits.
        $this->clockedJob(LegalDocument::class, $doc->id, ['title', 'body'], [0.0, 9.0])->handle($gemini);

        Queue::assertNotPushed(TranslateModelAttributesJob::class);
    }

    public function test_the_worst_case_comes_from_the_configured_gemini_timeout(): void
    {
        config(['services.gemini.timeout' => 10]); // worst case = 2 x 10 + 1 + 10 = 31 s
        $doc = $this->twoAttributeDoc();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->twice()->andReturn(['translations' => ['en' => 'x', 'fr' => 'x', 'de' => 'x']]);
        $this->clockedJob(LegalDocument::class, $doc->id, ['title', 'body'], [0.0, 49.0])->handle($gemini); // 49 + 31 = 80 fits
        Queue::assertNotPushed(TranslateModelAttributesJob::class);

        $doc2 = $this->twoAttributeDoc();
        Queue::fake(); // creating the document queued its own job
        $gemini2 = $this->mock(GeminiService::class);
        $gemini2->shouldReceive('translateAndDetect')->once()->andReturn(['translations' => ['en' => 'x', 'fr' => 'x', 'de' => 'x']]);
        $this->clockedJob(LegalDocument::class, $doc2->id, ['title', 'body'], [0.0, 50.0])->handle($gemini2); // 81 > 80
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
    }

    public function test_a_failing_first_call_dispatches_no_continuation_and_records_the_failed_state(): void
    {
        config(['services.gemini.timeout' => 30]);
        $doc = $this->twoAttributeDoc();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andThrow(new \RuntimeException('provider down'));

        try {
            $this->clockedJob(LegalDocument::class, $doc->id, ['title', 'body'], [0.0, 10.0])->handle($gemini);
            $this->fail('the failure must be rethrown so the queue retries');
        } catch (\RuntimeException $e) {
            // CLA-773 S5: the job rethrows a sanitized exception (class only, never the message).
            $this->assertSame('TranslateModelAttributesJob failed (RuntimeException).', $e->getMessage());
        }

        // The retry re-runs the whole payload (tail included): a continuation would duplicate it.
        Queue::assertNotPushed(TranslateModelAttributesJob::class);
        $this->assertSame(
            TranslationState::STATUS_FAILED,
            app(TranslationStateService::class)->stateFor($doc, 'title', 'en')->status
        );
    }

    public function test_an_exception_with_an_over_budget_tail_marks_the_tail_failed_instead_of_stranding_it(): void
    {
        config(['services.gemini.timeout' => 30]);
        $doc = $this->twoAttributeDoc();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andThrow(new \RuntimeException('provider down'));

        // The job runs on a real (non-sync) queue: the exception is rethrown.
        $job = $this->clockedJob(LegalDocument::class, $doc->id, ['title', 'body'], [0.0, 10.0]);
        $job->setJob(\Mockery::mock(\Illuminate\Contracts\Queue\Job::class));

        // CLA-773 S5: the rethrow carries the class only, never the provider message.
        $this->assertThrows(fn () => $job->handle($gemini), \RuntimeException::class, 'TranslateModelAttributesJob failed (RuntimeException).');

        Queue::assertNotPushed(TranslateModelAttributesJob::class);
        $states = app(TranslationStateService::class);

        foreach (['en', 'fr', 'de'] as $locale) {
            $tail = $states->stateFor($doc, 'body', $locale);
            $this->assertSame(TranslationState::STATUS_FAILED, $tail?->status, "body.{$locale} must be failed so the nightly retry finds it");
            $this->assertSame('Deferred: an earlier attribute failed in the same job.', $tail->error);
        }
    }

    public function test_on_the_sync_queue_there_is_no_budget_and_the_whole_payload_runs_inline(): void
    {
        config(['queue.default' => 'sync', 'services.gemini.timeout' => 30]);
        $id = DB::table('website_legal_documents')->insertGetId([
            'site_id' => Site::claesenId(),
            'doc_id' => 'sync-doc',
            'title' => json_encode(['nl' => 'Titel']),
            'body' => json_encode(['nl' => 'Tekst.']),
            'version' => '2026-10-01',
            'effective_date' => '2026-10-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Carbon::setTestNow('2026-12-04 10:00:00');

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->twice()->andReturnUsing(function (): array {
            Carbon::setTestNow(now()->addSeconds(60)); // every call "takes" a minute

            return ['translations' => ['en' => 'x']];
        });

        TranslateModelAttributesJob::dispatch(LegalDocument::class, $id, ['title', 'body'], 'nl');

        $this->assertSame('x', $this->rawLocales('website_legal_documents', $id, 'title')['en']);
        $this->assertSame('x', $this->rawLocales('website_legal_documents', $id, 'body')['en']);
    }

    public function test_the_job_timeout_is_85_and_below_the_queue_retry_after(): void
    {
        $job = $this->typeJob($this->makeType(['nl' => 'A']));

        $this->assertSame(85, $job->timeout);
        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $job->timeout);
    }

    // ── S7: nightly retry of failed states only, capped ──────────────────────

    /**
     * Real GeminiService against a faked HTTP layer: `$answer(text)` is the translation of each
     * batch item ('ok' by default; '' simulates a provider that returns nothing for it).
     */
    private function fakeProvider(?\Closure $answer = null): void
    {
        config(['services.gemini.url' => 'https://europe-west1-aiplatform.googleapis.com/v1/projects/test-project/locations/europe-west1/publishers/google/models/gemini-test:generateContent']);
        $this->mock(GoogleServiceAccountAuthService::class)->shouldReceive('getAccessToken')->andReturn('fake-token');
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($answer) {
            $prompt = $request['contents'][0]['parts'][0]['text'] ?? '';
            preg_match('/^Source strings \(JSON[^\n]*\n(\{.*\})$/m', $prompt, $m);
            $translations = [];

            foreach (json_decode($m[1] ?? '{}', true) ?? [] as $position => $text) {
                $translations[(string) $position] = $answer ? $answer($text) : 'ok';
            }

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['translations' => $translations])]]]]]]);
        });
    }

    /** @return array<int, string> the source text of every provider request, in order */
    private function providerSources(): array
    {
        return collect(Http::recorded())->map(function (array $pair): string {
            preg_match('/^Source strings \(JSON[^\n]*\n(\{.*\})$/m', $pair[0]['contents'][0]['parts'][0]['text'] ?? '', $m);

            return (string) (array_values(json_decode($m[1] ?? '{}', true) ?? [])[0] ?? '');
        })->all();
    }

    public function test_only_failed_ignores_stale_and_missing_states(): void
    {
        $states = app(TranslationStateService::class);
        $failedDoc = $this->makeDoc(['nl' => 'Een']);
        $staleDoc = $this->makeDoc(['nl' => 'Twee']);
        $missingDoc = $this->makeDoc(['nl' => 'Drie']);
        $states->recordState($failedDoc, 'title', 'en', TranslationState::STATUS_FAILED, 'nl');
        $states->recordState($staleDoc, 'title', 'en', TranslationState::STATUS_STALE, 'nl');
        $states->recordState($missingDoc, 'title', 'en', TranslationState::STATUS_MISSING, 'nl');
        $this->fakeProvider(fn (string $text): string => $text.' EN');

        $this->artisan('intelligence:translate-pending --only-failed --include-missing')->assertSuccessful();

        $this->assertSame(['Een'], $this->providerSources());
        $this->assertSame('Een EN', $this->rawLocales('website_legal_documents', $failedDoc->id, 'title')['en']);
        $this->assertSame(TranslationState::STATUS_STALE, $states->stateFor($staleDoc, 'title', 'en')->status);
    }

    public function test_a_nightly_capped_failed_only_run_is_scheduled(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'intelligence:translate-pending'));

        $this->assertNotNull($event, 'intelligence:translate-pending is not scheduled');
        $this->assertStringContainsString('--only-failed', $event->command);
        $this->assertStringContainsString('--max-calls=200', $event->command);
        $this->assertSame('15 3 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    // ── S5 (a): a row deleted between the read and the write ─────────────────

    public function test_a_soft_deleted_row_is_not_written_by_the_job_and_nothing_is_recorded(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturnUsing(function () use ($model): array {
            TerrainType::query()->find($model->id)->delete(); // soft delete

            return ['translations' => ['en' => 'Sports', 'fr' => 'Terrain', 'de' => 'Platz']];
        });

        $this->typeJob($model)->handle($gemini);

        $this->assertSame(['nl' => 'Sportveld'], $this->rawLocales('fo_terrain_types', $model->id, 'type'));
        $this->assertSame(0, TranslationState::query()->where('translatable_id', $model->id)->count());
    }

    public function test_a_hard_deleted_row_is_not_written_by_the_job_and_nothing_is_recorded(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturnUsing(function () use ($model): array {
            DB::table('fo_terrain_types')->where('id', $model->id)->delete();

            return ['translations' => ['en' => 'Sports']];
        });

        $this->typeJob($model)->handle($gemini);

        $this->assertNull(DB::table('fo_terrain_types')->where('id', $model->id)->first());
        $this->assertSame(0, TranslationState::query()->where('translatable_id', $model->id)->count());
    }

    public function test_the_command_does_not_write_or_record_for_a_soft_deleted_row(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);
        app(TranslationStateService::class)->recordState($model, 'type', 'en', TranslationState::STATUS_FAILED, 'nl');
        $stateId = TranslationState::query()->where('translatable_id', $model->id)->value('id');

        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->once()->andReturnUsing(function () use ($model, $stateId): array {
            TerrainType::query()->find($model->id)->delete();

            return [$stateId => ['en' => 'Sports']];
        });

        $this->artisan('intelligence:translate-pending --only-failed')->assertSuccessful();

        $this->assertSame(['nl' => 'Sportveld'], $this->rawLocales('fo_terrain_types', $model->id, 'type'));
        $this->assertSame(TranslationState::STATUS_FAILED, TranslationState::query()->find($stateId)->status);
    }

    // ── S5 (f): a locale approved while the provider ran stays untouched ─────

    public function test_the_job_leaves_a_locale_approved_during_the_call_alone(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld', 'en' => 'Sports Field']);
        $states = app(TranslationStateService::class);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturnUsing(function () use ($model, $states): array {
            DB::table('fo_terrain_types')->where('id', $model->id)->update([
                'type' => json_encode(['nl' => 'Sportveld', 'en' => 'Sports Field', 'fr' => 'Humain']),
            ]);
            $states->recordState($model, 'type', 'fr', TranslationState::STATUS_REVIEWED, 'nl');

            return ['translations' => ['fr' => 'Machine FR', 'de' => 'Platz']];
        });

        $this->typeJob($model)->handle($gemini);

        $type = $this->rawLocales('fo_terrain_types', $model->id, 'type');
        $this->assertSame('Humain', $type['fr']);
        $this->assertSame('Platz', $type['de']);
        $this->assertSame(TranslationState::STATUS_REVIEWED, $states->stateFor($model, 'type', 'fr')->status);
        $this->assertSame(TranslationState::STATUS_MACHINE, $states->stateFor($model, 'type', 'de')->status);
    }

    public function test_the_command_leaves_a_locale_approved_during_the_batch_alone(): void
    {
        $doc = $this->makeDoc(['nl' => 'Titel']);
        $states = app(TranslationStateService::class);
        $states->recordState($doc, 'title', 'de', TranslationState::STATUS_FAILED, 'nl');
        $stateId = TranslationState::query()->where('translatable_id', $doc->id)->value('id');

        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->once()->andReturnUsing(function () use ($doc, $states, $stateId): array {
            DB::table('website_legal_documents')->where('id', $doc->id)->update([
                'title' => json_encode(['nl' => 'Titel', 'de' => 'Menschlich']),
            ]);
            $states->recordState($doc, 'title', 'de', TranslationState::STATUS_REVIEWED, 'nl');

            return [$stateId => ['de' => 'Maschine']];
        });

        $this->artisan('intelligence:translate-pending --only-failed')->assertSuccessful();

        $this->assertSame('Menschlich', $this->rawLocales('website_legal_documents', $doc->id, 'title')['de']);
        $this->assertSame(TranslationState::STATUS_REVIEWED, $states->stateFor($doc, 'title', 'de')->status);
    }

    // ── S7 (e): the cap counts real provider requests, validated, oldest first ─

    /** @return array<int, int> state ids; the higher the index, the OLDER the state (reverse of id order) */
    private function failedDocs(int $count, string $error = 'Provider returned no translation in batch.'): array
    {
        $ids = [];
        $states = app(TranslationStateService::class);
        // The REAL glossary version: a repeated failure then changes no column, so only
        // the touch in recordState() can move updated_at.
        $version = app(GlossaryService::class)->forSite(Site::claesenId())['version'];

        for ($i = 1; $i <= $count; $i++) {
            $doc = $this->makeDoc(['nl' => 'Titel '.$i]);
            $states->recordState($doc, 'title', 'en', TranslationState::STATUS_FAILED, 'nl', null, $version, $error);
            $ids[$i] = (int) TranslationState::query()->where('translatable_id', $doc->id)->value('id');
            DB::table('ai_translation_states')->where('id', $ids[$i])->update(['updated_at' => now()->subDays($i)]);
        }

        return $ids;
    }

    #[DataProvider('invalidCaps')]
    public function test_an_invalid_max_calls_is_rejected_with_a_clear_message(string $value): void
    {
        $this->failedDocs(1);
        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->never();

        $this->artisan('intelligence:translate-pending --only-failed --max-calls='.$value)
            ->expectsOutputToContain('--max-calls option must be a non-negative integer')
            ->assertExitCode(1);
    }

    /** @return array<string, array{string}> */
    public static function invalidCaps(): array
    {
        return ['text' => ['abc'], 'negative' => ['-1'], 'decimal' => ['1.5'], 'empty' => ['']];
    }

    public function test_zero_means_no_cap(): void
    {
        $this->failedDocs(3);
        $this->fakeProvider();

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=0')->assertSuccessful();

        Http::assertSentCount(3);
        $this->assertSame(0, TranslationState::query()->where('status', TranslationState::STATUS_FAILED)->count());
    }

    public function test_the_cap_stops_before_the_next_provider_request_and_reports_the_exact_remainder(): void
    {
        $this->failedDocs(5);
        $this->fakeProvider();

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=2')
            ->expectsOutputToContain('Call cap reached (2): 3 state(s) left for the next run.')
            ->assertSuccessful();

        Http::assertSentCount(2);
        $this->assertSame(3, TranslationState::query()->where('status', TranslationState::STATUS_FAILED)->count());
    }

    public function test_the_order_is_global_oldest_first_across_models_and_two_capped_runs_cover_different_rows(): void
    {
        $states = app(TranslationStateService::class);
        $docA = $this->makeDoc(['nl' => 'Alfa'], ['nl' => 'Tekst A']);
        $docB = $this->makeDoc(['nl' => 'Beta']);
        // A.title.en (oldest), B.title.en, A.body.en (newest): per-model grouping would do A twice first.
        $states->recordState($docA, 'title', 'en', TranslationState::STATUS_FAILED, 'nl');
        $states->recordState($docB, 'title', 'en', TranslationState::STATUS_FAILED, 'nl');
        $states->recordState($docA, 'body', 'en', TranslationState::STATUS_FAILED, 'nl');
        foreach ([['title', $docA, 3], ['title', $docB, 2], ['body', $docA, 1]] as [$attribute, $doc, $days]) {
            DB::table('ai_translation_states')->where('translatable_id', $doc->id)->where('attribute', $attribute)
                ->update(['updated_at' => now()->subDays($days)]);
        }
        $this->fakeProvider();

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=2')->assertSuccessful();
        $this->assertSame(['Alfa', 'Beta'], $this->providerSources());

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=2')->assertSuccessful();
        $this->assertSame(['Alfa', 'Beta', 'Tekst A'], $this->providerSources());
    }

    public function test_a_persistently_failing_state_moves_to_the_back_instead_of_starving_the_rest(): void
    {
        $this->failedDocs(3); // 'Titel 3' is the oldest; same error text and glossary version as the command writes
        $this->fakeProvider(fn () => ''); // the provider keeps returning nothing

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=1')->assertSuccessful();
        $this->artisan('intelligence:translate-pending --only-failed --max-calls=1')->assertSuccessful();

        $this->assertSame(['Titel 3', 'Titel 2'], $this->providerSources());
    }

    public function test_rows_without_source_text_are_reported_separately_from_the_cap_remainder(): void
    {
        $this->failedDocs(3);
        $empty = $this->makeDoc(['nl' => 'x']);
        app(TranslationStateService::class)->recordState($empty, 'title', 'en', TranslationState::STATUS_FAILED, 'nl');
        DB::table('website_legal_documents')->where('id', $empty->id)->update(['title' => json_encode(['nl' => ''])]);
        // The row without source text is the NEWEST: it is only reached after the cap hit.
        $this->fakeProvider();

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=1')
            ->expectsOutputToContain('Call cap reached (1): 2 state(s) left for the next run.')
            ->expectsOutputToContain('1 state(s) skipped: no source text or the content no longer exists.')
            ->assertSuccessful();
    }

    public function test_translate_batch_reports_how_many_provider_requests_it_sent(): void
    {
        $this->fakeProvider();
        $gemini = app(GeminiService::class);

        $sent = 7; // stale value from an earlier call: must be replaced, not added to
        $gemini->translateBatch(['Een'], 'en', null, [], 0, $sent);
        $this->assertSame(1, $sent);

        $cachedOnly = 7;
        $gemini->translateBatch(['Een'], 'en', null, [], 0, $cachedOnly); // answered from the cache
        $this->assertSame(0, $cachedOnly);
        Http::assertSentCount(1);
    }

    public function test_a_transport_retry_counts_both_provider_posts(): void
    {
        config(['services.gemini.url' => 'https://europe-west1-aiplatform.googleapis.com/v1/projects/test-project/locations/europe-west1/publishers/google/models/gemini-test:generateContent']);
        $this->mock(GoogleServiceAccountAuthService::class)->shouldReceive('getAccessToken')->andReturn('fake-token');
        \Illuminate\Support\Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::sequence()
            ->pushFailedConnection()
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode(['translations' => ['1' => 'One']])]]]]]]),
        ]);

        $sent = 7;
        app(GeminiService::class)->translateBatch(['Een'], 'en', null, [], 0, $sent);

        // CLA-809: $sent now counts provider invocations (not underlying HTTP retries), so a
        // connection retry that succeeds on the second attempt is still one provider call.
        $this->assertSame(1, $sent, 'a successful provider call with an internal retry counts as one invocation');
    }

    public function test_no_post_is_counted_when_the_endpoint_is_missing(): void
    {
        config(['services.gemini.url' => '']);
        $this->mock(GoogleServiceAccountAuthService::class)->shouldReceive('getAccessToken')->andReturn('fake-token');
        Http::preventStrayRequests();
        Http::fake();

        $sent = 7;

        try {
            app(GeminiService::class)->translateBatch(['Een'], 'en', null, [], 0, $sent);
            $this->fail('A missing endpoint must fail closed.');
        } catch (\Modules\Intelligence\Exceptions\TextGenerationException) {
        }

        $this->assertSame(0, $sent);
        Http::assertNothingSent();
    }

    public function test_no_post_is_counted_when_no_access_token_can_be_obtained(): void
    {
        config(['services.gemini.url' => 'https://europe-west1-aiplatform.googleapis.com/v1/projects/test-project/locations/europe-west1/publishers/google/models/gemini-test:generateContent']);
        $this->mock(GoogleServiceAccountAuthService::class)->shouldReceive('getAccessToken')->andReturn(null);
        Http::preventStrayRequests();
        Http::fake();

        $sent = 7;

        try {
            app(GeminiService::class)->translateBatch(['Een'], 'en', null, [], 0, $sent);
            $this->fail('A missing token must fail closed.');
        } catch (\Modules\Intelligence\Exceptions\TextGenerationException) {
        }

        $this->assertSame(0, $sent);
        Http::assertNothingSent();
    }

    public function test_cache_hits_do_not_count_against_the_cap(): void
    {
        $ids = $this->failedDocs(2);
        $this->fakeProvider();

        $this->artisan('intelligence:translate-pending --only-failed')->assertSuccessful();
        Http::assertSentCount(2);

        foreach ($ids as $id) {
            TranslationState::query()->whereKey($id)->update(['status' => TranslationState::STATUS_FAILED]);
        }

        $this->artisan('intelligence:translate-pending --only-failed --max-calls=1')
            ->doesntExpectOutputToContain('Call cap reached')
            ->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame(0, TranslationState::query()->where('status', TranslationState::STATUS_FAILED)->count());
    }

    // ── S5 (a)/(f): failure path honours deleted rows and approved locales ───

    public function test_a_batch_failure_on_a_soft_deleted_row_records_nothing(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);
        app(TranslationStateService::class)->recordState($model, 'type', 'en', TranslationState::STATUS_STALE, 'nl');
        $stateId = TranslationState::query()->where('translatable_id', $model->id)->value('id');

        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->once()->andReturnUsing(function () use ($model): array {
            TerrainType::query()->find($model->id)->delete();

            throw new \RuntimeException('provider down');
        });

        $this->artisan('intelligence:translate-pending')->assertSuccessful();

        $state = TranslationState::query()->find($stateId);
        $this->assertSame(TranslationState::STATUS_STALE, $state->status);
        $this->assertNull($state->error);
    }

    public function test_a_provider_failure_never_marks_a_locale_approved_during_the_call_as_failed(): void
    {
        $doc = $this->makeDoc(['nl' => 'Titel']);
        $states = app(TranslationStateService::class);
        $states->recordState($doc, 'title', 'de', TranslationState::STATUS_FAILED, 'nl');

        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->once()->andReturnUsing(function () use ($doc, $states): array {
            $states->recordState($doc, 'title', 'de', TranslationState::STATUS_REVIEWED, 'nl');

            throw new \RuntimeException('provider down');
        });

        $this->artisan('intelligence:translate-pending --only-failed')->assertSuccessful();

        $this->assertSame(TranslationState::STATUS_REVIEWED, $states->stateFor($doc, 'title', 'de')->status);
    }

    public function test_the_job_never_marks_a_locale_approved_during_the_call_as_failed(): void
    {
        // Pin: the job's failure path already skipped approved locales (the command's did not).
        $model = $this->makeType(['nl' => 'Sportveld', 'en' => 'Sports']);
        $states = app(TranslationStateService::class);

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturnUsing(function () use ($model, $states): array {
            $states->recordState($model, 'type', 'fr', TranslationState::STATUS_REVIEWED, 'nl');

            throw new \RuntimeException('provider down');
        });

        try {
            $this->typeJob($model)->handle($gemini);
        } catch (\RuntimeException) {
        }

        $this->assertSame(TranslationState::STATUS_REVIEWED, $states->stateFor($model, 'type', 'fr')->status);
    }

    public function test_the_job_writes_its_states_inside_the_writers_locked_transaction(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld', 'en' => 'Sports']);
        // Existing rows, so the writes are UPDATEs (an INSERT gets a savepoint and would look "inside").
        foreach (['fr', 'de'] as $locale) {
            app(TranslationStateService::class)->recordState($model, 'type', $locale, TranslationState::STATUS_STALE, 'nl');
        }
        $baseline = DB::transactionLevel();
        $levels = [];
        DB::listen(function ($query) use (&$levels): void {
            if (preg_match('/^(insert into|update) `ai_translation_states`/i', $query->sql)) {
                $levels[] = DB::transactionLevel();
            }
        });

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn(['translations' => ['fr' => 'Terrain']]); // de missing -> failed

        $this->typeJob($model)->handle($gemini);

        $this->assertNotEmpty($levels);
        $this->assertSame([], array_filter($levels, fn (int $level) => $level <= $baseline), 'a state was written outside the lock');
    }

    public function test_the_command_writes_its_states_inside_the_writers_locked_transaction(): void
    {
        $doc = $this->makeDoc(['nl' => 'Titel']);
        app(TranslationStateService::class)->recordState($doc, 'title', 'de', TranslationState::STATUS_FAILED, 'nl');
        $stateId = TranslationState::query()->where('translatable_id', $doc->id)->value('id');
        $this->mock(GeminiService::class)->shouldReceive('translateBatch')->once()->andReturn([$stateId => ['de' => 'Titel DE']]);

        $baseline = DB::transactionLevel();
        $levels = [];
        DB::listen(function ($query) use (&$levels): void {
            if (preg_match('/^(insert into|update) `ai_translation_states`/i', $query->sql)) {
                $levels[] = DB::transactionLevel();
            }
        });

        $this->artisan('intelligence:translate-pending --only-failed')->assertSuccessful();

        $this->assertNotEmpty($levels);
        $this->assertSame([], array_filter($levels, fn (int $level) => $level <= $baseline), 'a state was written outside the lock');
    }

    // ── S6: partial failure must not continue; S5: sync jobs are never dropped ─

    public function test_a_partial_provider_answer_records_failed_and_still_hands_the_tail_to_a_continuation(): void
    {
        config(['services.gemini.timeout' => 30]);
        $doc = $this->twoAttributeDoc();
        Queue::fake();

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andReturn(['translations' => ['en' => 'Title']]); // fr, de missing

        $this->clockedJob(LegalDocument::class, $doc->id, ['title', 'body'], [0.0, 10.0])->handle($gemini);

        $this->assertSame(
            TranslationState::STATUS_FAILED,
            app(TranslationStateService::class)->stateFor($doc, 'title', 'fr')->status
        );
        // No exception, so the queue will not retry this job: the deferred attribute must
        // still be handed on, exactly once, with the same source locale.
        Queue::assertPushed(TranslateModelAttributesJob::class, 1);
        Queue::assertPushed(TranslateModelAttributesJob::class, function (TranslateModelAttributesJob $job): bool {
            $attributes = (new \ReflectionProperty($job, 'attributes'))->getValue($job);
            $source = (new \ReflectionProperty($job, 'sourceLocale'))->getValue($job);

            return $attributes === ['body'] && $source === 'nl';
        });
    }

    public function test_two_sync_jobs_for_the_same_model_both_run(): void
    {
        config(['queue.default' => 'sync']);
        $model = $this->makeType(['nl' => 'Sportveld', 'en' => 'Sports']);
        $calls = 0;

        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->twice()->andReturnUsing(function () use (&$calls, $model): array {
            if ($calls++ === 0) {
                // Dispatched while the first sync job still holds the model's slot.
                TranslateModelAttributesJob::dispatch(TerrainType::class, $model->id, ['type'], 'nl');
            }

            return ['translations' => ['fr' => 'Terrain', 'de' => 'Platz']];
        });

        TranslateModelAttributesJob::dispatch(TerrainType::class, $model->id, ['type'], 'nl');

        $this->assertSame(2, $calls, 'the second sync job was dropped by WithoutOverlapping');
    }

    public function test_the_oauth_allowance_of_the_budget_is_the_token_requests_timeout(): void
    {
        config(['services.gemini.timeout' => 30]);
        $worst = new \ReflectionMethod(TranslateModelAttributesJob::class, 'worstCaseCallSeconds');
        $job = $this->typeJob($this->makeType(['nl' => 'A']));

        $this->assertSame(2 * 30 + 1 + GoogleServiceAccountAuthService::TOKEN_TIMEOUT_SECONDS, $worst->invoke($job));
    }
}
