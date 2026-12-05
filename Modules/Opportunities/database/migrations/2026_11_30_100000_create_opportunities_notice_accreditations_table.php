<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-750 (S3) — the erkenning (contractor accreditation: category + class) a
 * BOSA publication requires, from `dossier.accreditations` (a map of category
 * code to required class, e.g. {"P1": 3}).
 *
 * Why a table and not a column on `opportunities_notices`: that table is
 * append-only, and the data must be written for notices that already exist (a
 * re-fetch backfills). Same reasoning as `opportunities_works_awards`
 * (CLA-612): "tabla aparte por el invariante existente, no por estilo".
 *
 * One row per (notice, category). Whether several categories on one
 * publication are cumulative or alternatives is unverified, so nothing here
 * encodes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_notice_accreditations', function (Blueprint $table) {
            $table->id();

            // restrictOnDelete, like opportunities_works_awards: history is
            // never cascaded away.
            // The FK is named explicitly: the generated name
            // (opportunities_notice_accreditations_opportunity_notice_id_foreign)
            // is 67 characters, over MySQL's 64.
            $table->unsignedBigInteger('opportunity_notice_id');
            $table->foreign('opportunity_notice_id', 'opportunities_notice_accreditations_notice_fk')
                ->references('id')
                ->on('opportunities_notices')
                ->restrictOnDelete();

            $table->string('category', 16);
            $table->unsignedSmallInteger('class');
            $table->dateTime('observed_at');
            $table->dateTime('created_at');

            // Named explicitly: generated names run past MySQL's 64-character
            // identifier limit (CLA-410, CLA-419, CLA-565, CLA-612).
            $table->unique(['opportunity_notice_id', 'category'], 'opportunities_notice_accreditations_unique');
        });

        // `class` is a reserved word in some contexts: quote it. REGEXP_LIKE
        // with the 'c' flag is case-sensitive; plain REGEXP would follow the
        // case-insensitive column collation and accept 'p1'.
        DB::statement(
            'ALTER TABLE opportunities_notice_accreditations ADD CONSTRAINT opportunities_notice_accreditations_category_check '.
            "CHECK (REGEXP_LIKE(category, '^[A-Z0-9]+$', 'c'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_notice_accreditations ADD CONSTRAINT opportunities_notice_accreditations_class_check '.
            'CHECK (`class` BETWEEN 1 AND 8)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_notice_accreditations');
    }
};
