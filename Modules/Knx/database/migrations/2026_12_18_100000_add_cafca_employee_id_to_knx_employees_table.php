<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KNX-75: optional link from a KNX person to the same person in Electro Bertels'
 * CAFCA (`bertels_mirror_employees.id`, which is the CAFCA employee id).
 *
 * No foreign key on purpose: the mirror is a table that the sync rewrites, and a
 * person who leaves CAFCA must not be able to block (or cascade into) a KNX row.
 * Unique per organization: one CAFCA employee is one KNX person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knx_employees', function (Blueprint $table): void {
            $table->unsignedInteger('cafca_employee_id')->nullable()->after('user_id');
            $table->unique(['organization_id', 'cafca_employee_id']);
        });
    }

    public function down(): void
    {
        Schema::table('knx_employees', function (Blueprint $table): void {
            $table->dropUnique(['organization_id', 'cafca_employee_id']);
            $table->dropColumn('cafca_employee_id');
        });
    }
};
