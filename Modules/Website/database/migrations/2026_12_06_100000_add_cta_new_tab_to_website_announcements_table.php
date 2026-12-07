<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Announcements: the call to action can open in a new browser tab. Existing
 * rows keep opening in the same tab through the column default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_announcements', function (Blueprint $table): void {
            $table->boolean('cta_new_tab')->default(false)->after('cta_url');
        });
    }

    public function down(): void
    {
        Schema::table('website_announcements', function (Blueprint $table): void {
            $table->dropColumn('cta_new_tab');
        });
    }
};
