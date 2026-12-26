<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Restored in the field" marker of a plan device (KNX-68 L32).
 *
 * A device the technician restores lands on `proposed` (owner L2), like an office proposal, which the
 * field model does not return. This flag keeps it visible to the field until the office decides on it
 * (the office PUT clears it when it confirms or rejects the device). Every row that exists before this
 * migration reads `false` (the column default), so nothing becomes visible to the field by migrating.
 *
 * down(): drops the column; the marker is lost, the rows (and their status) stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knx_plan_devices', function (Blueprint $table): void {
            $table->boolean('restored_in_field')->default(false)->after('rejected_in_field');
        });
    }

    public function down(): void
    {
        Schema::table('knx_plan_devices', function (Blueprint $table): void {
            $table->dropColumn('restored_in_field');
        });
    }
};
