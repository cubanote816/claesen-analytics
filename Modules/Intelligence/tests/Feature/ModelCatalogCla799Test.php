<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Intelligence\Exceptions\TextGenerationException;
use Modules\Intelligence\Models\AiTaskSetting;
use Modules\Intelligence\Services\AiCostCalculator;
use Modules\Intelligence\TextGeneration\AiTaskSettingsService;
use Modules\Intelligence\TextGeneration\TextGenerationManager;
use Tests\TestCase;

/**
 * CLA-799 (S2, S3): the shipped Gemini list holds only models that exist in
 * europe-west1, and the missing prices are seeded idempotently. Uses the real
 * config, not an overridden one.
 */
final class ModelCatalogCla799Test extends TestCase
{
    use RefreshDatabase;

    private const REMOVED = 'gemini-3.5-flash-lite';

    public function test_the_region_missing_model_is_not_selectable(): void
    {
        $this->assertNotContains(self::REMOVED, AiTaskSettingsService::models('gemini'));
        $this->assertContains('gemini-2.5-flash', AiTaskSettingsService::models('gemini'));
        $this->assertContains('gemini-2.5-pro', AiTaskSettingsService::models('gemini'));
        $this->assertNotSame(self::REMOVED, config('intelligence.ai.default.model'));
    }

    public function test_it_cannot_be_saved(): void
    {
        $this->expectException(TextGenerationException::class);

        try {
            app(AiTaskSettingsService::class)->save('lead_summary', 'gemini', self::REMOVED, null);
        } finally {
            $this->assertSame(0, AiTaskSetting::query()->count());
        }
    }

    public function test_the_manager_refuses_it_for_the_connection_test(): void
    {
        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessage('Model "'.self::REMOVED.'" is not allowed for provider "gemini"');

        app(TextGenerationManager::class)->test('gemini', self::REMOVED);
    }

    public function test_a_row_already_storing_it_fails_closed_with_a_clear_message(): void
    {
        AiTaskSetting::query()->create(['task' => 'lead_summary', 'provider' => 'gemini', 'model' => self::REMOVED]);

        $this->expectException(TextGenerationException::class);
        $this->expectExceptionMessage('Model "'.self::REMOVED.'" is not allowed for provider "gemini"');

        app(TextGenerationManager::class)->resolve('lead_summary');
    }

    public function test_the_price_migration_prices_both_models_and_a_rerun_is_a_no_op(): void
    {
        $migration = require base_path('Modules/Intelligence/database/migrations/2026_12_07_100000_seed_gemini_2_5_pro_and_claude_haiku_5_5_prices.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('ai_model_prices')->where('model', 'gemini-2.5-pro')->count());
        $this->assertSame(1, DB::table('ai_model_prices')->where('model', 'claude-haiku-5-5')->count());

        $calc = new AiCostCalculator;
        $at = Carbon::parse('2026-12-07');

        // 1M in (200k cached) + 100k out: 800k*1.25 + 200k*0.125 + 100k*10 = 1 + 0.025 + 1
        $this->assertSame('2.025000', $calc->estimate('gemini', 'gemini-2.5-pro', 1_000_000, 100_000, 200_000, null, false, $at));
        // 100k in + 10k out, 500k cache read, 40k cache write: 0.01 + 0.005 + 0.005 + 0.005
        $this->assertSame('0.025000', $calc->estimate('anthropic', 'claude-haiku-5-5', 100_000, 10_000, 500_000, 40_000, false, $at));
    }
}
