<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_source_id')
                ->constrained('opportunities_sources')
                ->restrictOnDelete();
            $table->string('external_process_id', 255)->nullable()->collation('utf8mb4_bin');
            $table->string('ocid', 255)->nullable()->collation('utf8mb4_bin');
            $table->dateTime('first_observed_at');
            $table->dateTime('last_observed_at');
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['opportunity_source_id', 'external_process_id'], 'opportunities_opp_source_external_process_unique');
            $table->unique(['opportunity_source_id', 'ocid'], 'opportunities_opp_source_ocid_unique');
            $table->unique(['id', 'opportunity_source_id'], 'opportunities_opp_id_source_unique');
        });

        DB::statement(
            'ALTER TABLE opportunities_opportunities ADD CONSTRAINT opportunities_opp_external_process_id_not_empty '.
            'CHECK (external_process_id IS NULL OR CHAR_LENGTH(external_process_id) > 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_opportunities ADD CONSTRAINT opportunities_opp_ocid_not_empty '.
            'CHECK (ocid IS NULL OR CHAR_LENGTH(ocid) > 0)'
        );
        DB::statement(
            'ALTER TABLE opportunities_opportunities ADD CONSTRAINT opportunities_opp_observed_order '.
            'CHECK (last_observed_at >= first_observed_at)'
        );

        Schema::create('opportunities_buyers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_source_id')
                ->constrained('opportunities_sources')
                ->restrictOnDelete();
            $table->string('external_buyer_id', 255)->collation('utf8mb4_bin');
            $table->string('display_name', 255)->nullable();
            $table->string('evidence_locator', 1024);
            $table->char('evidence_sha256', 64)->nullable();
            $table->dateTime('observed_at');
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['opportunity_source_id', 'external_buyer_id'], 'opportunities_buyers_source_external_unique');
            $table->unique(['id', 'opportunity_source_id'], 'opportunities_buyers_id_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_buyers');
        Schema::dropIfExists('opportunities_opportunities');
    }
};
