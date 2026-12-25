<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-24 S2/S3: the zones the warehouse has that CAFCA does not know (managed by the office in the panel) and the soft
 * claims «Ik tel: <zone>» people take while counting. Additive only; nothing here is ever written to CAFCA.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A zone is identified by its NAME. The name is unique case-insensitively (the default utf8mb4 collation) and never
        // equals a CAFCA warehouse name (checked by Zones, because CAFCA's warehouses are not in a table of ours).
        Schema::create('magazijn_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // One row per zone at most (unique): it is the claim while it is active, and a dead row is replaced by the next claim.
        // The holder is the user or, for the guest account, the chosen CAFCA user (MAG-12): `holder_key` tells them apart.
        Schema::create('magazijn_zone_claims', function (Blueprint $table) {
            $table->id();
            $table->string('zone_name', 100)->unique();
            $table->string('holder_key', 40)->index();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('guest_cafca_user_id')->nullable();
            $table->string('guest_cafca_login', 50)->nullable();
            $table->dateTime('claimed_at');
            $table->dateTime('last_activity_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('magazijn_zone_claims');
        Schema::dropIfExists('magazijn_zones');
    }
};
