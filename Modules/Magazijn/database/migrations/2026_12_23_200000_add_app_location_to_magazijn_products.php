<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KNX-83: a location assigned from the app to an article without a CAFCA position.
 * `cafca_position` is the raw CAFCA position (set by the sync); the `app_*` columns are owned by
 * the app and never written by the sync, except to clear them when CAFCA gets a position.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->string('cafca_position', 100)->nullable()->after('location');
            $table->string('app_warehouse', 50)->nullable()->after('cafca_position');
            $table->string('app_position', 100)->nullable()->after('app_warehouse');
            $table->foreignId('app_location_by')->nullable()->after('app_position')->constrained('users')->nullOnDelete();
            $table->dateTime('app_location_at')->nullable()->after('app_location_by');
        });

        // Until the next sync: `location` holds the position, or the warehouse name when CAFCA has none.
        DB::table('magazijn_products')
            ->whereNotNull('location')
            ->where(fn ($q) => $q->whereNull('warehouse')->orWhereColumn('location', '<>', 'warehouse'))
            ->update(['cafca_position' => DB::raw('location')]);

        Schema::create('magazijn_location_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('magazijn_products')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 16);
            $table->string('warehouse_before', 50)->nullable();
            $table->string('warehouse_after', 50)->nullable();
            $table->string('position_before', 100)->nullable();
            $table->string('position_after', 100)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->index(['product_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_location_changes');

        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('app_location_by');
            $table->dropColumn(['cafca_position', 'app_warehouse', 'app_position', 'app_location_at']);
        });
    }
};
