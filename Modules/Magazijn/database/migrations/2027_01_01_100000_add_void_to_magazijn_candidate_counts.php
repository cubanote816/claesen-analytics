<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-32 S5: a candidate count that was entered twice by mistake is voided (who, when, why), never deleted.
 * Additive and nullable: a count with `voided_at` null is a normal count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magazijn_candidate_counts', function (Blueprint $table) {
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('magazijn_candidate_counts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
    }
};
