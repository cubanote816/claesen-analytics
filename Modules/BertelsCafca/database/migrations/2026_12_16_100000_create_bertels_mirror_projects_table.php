<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CLA-838 S3 — Electro Bertels' active CAFCA projects. Same column types as
     * intelligence_mirror_projects, restricted to the columns the spec names.
     */
    public function up(): void
    {
        Schema::create('bertels_mirror_projects', function (Blueprint $table) {
            $table->string('id', 15)->primary(); // CAFCA id, trimmed in the sync
            $table->string('name')->nullable();
            $table->string('descr', 500)->nullable();
            $table->integer('relation_id')->nullable()->index();
            $table->tinyInteger('type')->nullable();
            $table->smallInteger('state')->nullable();
            $table->string('zipcode', 15)->nullable()->index();
            $table->string('city')->nullable();
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->boolean('fl_active')->default(true);
            $table->timestamp('last_modified_at')->nullable();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bertels_mirror_projects');
    }
};
