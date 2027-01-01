<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-906 (019 phase 1): a complex can be marked "not a sports facility" so LightAtlas stops showing it.
 *
 * Plain column, default true: every existing complex stays visible. `sports_facility_decided_by_user_id`
 * / `sports_facility_decided_at` record the last manual decision (both null = never decided by hand).
 * Nothing is deleted when a complex is hidden and the CAFCA nightly sync never writes these columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fo_complexes', 'is_sports_facility')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->boolean('is_sports_facility')->default(true)->index();
            });
        }

        if (! Schema::hasColumn('fo_complexes', 'sports_facility_decided_by_user_id')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->foreignId('sports_facility_decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('fo_complexes', 'sports_facility_decided_at')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->timestamp('sports_facility_decided_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fo_complexes', 'sports_facility_decided_by_user_id')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('sports_facility_decided_by_user_id');
            });
        }

        if (Schema::hasColumn('fo_complexes', 'is_sports_facility')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropIndex(['is_sports_facility']);
                $table->dropColumn('is_sports_facility');
            });
        }

        if (Schema::hasColumn('fo_complexes', 'sports_facility_decided_at')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropColumn('sports_facility_decided_at');
            });
        }
    }
};
