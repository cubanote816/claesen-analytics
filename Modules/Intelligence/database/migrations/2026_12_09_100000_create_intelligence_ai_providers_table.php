<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CLA-811: stores OpenAI-compatible (and future) providers registered from the UI. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intelligence_ai_providers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('driver');
            $table->string('base_url');
            $table->string('api_key_env_var');
            $table->json('models');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_ai_providers');
    }
};
