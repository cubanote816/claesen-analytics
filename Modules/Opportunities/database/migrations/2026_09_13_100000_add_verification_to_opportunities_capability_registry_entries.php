<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_capability_registry_entries', function (Blueprint $table) {
            $table->string('verification_status', 24)->default('UNKNOWN');
            $table->string('evidence_ref', 500)->nullable();
        });

        DB::statement(
            'ALTER TABLE opportunities_capability_registry_entries ADD CONSTRAINT opportunities_capability_verification_allowed '.
            "CHECK (verification_status IN ('VERIFIED', 'PARTIALLY_VERIFIED', 'UNKNOWN', 'NOT_AVAILABLE'))"
        );

        DB::statement(
            'ALTER TABLE opportunities_capability_registry_entries ADD CONSTRAINT opportunities_capability_evidence_rule '.
            'CHECK ('.
            "(verification_status IN ('VERIFIED', 'PARTIALLY_VERIFIED') AND evidence_ref IS NOT NULL) OR ".
            "(verification_status IN ('UNKNOWN', 'NOT_AVAILABLE') AND evidence_ref IS NULL)".
            ')'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE opportunities_capability_registry_entries DROP CONSTRAINT opportunities_capability_evidence_rule');
        DB::statement('ALTER TABLE opportunities_capability_registry_entries DROP CONSTRAINT opportunities_capability_verification_allowed');

        Schema::table('opportunities_capability_registry_entries', function (Blueprint $table) {
            $table->dropColumn(['verification_status', 'evidence_ref']);
        });
    }
};
