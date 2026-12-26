<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-612 (OPP-022) — the winner's own identifier, which the deduplication key
 * needs and nothing stored.
 *
 * Measured on 100 real awards (2026-09-27): present 90 % of the time, but clean
 * only 64 % — it carries VAT labels ("USt.-ID-Nr.: DE 815 357 197"), country-less
 * numbers, commercial-register strings and the literal sentinel "keine Angabe".
 * `WinnerIdentity` on the Prospects side does the normalising; this column keeps
 * what TED actually published, next to `winner_name` where it belongs.
 *
 * Nullable because only award notices have a winner, and only the connectors
 * that request the field will fill it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_notices', function (Blueprint $table) {
            $table->string('winner_identifier')->nullable()->after('winner_name');
        });
    }

    public function down(): void
    {
        Schema::table('opportunities_notices', function (Blueprint $table) {
            $table->dropColumn('winner_identifier');
        });
    }
};
