<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CLA-713: when the prospect last showed human activity, compared with its last logged contact. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailing_engagement_scores', function (Blueprint $table) {
            $table->timestamp('last_human_activity_at')->nullable()->after('rules_version')->index();
        });
    }

    public function down(): void
    {
        Schema::table('mailing_engagement_scores', function (Blueprint $table) {
            $table->dropIndex(['last_human_activity_at']);
            $table->dropColumn('last_human_activity_at');
        });
    }
};
