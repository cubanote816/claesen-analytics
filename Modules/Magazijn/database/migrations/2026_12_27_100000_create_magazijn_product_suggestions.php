<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-21 S4: what the warehouse learned about a product while counting (a barcode, a brand), waiting for
 * the office to enter it in CAFCA by hand. Additive; nothing here is ever written to CAFCA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazijn_product_suggestions', function (Blueprint $table) {
            $table->id();
            // The request that created or last replaced this row; one request can make a barcode and a brand row
            $table->uuid('client_uuid')->index();
            $table->foreignId('product_id')->constrained('magazijn_products')->cascadeOnDelete();
            // barcode | brand
            $table->string('field', 16);
            $table->string('value', 100);
            // scan | ai | manual
            $table->string('source', 16);
            // pending | entered | rejected | filled_by_sync
            $table->string('status', 16)->default('pending');
            $table->foreignId('suggested_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('guest_cafca_user_id')->nullable();
            $table->string('guest_cafca_login', 50)->nullable();
            $table->string('guest_ip', 45)->nullable();
            $table->string('guest_user_agent', 255)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->string('reason', 500)->nullable();
            // When the pending value was (last) suggested: created_at stays the first time, suggested_at moves on a replacement
            $table->dateTime('suggested_at')->useCurrent();
            $table->timestamps();
            $table->index(['product_id', 'field', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_product_suggestions');
    }
};
