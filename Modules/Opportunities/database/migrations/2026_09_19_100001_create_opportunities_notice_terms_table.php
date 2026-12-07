<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_notice_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_notice_id')
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->string('procedure_code', 64)->nullable();
            $table->char('notice_language', 3)->nullable();
            $table->json('submission_languages')->nullable();

            // Tri-state on purpose: true, false, or NULL when the source XML
            // carries no RequiredFinancialGuarantee element at all. "Not
            // stated" is not "not required" (observed absent in 5863-2025).
            $table->boolean('tender_guarantee_required')->nullable();

            $table->json('award_criteria')->nullable();
            $table->json('tenderer_requirements')->nullable();
            $table->json('document_references')->nullable();
            $table->unsignedSmallInteger('lot_count')->default(0);
            $table->char('source_sha256', 64);
            $table->dateTime('parsed_at');
            $table->dateTime('created_at');

            // Named explicitly: the auto-generated name would exceed MySQL's
            // 64-character identifier limit, the same trap CLA-410 and CLA-419
            // already hit on this module.
            $table->unique(
                ['opportunity_notice_id', 'source_sha256'],
                'opportunities_notice_terms_notice_source_unique'
            );
        });

        DB::statement(
            'ALTER TABLE opportunities_notice_terms ADD CONSTRAINT opportunities_notice_terms_notice_language_shape '.
            "CHECK (notice_language IS NULL OR REGEXP_LIKE(notice_language, '^[A-Z]{3}$', 'c'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_notice_terms');
    }
};
