<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-32 S6: a candidate the office closes as a duplicate of another one (status `duplicate`) points at the original.
 * Additive and nullable; the link is cleared when the original is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magazijn_candidates', function (Blueprint $table) {
            $table->foreignId('duplicate_of_id')->nullable()->constrained('magazijn_candidates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('magazijn_candidates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_id');
        });
    }
};
