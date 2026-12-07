<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Announcements: how AI translations reach the public site. `auto` (default,
 * also for existing rows) serves a machine translation as soon as it is written;
 * `review` serves the original language until the locale is approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_announcements', function (Blueprint $table): void {
            $table->string('translation_mode', 16)->default('auto')->after('cta_new_tab');
        });
    }

    public function down(): void
    {
        Schema::table('website_announcements', function (Blueprint $table): void {
            $table->dropColumn('translation_mode');
        });
    }
};
