<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-25 S3: the settings the office keeps in the panel (today only `inventory_since`, the central «Counted since»). One row
 * per key; `updated_by` + `updated_at` say who changed it last and when. Additive only; nothing here goes to CAFCA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazijn_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('value', 255)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_settings');
    }
};
