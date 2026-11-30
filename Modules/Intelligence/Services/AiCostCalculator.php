<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Carbon\CarbonInterface;
use Modules\Intelligence\Models\AiModelPrice;

/**
 * CLA-730: estimated USD cost of one AI call from the `ai_model_prices` catalog.
 *
 * Arithmetic is integer only, no floats and no bcmath: every rate is read as
 * micro-USD per 1M tokens (6 decimals, as stored), so tokens x rate is an exact
 * integer in micro-USD x 1M. The sum is divided once by 1,000,000 and rounded
 * half up to micro-USD, so a result never drifts and always has 6 decimals.
 */
class AiCostCalculator
{
    private const PER_MTOK = 1_000_000;

    /**
     * Price effective at $at: provider equal, model equal or the longest
     * `<price.model>-` prefix of $model, latest `effective_from` <= $at.
     */
    public function findPrice(string $provider, ?string $model, CarbonInterface $at): ?AiModelPrice
    {
        if ($model === null || $model === '') {
            return null;
        }

        $best = null;

        $candidates = AiModelPrice::query()
            ->where('provider', $provider)
            ->whereDate('effective_from', '<=', $at->toDateString())
            ->get();

        foreach ($candidates as $price) {
            if ($model !== $price->model && ! str_starts_with($model, $price->model.'-')) {
                continue;
            }

            if (
                $best === null
                || strlen($price->model) > strlen($best->model)
                || (strlen($price->model) === strlen($best->model) && $price->effective_from->gt($best->effective_from))
            ) {
                $best = $price;
            }
        }

        return $best;
    }

    /**
     * @return string|null USD with 6 decimals, or null when the provider/model has no price.
     */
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
        $price = $this->findPrice($provider, $model, $at);

        if ($price === null) {
            return null;
        }

        if ($cacheHit) {
            return self::format(0); // served locally: no provider call
        }

        $input = max(0, $inputTokens ?? 0);
        $output = max(0, $outputTokens ?? 0);
        $cached = max(0, $cachedInputTokens ?? 0);
        $cacheWrite = max(0, $cacheWriteTokens ?? 0);

        $in = self::micro($price->input_per_mtok);
        $out = self::micro($price->output_per_mtok);
        $cachedRate = $price->cached_input_per_mtok === null ? $in : self::micro($price->cached_input_per_mtok);
        $writeRate = $price->cache_write_per_mtok === null ? $in : self::micro($price->cache_write_per_mtok);

        if ($provider === AiUsageRecorder::PROVIDER_ANTHROPIC) {
            // input_tokens exclude cache reads and writes.
            $sum = $input * $in + $cached * $cachedRate + $cacheWrite * $writeRate + $output * $out;
        } else {
            // Gemini and OpenAI: input_tokens include the cached ones.
            $sum = max(0, $input - $cached) * $in + $cached * $cachedRate + $output * $out;
        }

        return self::format(intdiv($sum + intdiv(self::PER_MTOK, 2), self::PER_MTOK));
    }

    /** "0.0275" / "0.027500" -> 27500 (micro-USD per 1M tokens). */
    private static function micro(string $decimal): int
    {
        [$whole, $frac] = array_pad(explode('.', $decimal, 2), 2, '');

        return (int) $whole * 1_000_000 + (int) str_pad(substr($frac, 0, 6), 6, '0');
    }

    private static function format(int $microUsd): string
    {
        return intdiv($microUsd, 1_000_000).'.'.str_pad((string) ($microUsd % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
