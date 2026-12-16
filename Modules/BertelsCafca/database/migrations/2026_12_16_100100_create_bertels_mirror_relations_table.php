<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** CLA-838 S5 — Electro Bertels' own clients; same columns as intelligence_mirror_relations. */
    public function up(): void
    {
        Schema::create('bertels_mirror_relations', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name')->nullable()->index();
            $table->string('zipcode', 15)->nullable()->index();
            $table->string('city')->nullable();
            $table->string('street')->nullable();
            $table->string('country', 5)->nullable()->default('BE');
            $table->string('language', 5)->nullable()->default('nl');
            $table->string('vat_number', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('contact_name')->nullable();
            $table->boolean('tp_customer')->default(false)->index();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();

            $table->index(['country', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bertels_mirror_relations');
    }
};
