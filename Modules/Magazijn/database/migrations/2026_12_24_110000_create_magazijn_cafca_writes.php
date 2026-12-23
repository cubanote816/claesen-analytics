<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KNX-85 S6.7: the audit of every attempt to write to CAFCA. A `pending` row is written before the
 * CAFCA transaction; it becomes `done` or `failed`. Rows are never edited by anything else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazijn_cafca_writes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('magazijn_products')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('cafca_login', 15);
            $table->string('operation', 16);
            $table->boolean('forced')->default(false);
            $table->unsignedInteger('cafca_location_id')->nullable();
            $table->string('warehouse', 50)->nullable();
            $table->string('position', 50)->nullable();
            $table->decimal('quantity_before', 14, 3)->nullable();
            $table->decimal('quantity_after', 14, 3);
            $table->unsignedInteger('stock_version')->nullable();
            $table->unsignedInteger('cafca_history_id')->nullable();
            $table->string('status', 16)->index();
            $table->string('error', 1000)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('finished_at')->nullable();
            $table->index(['product_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_cafca_writes');
    }
};
