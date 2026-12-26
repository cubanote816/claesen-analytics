<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_notices', function (Blueprint $table) {
            $table->char('country_code', 3)->nullable()->after('source_status');
            $table->json('cpv_codes')->nullable()->after('country_code');
            $table->dateTime('submission_deadline_at')->nullable()->after('cpv_codes');
        });

        DB::statement(
            'ALTER TABLE opportunities_notices ADD CONSTRAINT opportunities_notices_country_code_shape '.
            "CHECK (country_code IS NULL OR REGEXP_LIKE(country_code, '^[A-Z]{2,3}$', 'c'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE opportunities_notices DROP CONSTRAINT opportunities_notices_country_code_shape');

        Schema::table('opportunities_notices', function (Blueprint $table) {
            $table->dropColumn(['country_code', 'cpv_codes', 'submission_deadline_at']);
        });
    }
};
