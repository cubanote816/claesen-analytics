<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KNX-86 S4: the CAFCASYSTEM login ("HG") that signs this user's writes to CAFCA
     * (= bertels_mirror_cafca_users.login). nvarchar(15) in CAFCA. No foreign key on purpose:
     * the mirror is re-synced and its rows are rewritten.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'cafca_login')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('cafca_login', 15)->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'cafca_login')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['cafca_login']);
            $table->dropColumn('cafca_login');
        });
    }
};
