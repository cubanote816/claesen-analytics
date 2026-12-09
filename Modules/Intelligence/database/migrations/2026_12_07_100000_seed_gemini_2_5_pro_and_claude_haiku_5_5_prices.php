<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CLA-799 x CLA-702: prices for `gemini-2.5-pro` (Vertex) and `claude-haiku-5-5`
 * (Anthropic), the two models the AI providers page offers that had no row, so
 * their usage was recorded with a null cost. USD per 1M tokens, base tier only;
 * the higher-volume tiers are named in `source`. Gemini output includes thinking.
 * After deploy, `intelligence:ai-usage-reprice` fills the earlier null costs.
 *
 * Idempotent: the unique key (provider, model, effective_from) makes a re-run a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // [provider, model, input, cache read, cache write, output, effective_from, source]
        $catalog = [
            ['gemini', 'gemini-2.5-pro', '1.25', '0.125', null, '10.00', '2026-01-01',
                'https://cloud.google.com/vertex-ai/generative-ai/pricing (base tier, prompts <= 200k tokens; checked 2026-12-07)'],
            ['anthropic', 'claude-haiku-5-5', '0.10', '0.01', '0.125', '0.50', '2026-10-07',
                'https://platform.claude.com/docs/en/about-claude/pricing (base tier, prompts <= 100k tokens; checked 2026-12-07)'],
        ];

        DB::table('ai_model_prices')->insertOrIgnore(array_map(fn (array $r): array => [
            'provider' => $r[0],
            'model' => $r[1],
            'input_per_mtok' => $r[2],
            'cached_input_per_mtok' => $r[3],
            'cache_write_per_mtok' => $r[4],
            'output_per_mtok' => $r[5],
            'currency' => 'USD',
            'effective_from' => $r[6],
            'source' => $r[7],
            'created_at' => $now,
            'updated_at' => $now,
        ], $catalog));
    }

    public function down(): void
    {
        foreach ([['gemini', 'gemini-2.5-pro', '2026-01-01'], ['anthropic', 'claude-haiku-5-5', '2026-10-07']] as [$provider, $model, $from]) {
            DB::table('ai_model_prices')
                ->where('provider', $provider)->where('model', $model)->where('effective_from', $from)
                ->delete();
        }
    }
};
