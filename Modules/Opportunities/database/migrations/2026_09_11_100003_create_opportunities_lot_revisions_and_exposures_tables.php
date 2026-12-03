<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_lot_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->foreignId('opportunity_lot_id')
                ->constrained('opportunities_lots')
                ->restrictOnDelete();
            $table->foreignId('opportunity_notice_id')
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->string('title', 1000)->nullable();
            $table->text('description')->nullable();
            $table->string('normalized_status', 32)->default('unknown');
            $table->string('source_status', 100)->nullable();
            $table->decimal('value_amount', 19, 4)->nullable();
            $table->char('value_currency', 3)->nullable();
            $table->dateTime('created_at');

            $table->unique(
                ['opportunity_notice_id', 'opportunity_lot_id'],
                'opportunities_lot_revisions_notice_lot_unique'
            );
            $table->foreign(
                ['opportunity_lot_id', 'opportunity_id'],
                'opportunities_lot_revisions_lot_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_lots');
            $table->foreign(
                ['opportunity_notice_id', 'opportunity_id'],
                'opportunities_lot_revisions_notice_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_notices');
        });

        DB::statement(
            'ALTER TABLE opportunities_lot_revisions ADD CONSTRAINT opportunities_lot_revisions_value_amount_non_negative '.
            'CHECK (value_amount IS NULL OR value_amount >= 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_lot_revisions ADD CONSTRAINT opportunities_lot_revisions_currency_shape '.
            "CHECK (value_currency IS NULL OR REGEXP_LIKE(value_currency, '^[A-Z]{3}$', 'c'))"
        );

        Schema::create('opportunities_exposures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->foreignId('opportunity_notice_id')
                ->nullable()
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->foreignId('opportunity_lot_id')
                ->nullable()
                ->constrained('opportunities_lots')
                ->restrictOnDelete();
            $table->string('context_type', 32);
            $table->string('context_key', 191)->collation('utf8mb4_bin');
            $table->unsignedInteger('ranking_position')->nullable();
            $table->dateTime('exposed_at');
            $table->dateTime('created_at');

            $table->unique(
                ['context_type', 'context_key', 'opportunity_id'],
                'opportunities_exposures_context_opportunity_unique'
            );
            $table->unique(['id', 'opportunity_id'], 'opportunities_exposures_id_opportunity_unique');
            $table->foreign(
                ['opportunity_notice_id', 'opportunity_id'],
                'opportunities_exposures_notice_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_notices');
            $table->foreign(
                ['opportunity_lot_id', 'opportunity_id'],
                'opportunities_exposures_lot_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_lots');
        });

        DB::statement(
            'ALTER TABLE opportunities_exposures ADD CONSTRAINT opportunities_exposures_ranking_position_positive '.
            'CHECK (ranking_position IS NULL OR ranking_position >= 1)'
        );
        DB::statement(
            'ALTER TABLE opportunities_exposures ADD CONSTRAINT opportunities_exposures_context_type_allowed '.
            "CHECK (context_type IN ('digest', 'review_queue'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_exposures');
        Schema::dropIfExists('opportunities_lot_revisions');
    }
};
