<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-730: price catalog per provider/model with an effective date, used to
 * estimate the cost of each row in `ai_usage_events` when it is recorded.
 *
 * All prices are USD per 1M tokens. `model` matches a call's model either
 * exactly or as the longest prefix followed by "-" (so `gpt-5.4-nano` prices
 * `gpt-5.4-nano-2026-03-17`). The initial catalog was read from the official
 * pages on 2026-11-20 (odd/tasks/ai-observability.md, L10); `source` keeps the
 * page. Editing prices from the UI ships with F4.
 */
return new class extends Migration
{
    private const CHECKED = ' (checked 2026-11-20)';

    public function up(): void
    {
        Schema::create('ai_model_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32); // gemini | anthropic | openai
            $table->string('model', 128);
            $table->decimal('input_per_mtok', 12, 6);
            $table->decimal('output_per_mtok', 12, 6);
            $table->decimal('cached_input_per_mtok', 12, 6)->nullable();
            $table->decimal('cache_write_per_mtok', 12, 6)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->date('effective_from');
            $table->string('source', 255);
            $table->timestamps();

            $table->unique(['provider', 'model', 'effective_from']);
        });

        $this->seedCatalog();
    }

    /**
     * Idempotent: the unique key (provider, model, effective_from) makes a re-run a no-op.
     */
    public function seedCatalog(): void
    {
        $now = now();
        $vertex = 'https://cloud.google.com/vertex-ai/generative-ai/pricing'.self::CHECKED;

        // [provider, model, input, cached, cache_write, output, effective_from, source]
        $catalog = [
            ['gemini', 'gemini-2.5-flash', '0.30', '0.03', null, '2.50', '2026-01-01', $vertex],
            ['gemini', 'gemini-2.5-flash-lite', '0.10', '0.01', null, '0.40', '2026-01-01', $vertex],
            ['gemini', 'gemini-3.5-flash', '1.65', '0.165', null, '9.90', '2026-07-01', $vertex],
            ['gemini', 'gemini-3.5-flash-lite', '0.33', '0.033', null, '2.75', '2026-07-01', $vertex],
            ['gemini', 'gemini-3.1-flash-lite', '0.275', '0.0275', null, '1.65', '2026-07-01', $vertex],
            ['anthropic', 'claude-sonnet-5', '2.00', '0.20', '2.50', '10.00', '2026-06-30', 'https://www.anthropic.com/news/claude-sonnet-5'.self::CHECKED],
            ['openai', 'gpt-5.4-nano', '0.20', '0.02', null, '1.25', '2026-03-17', 'https://openai.com/index/introducing-gpt-5-4-mini-and-nano/'.self::CHECKED],
            // Input is priced at the image rate (8.00; text is 5.00): the edit call is dominated by 7 reference images.
            ['openai', 'gpt-image-2', '8.00', '2.00', null, '30.00', '2026-04-21', 'https://developers.openai.com/api/docs/pricing (image input priced at image rate; text input is 5.00)'.self::CHECKED],
        ];

        // Gemini 3.6-3.8 Flash: promo until 2026-12-31, standard from 2027-01-01.
        foreach (['gemini-3.6-flash', 'gemini-3.7-flash', 'gemini-3.8-flash'] as $model) {
            $catalog[] = ['gemini', $model, '0.825', '0.0825', null, '4.125', '2026-07-01', $vertex];
            $catalog[] = ['gemini', $model, '1.65', '0.165', null, '8.25', '2027-01-01', $vertex];
        }

        $rows = array_map(fn (array $r): array => [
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
        ], $catalog);

        DB::table('ai_model_prices')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_model_prices');
    }
};
