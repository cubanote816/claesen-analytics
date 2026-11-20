<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Illuminate\Support\Facades\Log;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;

/**
 * CLA-703: records one row per AI provider call. Synchronous on purpose (one
 * small insert) and it NEVER throws: a failed record must not break the AI
 * feature. Only usage metadata is stored, never prompts or responses.
 */
class AiUsageRecorder
{
    public const PROVIDER_GEMINI = 'gemini';

    public const PROVIDER_ANTHROPIC = 'anthropic';

    public const PROVIDER_OPENAI = 'openai';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_ERROR = 'error';

    public function record(
        string $provider,
        AiFeature $feature,
        ?string $model = null,
        string $status = self::STATUS_SUCCESS,
        ?int $inputTokens = null,
        ?int $outputTokens = null,
        ?int $cachedInputTokens = null,
        ?int $cacheWriteTokens = null,
        ?int $reasoningTokens = null,
        int $inputImages = 0,
        int $outputImages = 0,
        ?int $latencyMs = null,
        ?string $error = null,
        bool $cacheHit = false,
    ): void {
        try {
            $user = auth()->user();
            $cost = $this->estimateCost($provider, $model, $inputTokens, $outputTokens, $cachedInputTokens, $cacheWriteTokens, $cacheHit);

            AiUsageEvent::query()->create([
                'provider' => $provider,
                'model' => $model,
                'feature' => $feature,
                'module' => $feature->module(),
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'cached_input_tokens' => $cachedInputTokens,
                'cache_write_tokens' => $cacheWriteTokens,
                'reasoning_tokens' => $reasoningTokens,
                'estimated_cost' => $cost,
                'input_images' => $inputImages,
                'output_images' => $outputImages,
                'latency_ms' => $latencyMs,
                'status' => $status,
                'error' => $error === null ? null : mb_substr($error, 0, 255),
                'cache_hit' => $cacheHit,
                'user_id' => $user?->getAuthIdentifier(),
                // users.organization_id (adr-multi-organization D2): a plain attribute read, no query.
                'organization_id' => $user?->organization_id,
            ]);
        } catch (\Throwable $e) {
            try {
                // Class only: the message may echo provider content.
                Log::warning('AI usage event could not be recorded.', ['exception' => $e::class]);
            } catch (\Throwable) {
                // Logging itself failed (e.g. storage full): recording must still never throw.
            }
        }
    }

    /**
     * CLA-730: the cost is computed once, now, and stays fixed. A calculator
     * failure yields a null cost (fillable later with intelligence:ai-usage-reprice)
     * instead of losing the usage row.
     */
    private function estimateCost(string $provider, ?string $model, ?int $input, ?int $output, ?int $cached, ?int $cacheWrite, bool $cacheHit): ?string
    {
        try {
            return app(AiCostCalculator::class)->estimate($provider, $model, $input, $output, $cached, $cacheWrite, $cacheHit, now());
        } catch (\Throwable $e) {
            try {
                Log::warning('AI usage cost could not be estimated.', ['exception' => $e::class]);
            } catch (\Throwable) {
                // Logging failed: the row is still recorded without a cost.
            }

            return null;
        }
    }

    /**
     * Allowlisted summary for the `error` column: exception class basename plus
     * an optional fixed reason code. Never the exception message (it may echo content).
     */
    public static function describe(\Throwable $e, ?string $reason = null): string
    {
        return class_basename($e).($reason === null ? '' : ': '.$reason);
    }
}
