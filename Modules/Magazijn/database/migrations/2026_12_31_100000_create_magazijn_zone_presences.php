<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-26 S3: zone presence — «X werkt hier». Several people can be in one zone at once: one row per zone AND person
 * (the MAG-24 claim table is unique per zone, so it cannot hold that). Additive only: `magazijn_zone_claims` stays
 * untouched and is ignored from now on. Nothing here is ever written to CAFCA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magazijn_zone_presences', function (Blueprint $table) {
            $table->id();
            $table->string('zone_name', 100);
            $table->string('holder_key', 40);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('guest_cafca_user_id')->nullable();
            $table->string('guest_cafca_login', 50)->nullable();
            $table->dateTime('entered_at');
            $table->dateTime('last_activity_at');
            $table->timestamps();

            $table->unique(['zone_name', 'holder_key']);
            $table->index('last_activity_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_zone_presences');
    }
};
