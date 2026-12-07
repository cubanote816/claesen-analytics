<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Intelligence\Models\AiModelPrice;
use Modules\Intelligence\Services\AiCostCalculator;
use Tests\TestCase;

/**
 * CLA-730: estimated cost per call from the price catalog (USD per 1M tokens).
 */
final class AiCostCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private function calc(): AiCostCalculator
    {
        return new AiCostCalculator;
    }

    private function at(string $date = '2026-11-20'): Carbon
    {
        return Carbon::parse($date);
    }

    public function test_gemini_input_includes_cached_tokens(): void
    {
        // gemini-2.5-flash: in 0.30, cached 0.03, out 2.50 per 1M.
        // (1_000_000 - 400_000) * 0.30 + 400_000 * 0.03 + 200_000 * 2.50 = 0.18 + 0.012 + 0.5
        $cost = $this->calc()->estimate('gemini', 'gemini-2.5-flash', 1_000_000, 200_000, 400_000, null, false, $this->at());

        $this->assertSame('0.692000', $cost);
    }

    public function test_anthropic_input_excludes_cache_and_adds_cache_write(): void
    {
        // claude-sonnet-5: in 2.00, cache read 0.20, cache write 2.50, out 10.00 per 1M.
        // 100_000*2 + 500_000*0.2 + 40_000*2.5 + 10_000*10 = 0.2 + 0.1 + 0.1 + 0.1
        $cost = $this->calc()->estimate('anthropic', 'claude-sonnet-5', 100_000, 10_000, 500_000, 40_000, false, $this->at());

        $this->assertSame('0.500000', $cost);
    }

    public function test_openai_input_includes_cached_tokens(): void
    {
        // gpt-5.4-nano: in 0.20, cached 0.02, out 1.25 per 1M.
        // (1_000_000-500_000)*0.2 + 500_000*0.02 + 100_000*1.25 = 0.1 + 0.01 + 0.125
        $cost = $this->calc()->estimate('openai', 'gpt-5.4-nano', 1_000_000, 100_000, 500_000, null, false, $this->at());

        $this->assertSame('0.235000', $cost);
    }

    public function test_it_is_exact_with_small_token_counts_and_rounds_half_up_to_six_decimals(): void
    {
        // 3 input tokens at 0.30/1M = 0.0000009 -> 0.000001; 1 token at 2.50/1M = 0.0000025 -> sum 0.0000034 -> 0.000003
        $cost = $this->calc()->estimate('gemini', 'gemini-2.5-flash', 3, 1, null, null, false, $this->at());

        $this->assertSame('0.000003', $cost);
    }

    public function test_longest_prefix_wins_and_dated_ids_match_their_base_model(): void
    {
        $calc = $this->calc();

        $this->assertSame('gemini-3.5-flash-lite', $calc->findPrice('gemini', 'gemini-3.5-flash-lite-001', $this->at())->model);
        $this->assertSame('gemini-3.5-flash', $calc->findPrice('gemini', 'gemini-3.5-flash-001', $this->at())->model);
        $this->assertSame('gpt-5.4-nano', $calc->findPrice('openai', 'gpt-5.4-nano-2026-03-17', $this->at())->model);
        $this->assertSame('gemini-3.5-flash', $calc->findPrice('gemini', 'gemini-3.5-flash', $this->at())->model);
        // No partial-word match: "gemini-3.5-flashy" is not "gemini-3.5-flash".
        $this->assertNull($calc->findPrice('gemini', 'gemini-3.5-flashy', $this->at()));
    }

    public function test_it_selects_the_price_effective_at_the_call_date(): void
    {
        $calc = $this->calc();

        $promo = $calc->findPrice('gemini', 'gemini-3.6-flash', $this->at('2026-12-01'));
        $standard = $calc->findPrice('gemini', 'gemini-3.6-flash', $this->at('2027-02-01'));

        $this->assertSame('0.825000', $promo->input_per_mtok);
        $this->assertSame('1.650000', $standard->input_per_mtok);
        $this->assertNull($calc->findPrice('gemini', 'gemini-3.6-flash', $this->at('2026-06-30')));
        $this->assertSame('1.650000', $calc->estimate('gemini', 'gemini-3.6-flash', 1_000_000, 0, null, null, false, $this->at('2027-02-01')));
        $this->assertSame('0.825000', $calc->estimate('gemini', 'gemini-3.6-flash', 1_000_000, 0, null, null, false, $this->at('2026-12-01')));
    }

    public function test_unknown_provider_or_model_or_missing_model_gives_null(): void
    {
        $calc = $this->calc();

        $this->assertNull($calc->estimate('mistral', 'gemini-2.5-flash', 10, 10, null, null, false, $this->at()));
        $this->assertNull($calc->estimate('gemini', 'unknown-model', 10, 10, null, null, false, $this->at()));
        $this->assertNull($calc->estimate('gemini', null, 10, 10, null, null, false, $this->at()));
    }

    public function test_null_token_counts_cost_zero(): void
    {
        $this->assertSame('0.000000', $this->calc()->estimate('gemini', 'gemini-2.5-flash', null, null, null, null, false, $this->at()));
    }

    public function test_a_cache_hit_costs_exactly_zero_when_a_price_exists(): void
    {
        $calc = $this->calc();

        $this->assertSame('0.000000', $calc->estimate('gemini', 'gemini-2.5-flash', 5000, 5000, null, null, true, $this->at()));
        $this->assertNull($calc->estimate('gemini', 'unknown-model', 5000, 5000, null, null, true, $this->at()));
    }

    public function test_cached_above_input_never_makes_the_cost_negative(): void
    {
        $cost = $this->calc()->estimate('gemini', 'gemini-2.5-flash', 100, 0, 500, null, false, $this->at());

        // input - cached clamped to 0; 500 cached * 0.03 / 1M = 0.000015
        $this->assertSame('0.000015', $cost);
    }

    public function test_a_missing_cached_rate_falls_back_to_the_input_rate(): void
    {
        AiModelPrice::query()->create([
            'provider' => 'openai', 'model' => 'test-model', 'input_per_mtok' => '2', 'output_per_mtok' => '4',
            'cached_input_per_mtok' => null, 'cache_write_per_mtok' => null,
            'effective_from' => '2026-01-01', 'source' => 'test',
        ]);

        $cost = $this->calc()->estimate('openai', 'test-model', 1_000_000, 0, 1_000_000, null, false, $this->at());

        $this->assertSame('2.000000', $cost);
    }

    public function test_the_migration_seeds_the_initial_catalog(): void
    {
        $nano = AiModelPrice::query()->where('provider', 'openai')->where('model', 'gpt-5.4-nano')->sole();
        $this->assertSame('0.200000', $nano->input_per_mtok);
        $this->assertSame('0.020000', $nano->cached_input_per_mtok);
        $this->assertSame('1.250000', $nano->output_per_mtok);
        $this->assertNull($nano->cache_write_per_mtok);
        $this->assertSame('2026-03-17', $nano->effective_from->toDateString());
        $this->assertSame('USD', $nano->currency);
        $this->assertSame('https://openai.com/index/introducing-gpt-5-4-mini-and-nano/ (checked 2026-11-20)', $nano->source);

        $sonnet = AiModelPrice::query()->where('model', 'claude-sonnet-5')->sole();
        $this->assertSame('2.500000', $sonnet->cache_write_per_mtok);
        $this->assertSame('0.200000', $sonnet->cached_input_per_mtok);

        $this->assertSame(2, AiModelPrice::query()->where('model', 'gemini-3.8-flash')->count());
        $this->assertSame(1, AiModelPrice::query()->where('model', 'gpt-image-2')->count());
        $this->assertSame(18, AiModelPrice::query()->count()); // 16 + gemini-2.5-pro and claude-haiku-5-5 (CLA-799)
    }

    public function test_rerunning_the_seed_does_not_duplicate_rows(): void
    {
        $before = AiModelPrice::query()->count();
        $migration = require base_path('Modules/Intelligence/database/migrations/2026_11_20_100000_create_ai_model_prices_table.php');

        $migration->seedCatalog();

        $this->assertSame($before, DB::table('ai_model_prices')->count());
    }
}
