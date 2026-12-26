<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-703: one row per AI provider call (Gemini, Anthropic, OpenAI) with its
 * usage metadata, so an admin page can show usage per provider, model and
 * feature.
 *
 * Prompts and responses are NEVER stored: there is deliberately no column for
 * them. `output_tokens` is every billed output token (Gemini: candidates +
 * thoughts); `reasoning_tokens` is the informative subset when the provider
 * reports it. `estimated_cost` stays null until the price catalog (F2) fills it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32); // gemini | anthropic | openai
            $table->string('model')->nullable();
            $table->string('feature', 64); // Modules\Intelligence\Enums\AiFeature value
            $table->string('module', 32)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('cached_input_tokens')->nullable();
            $table->unsignedInteger('cache_write_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->unsignedSmallInteger('input_images')->default(0);
            $table->unsignedSmallInteger('output_images')->default(0);
            $table->decimal('estimated_cost', 12, 6)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('status', 16); // success | error
            $table->string('error', 255)->nullable();
            $table->boolean('cache_hit')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('organization_id')->references('id')->on('organizations')->nullOnDelete();

            $table->index(['provider', 'created_at']);
            $table->index(['feature', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_events');
    }
};
