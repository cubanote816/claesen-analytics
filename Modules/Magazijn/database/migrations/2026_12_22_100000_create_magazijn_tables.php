<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazijn_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('products_read')->default(0);
            $table->unsignedInteger('products_deactivated')->default(0);
            $table->string('error', 1000)->nullable();
        });

        // Espejo de CAFCA
        Schema::create('magazijn_products', function (Blueprint $table) {
            $table->id();
            $table->string('cafca_id', 64)->unique();
            $table->string('reference', 100)->index();
            // Sin unique: si CAFCA repite un código, la app deja elegir
            $table->string('barcode', 64)->nullable()->index();
            $table->string('name');
            $table->string('brand', 100)->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('warehouse', 50)->nullable();
            $table->string('location', 100)->nullable()->index();
            $table->string('other_locations')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('last_sync_run_id')->nullable()->constrained('magazijn_sync_runs')->nullOnDelete();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();
        });

        // Lo único que modificamos
        Schema::create('magazijn_stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('magazijn_products')->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('counted_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('counted_at');
            $table->timestamps();
        });

        Schema::create('magazijn_stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('magazijn_products')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->decimal('previous_quantity', 12, 3)->nullable();
            $table->decimal('quantity', 12, 3);
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_stock_counts');
        Schema::dropIfExists('magazijn_stock_levels');
        Schema::dropIfExists('magazijn_products');
        Schema::dropIfExists('magazijn_sync_runs');
    }
};
