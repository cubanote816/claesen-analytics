<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CLA-838 S6 — Electro Bertels' employees. Deliberately no HR or cost column
     * (no hourly_cost, birth date, address, national number, bank account, password).
     */
    public function up(): void
    {
        Schema::create('bertels_mirror_employees', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name')->nullable();
            $table->string('specialty')->nullable();
            $table->string('email')->nullable();
            $table->boolean('fl_active')->default(true);
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bertels_mirror_employees');
    }
};
