<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAG-12 S7: additive, nullable. Filled only when a guest ("I am a guest of X") made the record: the
 * chosen CAFCA user (id + login), the IP and the user agent. Normal records keep NULL.
 */
return new class extends Migration
{
    private const TABLES = ['magazijn_stock_counts', 'magazijn_location_changes', 'magazijn_cafca_writes'];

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
