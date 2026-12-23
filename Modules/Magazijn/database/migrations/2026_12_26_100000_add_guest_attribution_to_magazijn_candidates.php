<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-12 S7 for MAG-11: additive, nullable. Filled only when a guest ("I am a guest of X") reported or
 * counted a candidate: the chosen CAFCA user (id + login), the IP and the user agent.
 */
return new class extends Migration
{
    private const TABLES = ['magazijn_candidates', 'magazijn_candidate_counts'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedInteger('guest_cafca_user_id')->nullable();
                $table->string('guest_cafca_login', 50)->nullable();
                $table->string('guest_ip', 45)->nullable();
                $table->string('guest_user_agent', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['guest_cafca_user_id', 'guest_cafca_login', 'guest_ip', 'guest_user_agent']);
            });
        }
    }
};
