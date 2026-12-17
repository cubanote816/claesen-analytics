<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fo_luminaire_frames')) {
            Schema::table('fo_luminaire_frames', function (Blueprint $table): void {
                if (! Schema::hasColumn('fo_luminaire_frames', 'terrain_id')) {
                    $table->foreignId('terrain_id')
                        ->nullable()
                        ->after('luminaire_frame_type_id')
                        ->constrained('fo_terrains')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('fo_luminaire_frames', 'sort_order')) {
                    $table->unsignedInteger('sort_order')
                        ->default(0)
                        ->after('terrain_id');
                }
            });
        }

        if (Schema::hasTable('fo_luminaire_positions')) {
            Schema::table('fo_luminaire_positions', function (Blueprint $table): void {
                if (! Schema::hasColumn('fo_luminaire_positions', 'terrain_id')) {
                    $table->foreignId('terrain_id')
                        ->nullable()
                        ->after('luminaire_frame_id')
                        ->constrained('fo_terrains')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fo_luminaire_positions') && Schema::hasColumn('fo_luminaire_positions', 'terrain_id')) {
            Schema::table('fo_luminaire_positions', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('terrain_id');
            });
        }

        if (Schema::hasTable('fo_luminaire_frames')) {
            Schema::table('fo_luminaire_frames', function (Blueprint $table): void {
                if (Schema::hasColumn('fo_luminaire_frames', 'sort_order')) {
                    $table->dropColumn('sort_order');
                }

                if (Schema::hasColumn('fo_luminaire_frames', 'terrain_id')) {
                    $table->dropConstrainedForeignId('terrain_id');
                }
            });
        }
    }
};
