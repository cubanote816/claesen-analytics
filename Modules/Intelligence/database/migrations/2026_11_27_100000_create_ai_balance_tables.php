<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-738: money available per AI provider, entered by hand (no provider API
 * exposes the remaining balance). `ai_credit_topups` is prepaid credit
 * (Anthropic, OpenAI), `ai_provider_budgets` is the monthly budget of postpaid
 * Google, and `ai_exchange_rates` holds the dated EUR/USD rate used to show
 * every amount in EUR (odd/tasks/ai-observability.md, S9 and L14). Editing
 * them from the UI ships with F4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credit_topups', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32); // gemini | anthropic | openai
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3); // EUR | USD
            $table->date('purchased_at');
            $table->date('expires_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['provider', 'purchased_at']);
        });

        Schema::create('ai_provider_budgets', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->decimal('monthly_amount', 12, 2);
            $table->char('currency', 3); // EUR | USD
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['provider', 'effective_from']);
        });

        Schema::create('ai_exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('base', 3)->default('EUR');
            $table->char('quote', 3)->default('USD');
            $table->decimal('rate', 12, 6); // 1 base = rate quote
            $table->date('effective_from');
            $table->string('source', 255);
            $table->timestamps();

            $table->unique(['base', 'quote', 'effective_from']);
        });

        $now = now();

        DB::table('ai_exchange_rates')->insertOrIgnore([[
            'base' => 'EUR',
            'quote' => 'USD',
            'rate' => '1.095700',
            'effective_from' => '2026-11-27',
            'source' => 'ECB euro reference rate 2026-11-27 (dpa-AFX/BTA report)',
            'created_at' => $now,
            'updated_at' => $now,
        ]]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_exchange_rates');
        Schema::dropIfExists('ai_provider_budgets');
        Schema::dropIfExists('ai_credit_topups');
    }
};
