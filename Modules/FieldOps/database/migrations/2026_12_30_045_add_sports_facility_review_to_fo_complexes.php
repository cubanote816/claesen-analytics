<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-912 (019 phase 2, PR5): what the ERP signals said about a complex, stored apart from the decision.
 *
 * `sports_facility_erp_group` is the group A–G of ComplexSportsSignalClassifier; `sports_facility_review_reason`
 * is the reason code, only for the groups that go to «To review» (C and E). Both are nullable and neither one
 * changes `is_sports_facility`: «To review» = a review reason and no manual decision (`sports_facility_decided_at`).
 * Written only by ComplexSportsReviewService; every existing row starts empty (not classified).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fo_complexes', 'sports_facility_erp_group')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->char('sports_facility_erp_group', 1)->nullable();
            });
        }

        if (! Schema::hasColumn('fo_complexes', 'sports_facility_review_reason')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->string('sports_facility_review_reason', 64)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fo_complexes', 'sports_facility_review_reason')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropIndex(['sports_facility_review_reason']);
                $table->dropColumn('sports_facility_review_reason');
            });
        }

        if (Schema::hasColumn('fo_complexes', 'sports_facility_erp_group')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropColumn('sports_facility_erp_group');
            });
        }
    }
};
