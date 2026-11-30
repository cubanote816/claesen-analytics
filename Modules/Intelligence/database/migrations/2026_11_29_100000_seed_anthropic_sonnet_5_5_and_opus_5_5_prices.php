<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CLA-714 x CLA-702: prices for the Anthropic models the AI providers page can
 * pick, read from the official page on 2026-11-29. USD per 1M tokens.
 * `claude-haiku-5-5` and `gemini-2.5-pro` are intentionally NOT seeded: no
 * verified price, so their cost stays null (shown as incomplete) until a
 * super_admin enters it on the AI Usage & Costs page.
 *
 * Idempotent: the unique key (provider, model, effective_from) makes a re-run a no-op.
 */
return new class extends Migration
{
    private const CHECKED = ' (checked 2026-11-29)';

    public function up(): void
    {
        $now = now();
        $source = 'https://www.anthropic.com/claude-sonnet-5-5'.self::CHECKED;

        // [model, input, cache read, cache write, output]
        $catalog = [
            ['claude-sonnet-5-5', '2.00', '0.10', '2.50', '10.00'],
            ['claude-opus-5-5', '4.00', '0.20', '5.00', '20.00'],
        ];

        DB::table('ai_model_prices')->insertOrIgnore(array_map(fn (array $r): array => [
            'provider' => 'anthropic',
            'model' => $r[0],
            'input_per_mtok' => $r[1],
            'cached_input_per_mtok' => $r[2],
            'cache_write_per_mtok' => $r[3],
            'output_per_mtok' => $r[4],
            'currency' => 'USD',
            'effective_from' => '2026-09-28',
            'source' => $source,
            'created_at' => $now,
            'updated_at' => $now,
        ], $catalog));
    }

    public function down(): void
    {
        DB::table('ai_model_prices')
            ->where('provider', 'anthropic')
            ->whereIn('model', ['claude-sonnet-5-5', 'claude-opus-5-5'])
            ->where('effective_from', '2026-09-28')
            ->delete();
    }
};
