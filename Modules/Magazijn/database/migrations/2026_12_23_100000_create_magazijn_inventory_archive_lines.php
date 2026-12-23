<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** KNX-82 S3: read-only archive of one Inventaris.xlsx sheet per year, one line per sheet row. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazijn_inventory_archive_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sheet_row');
            $table->string('block', 10); // cafca | outside
            $table->string('warehouse', 100)->nullable();
            $table->string('position', 100)->nullable();
            $table->string('reference', 100)->nullable()->index();
            $table->text('description')->nullable();
            $table->decimal('unit_price', 12, 4)->nullable();
            $table->decimal('quantity', 12, 3)->nullable();
            $table->decimal('total', 14, 4)->nullable();
            $table->foreignId('product_id')->nullable()->constrained('magazijn_products')->nullOnDelete();
            $table->foreignId('imported_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('imported_at');
            $table->unique(['year', 'sheet_row']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_inventory_archive_lines');
    }
};
