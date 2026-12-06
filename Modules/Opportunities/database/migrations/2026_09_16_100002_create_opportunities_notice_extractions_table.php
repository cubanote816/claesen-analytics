<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_notice_extractions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_notice_id')
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->string('extractor', 32);
            $table->string('extractor_version', 16);
            $table->char('input_hash', 64);
            $table->string('status', 16);
            $table->json('claims')->nullable();
            $table->unsignedSmallInteger('dropped_claims_count')->default(0);
            $table->string('model_identifier', 128)->nullable();
            $table->char('response_sha256', 64)->nullable();
            $table->string('error_summary', 500)->nullable();
            $table->dateTime('extracted_at');
            $table->dateTime('created_at');
        });

        DB::statement(
            'ALTER TABLE opportunities_notice_extractions ADD CONSTRAINT opportunities_notice_extractions_status_allowed '.
            "CHECK (status IN ('succeeded', 'failed', 'unavailable'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_notice_extractions ADD CONSTRAINT opportunities_notice_extractions_claims_required_on_success '.
            "CHECK (status <> 'succeeded' OR claims IS NOT NULL)"
        );
        DB::statement(
            'ALTER TABLE opportunities_notice_extractions ADD CONSTRAINT opportunities_notice_extractions_error_required_on_failure '.
            "CHECK (status = 'succeeded' OR error_summary IS NOT NULL)"
        );

        // Virtual + unique instead of a plain unique(extractor, extractor_version,
        // input_hash): a failed/unavailable attempt must never block a later
        // retry with the same input, only a *succeeded* extraction acts as the
        // semantic cache. MySQL ignores NULLs in a unique index, so this key is
        // NULL (no uniqueness enforced) for every non-succeeded row.
        DB::statement(
            'ALTER TABLE opportunities_notice_extractions ADD COLUMN cache_key VARCHAR(115) '.
            "GENERATED ALWAYS AS (IF(status = 'succeeded', CONCAT(extractor, ':', extractor_version, ':', input_hash), NULL)) STORED"
        );
        DB::statement(
            'ALTER TABLE opportunities_notice_extractions ADD CONSTRAINT opportunities_notice_extractions_cache_key_unique UNIQUE (cache_key)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_notice_extractions');
    }
};
