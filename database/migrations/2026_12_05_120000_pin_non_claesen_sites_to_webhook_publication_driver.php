<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CLA-790 — Claesen moves to the github_dispatch driver through the environment
 * (STATIC_SITE_DRIVER + STATIC_SITE_GITHUB_REPO + STATIC_SITE_GITHUB_TOKEN, set
 * together so there is no window where publishing is broken). Every other site that
 * exists today (Electro Bertels) is pinned to the signed webhook here, so that switch
 * can never reroute it. Sites with an explicit driver are left alone.
 *
 * down() cannot tell a pin from a later manual 'webhook', so it clears every
 * 'webhook' value on non-Claesen sites: the config default is 'webhook' anyway
 * unless the environment was switched.
 */
return new class extends Migration
{
    private const CLAESEN_KEY = 'claesen-verlichting';

    public function up(): void
    {
        DB::table('sites')
            ->where('key', '!=', self::CLAESEN_KEY)
            ->whereNull('static_site_driver')
            ->update(['static_site_driver' => 'webhook']);
    }

    public function down(): void
    {
        DB::table('sites')
            ->where('key', '!=', self::CLAESEN_KEY)
            ->where('static_site_driver', 'webhook')
            ->update(['static_site_driver' => null]);
    }
};
