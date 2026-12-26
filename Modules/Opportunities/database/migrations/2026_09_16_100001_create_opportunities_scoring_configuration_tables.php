<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_scoring_parameters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->collation('utf8mb4_bin');
            $table->json('value');
            $table->string('origin', 16);
            $table->string('note', 2000)->nullable();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id_snapshot')->nullable();
            $table->dateTime('effective_from');
            $table->dateTime('created_at');

            $table->index(['key', 'effective_from', 'id'], 'opportunities_scoring_parameters_current_lookup');
        });

        DB::statement(
            'ALTER TABLE opportunities_scoring_parameters ADD CONSTRAINT opportunities_scoring_parameters_origin_allowed '.
            "CHECK (origin IN ('seed', 'backoffice', 'system'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_scoring_parameters ADD CONSTRAINT opportunities_scoring_parameters_actor_required '.
            "CHECK (origin = 'seed' OR actor_user_id_snapshot IS NOT NULL)"
        );

        Schema::create('opportunities_cost_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->json('lines');
            $table->string('rationale', 2000)->nullable();
            $table->string('evidence_locator', 1024)->nullable();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id_snapshot');
            $table->dateTime('assessed_at');
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        // Dropping the whole table also drops its CHECK constraints; unlike
        // CLA-411's migration, no column survives here that would require
        // dropping a CHECK first.
        Schema::dropIfExists('opportunities_cost_assessments');
        Schema::dropIfExists('opportunities_scoring_parameters');
    }
};
