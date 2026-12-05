<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_sources', function (Blueprint $table) {
            $table->id();
            $table->string('namespace', 100)->collation('utf8mb4_bin');
            $table->string('name', 255);
            $table->boolean('is_enabled')->default(false);
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique('namespace', 'opportunities_sources_namespace_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_sources');
    }
};
