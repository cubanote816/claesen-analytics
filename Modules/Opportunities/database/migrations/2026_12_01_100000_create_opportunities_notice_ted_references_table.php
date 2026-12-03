<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-753 T1a — the TED publication numbers a BOSA publication's detail names
 * (`versions[].notice.publicationId`, e.g. "381782-2026").
 *
 * The BOSA connector already fetches that detail for the TED dedupe (CLA-727
 * S3) and threw the numbers away; the management page needs them to tell a
 * contract that is only on BOSA from one that is also on TED. A notice with
 * no row here is "only on BOSA" by BOSA's own account (the `tedPublished`
 * flag is unreliable, CLA-716).
 *
 * A table and not a column: `opportunities_notices` is append-only and a
 * re-fetch must backfill notices that already exist (same reasoning as the
 * CLA-750 accreditations and CLA-612 works awards).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_notice_ted_references', function (Blueprint $table) {
            $table->id();

            // restrictOnDelete: history is never cascaded away. Named
            // explicitly: the generated name runs past MySQL's 64 characters.
            $table->unsignedBigInteger('opportunity_notice_id');
            $table->foreign('opportunity_notice_id', 'opportunities_notice_ted_refs_notice_fk')
                ->references('id')
                ->on('opportunities_notices')
                ->restrictOnDelete();

            $table->string('publication_number', 16);
            $table->dateTime('observed_at');
            $table->dateTime('created_at');

            $table->unique(['opportunity_notice_id', 'publication_number'], 'opportunities_notice_ted_refs_unique');
        });

        DB::statement(
            'ALTER TABLE opportunities_notice_ted_references ADD CONSTRAINT opportunities_notice_ted_refs_number_check '.
            "CHECK (REGEXP_LIKE(publication_number, '^[0-9]{1,8}-[0-9]{4}$', 'c'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_notice_ted_references');
    }
};
