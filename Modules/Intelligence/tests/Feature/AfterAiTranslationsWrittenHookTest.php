<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Models\TerrainType;
use Modules\Intelligence\Jobs\TranslateModelAttributesJob;
use Modules\Intelligence\Services\GeminiService;
use Tests\TestCase;

/**
 * Optional, additive hook: a model that defines afterAiTranslationsWritten() hears about the
 * locales the job wrote; a model without it behaves exactly as before.
 */
final class AfterAiTranslationsWrittenHookTest extends TestCase
{
    use RefreshDatabase;

    private function insertType(): int
    {
        return DB::table('fo_terrain_types')->insertGetId([
            'type' => json_encode(['nl' => 'Sportveld', 'en' => 'Sports Field', 'fr' => 'Terrain']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function gemini(): GeminiService
    {
        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()
            ->andReturn(['detected_locale' => 'nl', 'translations' => ['de' => 'Sportplatz']]);

        return $gemini;
    }

    public function test_a_model_without_the_hook_is_translated_as_before(): void
    {
        $id = $this->insertType();

        (new TranslateModelAttributesJob(TerrainType::class, $id, ['type'], 'nl'))->handle($this->gemini());

        $this->assertSame('Sportplatz', TerrainType::find($id)->getTranslation('type', 'de', false));
        $this->assertFalse(method_exists(TerrainType::class, 'afterAiTranslationsWritten'));
    }

    public function test_a_model_with_the_hook_receives_the_written_locales_once(): void
    {
        $id = $this->insertType();
        HookedTerrainType::$calls = [];

        (new TranslateModelAttributesJob(HookedTerrainType::class, $id, ['type'], 'nl'))->handle($this->gemini());

        $this->assertSame([['type' => ['de']]], HookedTerrainType::$calls);
    }

    public function test_the_hook_is_not_called_when_nothing_was_written(): void
    {
        $id = DB::table('fo_terrain_types')->insertGetId([
            'type' => json_encode(['nl' => 'A', 'en' => 'B', 'fr' => 'C', 'de' => 'D']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        HookedTerrainType::$calls = [];
        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->never();

        (new TranslateModelAttributesJob(HookedTerrainType::class, $id, ['type'], 'nl'))->handle($gemini);

        $this->assertSame([], HookedTerrainType::$calls);
    }

    public function test_the_hook_is_not_called_when_the_provider_throws(): void
    {
        $id = $this->insertType();
        HookedTerrainType::$calls = [];
        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()->andThrow(new \RuntimeException('provider down'));

        try {
            (new TranslateModelAttributesJob(HookedTerrainType::class, $id, ['type'], 'nl'))->handle($gemini);
        } catch (\Throwable) {
            // the job may rethrow so the queue retries; only the hook matters here
        }

        $this->assertSame([], HookedTerrainType::$calls);
    }

    public function test_the_hook_is_not_called_when_the_provider_returns_nothing(): void
    {
        $id = $this->insertType();
        HookedTerrainType::$calls = [];
        $gemini = $this->mock(GeminiService::class);
        $gemini->shouldReceive('translateAndDetect')->once()
            ->andReturn(['detected_locale' => 'nl', 'translations' => []]);

        (new TranslateModelAttributesJob(HookedTerrainType::class, $id, ['type'], 'nl'))->handle($gemini);

        $this->assertSame([], HookedTerrainType::$calls);
    }
}

class HookedTerrainType extends TerrainType
{
    /** @var array<int, array<string, array<int, string>>> */
    public static array $calls = [];

    /** @param array<string, array<int, string>> $locales attribute => locales written */
    public function afterAiTranslationsWritten(array $locales): void
    {
        self::$calls[] = $locales;
    }
}
