<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-746: one row per AI alert already sent, so `intelligence:ai-alerts` tells
 * the super_admins once per kind, provider and period (month, top-up or day).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_alert_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->string('kind', 32);
            $table->string('period_key', 32);
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['provider', 'kind', 'period_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_alert_deliveries');
    }
};
