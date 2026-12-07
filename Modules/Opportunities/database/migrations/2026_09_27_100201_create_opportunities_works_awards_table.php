<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-612 (OPP-022) — the marker that says "the works connector fetched this
 * notice", which is the only honest discriminator available.
 *
 * Why a table and not a column on `opportunities_notices`: that table is
 * append-only (`GuardsAppendOnlyRecords`), so a column would be written once at
 * creation and the second connector could never correct it. Measured on dev's
 * 299 award notices, 30 of the 110 works-prefixed ones also belong to the
 * lighting scope — first-write-wins would silently drop 27 % of the leads.
 * CLA-565 reached the same conclusion for the same reason when it put parsed
 * terms in their own table: "tabla aparte por el invariante existente, no por
 * estilo".
 *
 * One row per works award, appended when the connector maps the notice. A
 * notice claimed by both scopes simply gets a row here and keeps its lighting
 * row too, which is correct: an award that is a works contract *and* touches
 * lighting is legitimately both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_works_awards', function (Blueprint $table) {
            $table->id();

            $table->foreignId('opportunity_notice_id')
                ->constrained('opportunities_notices')
                ->restrictOnDelete();

            $table->dateTime('observed_at');
            $table->dateTime('created_at');

            // Named explicitly: the generated name would run past MySQL's
            // 64-character identifier limit, the trap CLA-410, CLA-419 and
            // CLA-565 all hit on this module.
            $table->unique('opportunity_notice_id', 'opportunities_works_awards_notice_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_works_awards');
    }
};
