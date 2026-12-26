<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Standard rectangular outdoor sport dimensions (meters).
     * Irregular or non-rectangular sports stay null so the editor does not force a false box.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const DEFAULT_DIMENSIONS = [
        'soccer' => [105.00, 68.00],
        'tennis' => [23.77, 10.97],
        'padel' => [20.00, 10.00],
        'hockey' => [91.40, 55.00],
        'basketball' => [28.00, 15.00],
        'volleyball' => [18.00, 9.00],
        'petanque' => [15.00, 4.00],
        'multi_sport' => [40.00, 20.00],
        'korfball' => [40.00, 20.00],
        'rugby' => [100.00, 70.00],
        'american_football' => [109.73, 48.76],
        'beach_volleyball' => [16.00, 8.00],
        'equestrian' => [60.00, 20.00],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('fo_terrain_outlines')) {
            Schema::create('fo_terrain_outlines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('terrain_id')
                    ->constrained('fo_terrains')
                    ->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->decimal('lat', 10, 7);
                $table->decimal('lng', 10, 7);
                $table->decimal('length_m', 6, 2);
                $table->decimal('width_m', 6, 2);
                $table->decimal('rotation_deg', 5, 2);
                $table->boolean('visible_on_imagery')->default(true);
                $table->string('source', 32);
                $table->json('geojson')->nullable();
                $table->foreignId('created_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['terrain_id', 'version'], 'fo_terrain_outlines_terrain_version_unique');
            });
        }

        if (! Schema::hasColumn('fo_terrains', 'archived_at')) {
            Schema::table('fo_terrains', function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable()->after('lng');
                $table->index('archived_at', 'fo_terrains_archived_at_index');
            });
        }

        $addLength = ! Schema::hasColumn('fo_terrain_types', 'default_length_m');
        $addWidth = ! Schema::hasColumn('fo_terrain_types', 'default_width_m');

        if ($addLength || $addWidth) {
            Schema::table('fo_terrain_types', function (Blueprint $table) use ($addLength, $addWidth) {
                if ($addLength) {
                    $table->decimal('default_length_m', 6, 2)->nullable()->after('pin_color');
                }
                if ($addWidth) {
                    $table->decimal('default_width_m', 6, 2)->nullable()->after('default_length_m');
                }
            });
        }

        foreach (self::DEFAULT_DIMENSIONS as $code => [$length, $width]) {
            DB::table('fo_terrain_types')
                ->where('code', $code)
                ->whereNull('default_length_m')
                ->whereNull('default_width_m')
                ->update([
                    'default_length_m' => $length,
                    'default_width_m' => $width,
                ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fo_terrain_outlines');

        if (Schema::hasColumn('fo_terrains', 'archived_at')) {
            $indexes = collect(Schema::getIndexes('fo_terrains'))->pluck('name')->all();

            Schema::table('fo_terrains', function (Blueprint $table) use ($indexes) {
                if (in_array('fo_terrains_archived_at_index', $indexes, true)) {
                    $table->dropIndex('fo_terrains_archived_at_index');
                }
                $table->dropColumn('archived_at');
            });
        }

        $dropColumns = array_values(array_filter(
            ['default_length_m', 'default_width_m'],
            fn (string $column): bool => Schema::hasColumn('fo_terrain_types', $column),
        ));

        if ($dropColumns !== []) {
            Schema::table('fo_terrain_types', function (Blueprint $table) use ($dropColumns) {
                $table->dropColumn($dropColumns);
            });
        }
    }
};
