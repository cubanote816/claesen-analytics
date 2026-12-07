<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\GeminiService;
use Modules\Intelligence\Services\TranslationStateService;
use Tests\TestCase;

class TranslateModelAttributesJobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Insert via raw DB to bypass HasAiTranslations boot hooks.
     * RefreshDatabase does NOT wrap individual tests in transactions, so
     * DB::afterCommit fires on Eloquent create() and would call the real
     * GeminiService before the mock is invoked.
     */
    private function makeType(array $translations): TerrainType
    {
        $id = DB::table('fo_terrain_types')->insertGetId([
            'type' => json_encode($translations),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return TerrainType::find($id);
    }

    private function job(TerrainType $model, string $locale = 'nl'): TranslateModelAttributesJob
    {
        return new TranslateModelAttributesJob(TerrainType::class, $model->id, ['type'], $locale);
    }

    // ── Test 1: Traduce locales faltantes y marca complete ────────────────────

    public function test_translates_missing_locales_and_marks_complete(): void
    {
        $model = $this->makeType([
            'nl' => 'Sportveld',
            'en' => 'Sports Field',
            'fr' => 'Terrain de sport',
        ]);

        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')
            ->once()
            ->with('Sportveld', ['de'], null, [], 0)
            ->andReturn(['detected_locale' => 'nl', 'translations' => ['de' => 'Sportplatz']]);

        $this->job($model)->handle($gemini);

        $model->refresh();
        $this->assertSame('Sportplatz', $model->getTranslation('type', 'de', false));
        $this->assertSame('complete', $model->ai_translation_status);
    }

    // ── Test 2: Sin sourceText → salta atributo, status queda pending ─────────

    public function test_skips_attribute_when_source_text_is_empty(): void
    {
        $model = $this->makeType([]);

        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')->never();

        $this->job($model)->handle($gemini);

        $model->refresh();
        $this->assertSame('pending', $model->ai_translation_status);
    }

    // ── Test 3: Modelo no encontrado → sale sin excepción ────────────────────

    public function test_exits_silently_when_model_not_found(): void
    {
        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')->never();

        (new TranslateModelAttributesJob(TerrainType::class, 99999, ['type'], 'nl'))->handle($gemini);

        $this->assertTrue(true);
    }

    // ── Test 4: Gemini exception → failed state recorded, then rethrown for retry ──

    public function test_gemini_exception_is_recorded_as_failed_state_and_rethrown_for_retry(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')
            ->once()
            ->andThrow(new \Exception('Gemini API unavailable'));

        $thrown = null;
        try {
            $this->job($model)->handle($gemini);
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'The job must rethrow the provider failure for the queue retry.');
        $this->assertSame(\RuntimeException::class, $thrown::class);
        $this->assertSame('TranslateModelAttributesJob failed (Exception).', $thrown->getMessage());
        $this->assertNull($thrown->getPrevious());

        $model->refresh();
        $this->assertSame('pending', $model->ai_translation_status);

        foreach (['en', 'fr', 'de'] as $locale) {
            $state = app(TranslationStateService::class)->stateFor($model, 'type', $locale);
            $this->assertSame(TranslationState::STATUS_FAILED, $state?->status);
            $this->assertStringContainsString('Gemini API unavailable', (string) $state->error);
        }
    }

    // ── CLA-773 S5: the job logs the exception class and the attribute, never the message ──

    public function test_gemini_failure_is_logged_by_class_and_attribute_never_by_message(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')
            ->once()
            ->andThrow(new \Exception('secret-msg-xyz'));

        $logged = [];
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            Log::shouldReceive($level)->zeroOrMoreTimes()->andReturnUsing(function (...$arguments) use (&$logged): void {
                $logged[] = (string) json_encode($arguments);
            });
        }

        $thrown = null;
        try {
            $this->job($model)->handle($gemini);
        } catch (\RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'The job must rethrow the provider failure for the queue retry.');
        $this->assertSame(\RuntimeException::class, $thrown::class);
        $this->assertSame('TranslateModelAttributesJob failed (Exception).', $thrown->getMessage());
        $this->assertNull($thrown->getPrevious());

        $all = implode("\n", $logged);
        $this->assertStringContainsString('Exception', $all);
        $this->assertStringContainsString('attr=type', $all);
        $this->assertStringNotContainsString('secret-msg-xyz', $all);

        foreach (['en', 'fr', 'de'] as $locale) {
            $state = app(TranslationStateService::class)->stateFor($model->refresh(), 'type', $locale);
            $this->assertSame(TranslationState::STATUS_FAILED, $state?->status);
        }
    }

    // ── Test 5: Status pending si Gemini devuelve traducciones incompletas ─────

    public function test_status_is_pending_when_translation_result_is_incomplete(): void
    {
        $model = $this->makeType(['nl' => 'Sportveld', 'en' => 'Sports Field']);

        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')
            ->once()
            ->with('Sportveld', ['fr', 'de'], null, [], 0)
            ->andReturn([
                'detected_locale' => 'nl',
                'translations' => ['fr' => 'Terrain de sport'],
            ]);

        $this->job($model)->handle($gemini);

        $model->refresh();
        $this->assertSame('Terrain de sport', $model->getTranslation('type', 'fr', false));
        $this->assertSame('pending', $model->ai_translation_status);
    }

    // ── Test 6: Todos locales completos → status complete sin llamar Gemini ────

    public function test_marks_complete_without_gemini_call_when_all_locales_present(): void
    {
        $model = $this->makeType([
            'nl' => 'Sportveld',
            'en' => 'Sports Field',
            'fr' => 'Terrain de sport',
            'de' => 'Sportplatz',
        ]);

        $gemini = $this->mock(GeminiService::class);
        $gemini->expects('translateAndDetect')->never();

        $this->job($model)->handle($gemini);

        $model->refresh();
        $this->assertSame('complete', $model->ai_translation_status);
    }
}
