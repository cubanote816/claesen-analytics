<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities_commercial_preferences', function (Blueprint $table) {
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->after('archived_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('created_by_user_id_snapshot')->nullable()->after('created_by_user_id');

            $table->foreignId('updated_by_user_id')
                ->nullable()
                ->after('created_by_user_id_snapshot')
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('updated_by_user_id_snapshot')->nullable()->after('updated_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('opportunities_commercial_preferences', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropColumn('created_by_user_id_snapshot');
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropColumn('updated_by_user_id_snapshot');
        });
    }
};
