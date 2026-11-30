<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CLA-712: latest engagement score per prospect, recomputed by mailing:score-engagement. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailing_engagement_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->unique()->constrained('prospects_prospects')->cascadeOnDelete();
            $table->decimal('score', 8, 2)->index();
            $table->json('reasons');
            $table->json('signals');
            $table->string('rules_version', 20);
            $table->timestamp('computed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailing_engagement_scores');
    }
};
