<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-790 S6 — per-site delivery driver for the static-site publication.
 *
 * Both nullable, no backfill: a null driver falls back to config('static_site.driver')
 * (default `webhook`), so every existing site keeps the signed webhook unchanged.
 * The GitHub token is deliberately NOT a column — it only lives in config/env.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->string('static_site_driver')->nullable()->after('static_site_debounce_seconds');
            $table->string('static_site_github_repo')->nullable()->after('static_site_driver');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->dropColumn(['static_site_driver', 'static_site_github_repo']);
        });
    }
};
