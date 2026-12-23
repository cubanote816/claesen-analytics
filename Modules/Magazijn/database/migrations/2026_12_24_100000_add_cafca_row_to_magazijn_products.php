<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KNX-85: what the sync last read of the article's `stock_location` rows, so a write can check
 * that CAFCA still holds the quantity the user saw. `cafca_location_rows` is the number of rows
 * (null = never read since this column exists); the other three describe the first row (the one a
 * stock-take would change) and are only used when there is exactly one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->unsignedSmallInteger('cafca_location_rows')->nullable()->after('cafca_position');
            $table->unsignedInteger('cafca_location_id')->nullable()->after('cafca_location_rows');
            $table->string('cafca_row_position', 50)->nullable()->after('cafca_location_id');
            $table->decimal('cafca_quantity', 14, 3)->nullable()->after('cafca_row_position');
        });
    }

    public function down(): void
    {
        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->dropColumn(['cafca_location_rows', 'cafca_location_id', 'cafca_row_position', 'cafca_quantity']);
        });
    }
};
