<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KNX-86 S5 — mirror of CAFCASYSTEM.CAFCA.[user]. Only id, name, login, email and fl_active:
     * deliberately no password (nor any other) column. Rows are never deleted, only marked inactive.
     */
    public function up(): void
    {
        Schema::create('bertels_mirror_cafca_users', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name')->nullable();
            $table->string('login', 15)->nullable()->index();
            $table->string('email')->nullable();
            $table->boolean('fl_active')->default(true);
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bertels_mirror_cafca_users');
    }
};
