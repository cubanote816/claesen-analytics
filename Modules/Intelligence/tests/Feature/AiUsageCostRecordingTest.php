<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiCostCalculator;
use Modules\Intelligence\Services\AiUsageRecorder;
use Tests\TestCase;

/**
 * CLA-730: the cost is computed when the call is recorded, and a cost failure
 * never drops the usage row.
 */
final class AiUsageCostRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_priced_gemini_call_gets_its_estimated_cost(): void
    {
        app(AiUsageRecorder::class)->record(
            provider: 'gemini',
            feature: AiFeature::Translation,
            model: 'gemini-2.5-flash',
            inputTokens: 1_000_000,
            outputTokens: 200_000,
            cachedInputTokens: 400_000,
        );

        $this->assertSame('0.692000', AiUsageEvent::query()->sole()->estimated_cost);
    }

    public function test_a_cache_hit_row_costs_zero(): void
    {
        app(AiUsageRecorder::class)->record('gemini', AiFeature::Translation, 'gemini-2.5-flash', cacheHit: true);

        $this->assertSame('0.000000', AiUsageEvent::query()->sole()->estimated_cost);
    }

    public function test_a_model_without_a_price_gets_a_null_cost(): void
    {
        app(AiUsageRecorder::class)->record('gemini', AiFeature::Translation, 'no-such-model', inputTokens: 100);

        $this->assertNull(AiUsageEvent::query()->sole()->estimated_cost);
    }

    public function test_a_throwing_calculator_still_inserts_the_row_with_a_null_cost(): void
    {
        $this->app->instance(AiCostCalculator::class, new class extends AiCostCalculator
        {
            public function estimate(
                string $provider,
                ?string $model,
                ?int $inputTokens,
                ?int $outputTokens,
                ?int $cachedInputTokens,
                ?int $cacheWriteTokens,
                bool $cacheHit,
                CarbonInterface $at,
            ): ?string {
                throw new \RuntimeException('boom');
            }
        });

        app(AiUsageRecorder::class)->record('gemini', AiFeature::Translation, 'gemini-2.5-flash', inputTokens: 10);

        $event = AiUsageEvent::query()->sole();
        $this->assertSame(10, $event->input_tokens);
        $this->assertNull($event->estimated_cost);
    }
}
