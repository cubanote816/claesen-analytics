<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-615 (OPP-025) — a prospect can have no region.
 *
 * `region_id` was NOT NULL and the eleven rows in `prospects_regions` are the
 * Belgian provinces, because every prospect until now was a sports club
 * organised in a regional federation. A works lead is a construction, design or
 * engineering company, and **93 % of them are German or Dutch**: none of those
 * provinces applies.
 *
 * Decided with the user: the column becomes nullable rather than a sentinel
 * region being invented. "No region" is a real state here, and a region named
 * "Abroad" would look like an actual place in every filter and report. What
 * replaces it for management is `country_code`, added in the next migration.
 *
 * The foreign key survives: it was created as
 * `prospects_prospects_region_id_foreign` and a nullable column still satisfies
 * it.
 *
 * `down()` restores NOT NULL and therefore fails if any non-sports prospect
 * exists — which is the honest behaviour: rolling this back would mean deleting
 * the data that made it necessary.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects_prospects', function (Blueprint $table) {
            $table->unsignedBigInteger('region_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('prospects_prospects', function (Blueprint $table) {
            $table->unsignedBigInteger('region_id')->nullable(false)->change();
        });
    }
};
