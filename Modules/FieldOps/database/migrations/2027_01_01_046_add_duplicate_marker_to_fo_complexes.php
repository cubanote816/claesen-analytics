<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CLA-938 (019 phase 3, R1): a person can mark a complex as the duplicate of another one.
 *
 * `duplicate_of_complex_id` points at the complex that stays (null = not a duplicate), with who and when in
 * `duplicate_marked_by_user_id` / `duplicate_marked_at`. Independent of `is_sports_facility`: unmarking restores
 * everything. Nothing is moved or deleted when marking, the CAFCA sync never writes these columns and the API cannot.
 * Both foreign keys are NULL ON DELETE: removing the kept complex or the user never removes the duplicate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fo_complexes', 'duplicate_of_complex_id')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->foreignId('duplicate_of_complex_id')->nullable()->constrained('fo_complexes')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('fo_complexes', 'duplicate_marked_by_user_id')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->foreignId('duplicate_marked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('fo_complexes', 'duplicate_marked_at')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->timestamp('duplicate_marked_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fo_complexes', 'duplicate_marked_at')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropColumn('duplicate_marked_at');
            });
        }

        if (Schema::hasColumn('fo_complexes', 'duplicate_marked_by_user_id')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('duplicate_marked_by_user_id');
            });
        }

        if (Schema::hasColumn('fo_complexes', 'duplicate_of_complex_id')) {
            Schema::table('fo_complexes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('duplicate_of_complex_id');
            });
        }
    }
};
