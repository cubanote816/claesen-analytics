<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Rejected in the field" marker of a plan device (KNX-68 L18).
 *
 * A device the technician rejects is stored `status = rejected`, exactly like one the office rejects.
 * This flag tells them apart: only a device carrying it is returned to the field model and may be
 * restored from the field. Every row that exists before this migration reads `false` (the column
 * default), so nothing becomes visible to the field by migrating.
 *
 * down(): drops the column; the marker is lost, the rows (and their `rejected` status) stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knx_plan_devices', function (Blueprint $table): void {
            $table->boolean('rejected_in_field')->default(false)->after('client_id');
        });
    }

    public function down(): void
    {
        Schema::table('knx_plan_devices', function (Blueprint $table): void {
            $table->dropColumn('rejected_in_field');
        });
    }
};
