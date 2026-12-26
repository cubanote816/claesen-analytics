<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_notices', function (Blueprint $table) {
            $table->string('winner_name', 255)->nullable()->after('value_currency');
        });
    }

    public function down(): void
    {
        Schema::table('opportunities_notices', function (Blueprint $table) {
            $table->dropColumn('winner_name');
        });
    }
};
