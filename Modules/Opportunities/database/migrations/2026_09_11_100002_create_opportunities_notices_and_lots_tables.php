<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->foreignId('opportunity_source_id')
                ->constrained('opportunities_sources')
                ->restrictOnDelete();
            $table->foreignId('buyer_id')
                ->nullable()
                ->constrained('opportunities_buyers')
                ->restrictOnDelete();
            $table->string('external_notice_id', 255)->collation('utf8mb4_bin');
            $table->string('external_revision_id', 191)->nullable()->collation('utf8mb4_bin');
            $table->string('revision_scope_key', 191)
                ->collation('utf8mb4_bin')
                ->virtualAs("COALESCE(external_revision_id, '')");
            $table->string('ocid', 255)->nullable()->collation('utf8mb4_bin');
            $table->string('title', 1000)->nullable();
            $table->text('description')->nullable();
            $table->string('normalized_status', 32)->default('unknown');
            $table->string('source_status', 100)->nullable();
            $table->decimal('value_amount', 19, 4)->nullable();
            $table->char('value_currency', 3)->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('revised_at')->nullable();
            $table->dateTime('observed_at');
            $table->string('evidence_locator', 1024);
            $table->char('evidence_sha256', 64)->nullable();
            $table->dateTime('created_at');

            $table->unique(
                ['opportunity_source_id', 'opportunity_id', 'external_notice_id', 'revision_scope_key'],
                'opportunities_notices_source_opp_notice_revision_unique'
            );
            $table->unique(['id', 'opportunity_id'], 'opportunities_notices_id_opportunity_unique');
            $table->unique(['id', 'opportunity_source_id'], 'opportunities_notices_id_source_unique');
            $table->foreign(
                ['opportunity_id', 'opportunity_source_id'],
                'opportunities_notices_opp_source_consistency_fk'
            )->references(['id', 'opportunity_source_id'])->on('opportunities_opportunities');
            $table->foreign(
                ['buyer_id', 'opportunity_source_id'],
                'opportunities_notices_buyer_source_consistency_fk'
            )->references(['id', 'opportunity_source_id'])->on('opportunities_buyers');
        });

        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_external_notice_id_not_empty '.
            'CHECK (CHAR_LENGTH(external_notice_id) > 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_external_revision_id_not_empty '.
            'CHECK (external_revision_id IS NULL OR CHAR_LENGTH(external_revision_id) > 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_ocid_not_empty '.
            'CHECK (ocid IS NULL OR CHAR_LENGTH(ocid) > 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_value_amount_non_negative '.
            'CHECK (value_amount IS NULL OR value_amount >= 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_currency_shape '.
            "CHECK (value_currency IS NULL OR REGEXP_LIKE(value_currency, '^[A-Z]{3}$', 'c'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_revised_not_before_published '.
            'CHECK (published_at IS NULL OR revised_at IS NULL OR revised_at >= published_at)'
        );

        Schema::create('opportunities_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->foreignId('opportunity_source_id')
                ->constrained('opportunities_sources')
                ->restrictOnDelete();
            $table->string('external_lot_id', 255)->collation('utf8mb4_bin');
            $table->dateTime('first_observed_at');
            $table->dateTime('last_observed_at');
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['opportunity_source_id', 'opportunity_id', 'external_lot_id'],
                'opportunities_lots_source_opportunity_external_unique'
            );
            $table->unique(['id', 'opportunity_id'], 'opportunities_lots_id_opportunity_unique');
            $table->foreign(
                ['opportunity_id', 'opportunity_source_id'],
                'opportunities_lots_opp_source_consistency_fk'
            )->references(['id', 'opportunity_source_id'])->on('opportunities_opportunities');
        });

        DB::statement(
            'ALTER TABLE opportunities_lots ADD CONSTRAINT opportunities_lots_external_lot_id_not_empty '.
            'CHECK (CHAR_LENGTH(external_lot_id) > 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_lots ADD CONSTRAINT opportunities_lots_observed_order '.
            'CHECK (last_observed_at >= first_observed_at)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_lots');
        Schema::dropIfExists('opportunities_notices');
    }
};
