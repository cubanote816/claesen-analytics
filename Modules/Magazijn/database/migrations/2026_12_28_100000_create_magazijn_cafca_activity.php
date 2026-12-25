<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-23 S5: what the incremental read of CAFCA's stock_history keeps per article (the last stock-take and the last
 * movement) and where that read got to. Additive only; nothing here is ever written back to CAFCA.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Keyed by the CAFCA id ("art_id-art_type"), not by the product row: a product that is deactivated and comes back
        // keeps its history.
        Schema::create('magazijn_cafca_activity', function (Blueprint $table) {
            $table->id();
            $table->string('cafca_id', 64)->unique();
            $table->dateTime('counted_at')->nullable();
            $table->string('counted_by', 50)->nullable();
            $table->unsignedBigInteger('counted_history_id')->nullable()->index();
            $table->dateTime('last_movement_at')->nullable();
            $table->timestamps();
        });

        // One row: the highest stock_history id already read (the cursor) and the highest one CAFCA had at the last look
        Schema::create('magazijn_cafca_history_state', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('last_id')->default(0);
            $table->unsignedBigInteger('max_id')->nullable();
            $table->unsignedBigInteger('rows_read')->default(0);
            $table->dateTime('updated_at')->nullable();
        });

        Schema::table('magazijn_sync_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('history_from_id')->nullable();
            $table->unsignedBigInteger('history_to_id')->nullable();
            $table->unsignedBigInteger('history_max_id')->nullable();
            $table->unsignedInteger('history_rows')->nullable();
        });

        // The read matches a CAFCA stock-take row with the audit row of our own write-back
        Schema::table('magazijn_cafca_writes', function (Blueprint $table) {
            $table->index('cafca_history_id');
        });
    }

    public function down(): void
    {
        Schema::table('magazijn_cafca_writes', function (Blueprint $table) {
            $table->dropIndex(['cafca_history_id']);
        });
        Schema::table('magazijn_sync_runs', function (Blueprint $table) {
            $table->dropColumn(['history_from_id', 'history_to_id', 'history_max_id', 'history_rows']);
        });
        Schema::dropIfExists('magazijn_cafca_history_state');
        Schema::dropIfExists('magazijn_cafca_activity');
    }
};
