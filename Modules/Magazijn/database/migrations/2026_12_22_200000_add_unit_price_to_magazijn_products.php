<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** KNX-78 S8: precio de coste de CAFCA (stock.costprice) para el Excel; la app no lo recibe. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->decimal('unit_price', 12, 4)->nullable()->after('unit');
        });
    }

    public function down(): void
    {
        Schema::table('magazijn_products', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
};
