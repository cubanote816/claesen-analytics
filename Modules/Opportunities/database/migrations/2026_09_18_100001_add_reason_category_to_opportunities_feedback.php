<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_feedback', function (Blueprint $table) {
            $table->string('reason_category', 32)->nullable()->after('reason');
        });

        DB::statement(
            'ALTER TABLE opportunities_feedback ADD CONSTRAINT opportunities_feedback_reason_category_allowed '.
            "CHECK (reason_category IN ('service_fit', 'cost_margin', 'travel', 'temporal_capacity', 'deadline', 'other') OR reason_category IS NULL)"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE opportunities_feedback DROP CONSTRAINT opportunities_feedback_reason_category_allowed');

        Schema::table('opportunities_feedback', function (Blueprint $table) {
            $table->dropColumn('reason_category');
        });
    }
};
