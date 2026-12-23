<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KNX-84 S7: links a Bertels user to its CAFCA Bertels employee (= bertels_mirror_employees.id).
     * "Already enabled" = linked. No foreign key on purpose: the mirror is re-synced and its rows
     * are rewritten. Same type as the mirror id (integer).
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'bertels_employee_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->integer('bertels_employee_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'bertels_employee_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['bertels_employee_id']);
            $table->dropColumn('bertels_employee_id');
        });
    }
};
