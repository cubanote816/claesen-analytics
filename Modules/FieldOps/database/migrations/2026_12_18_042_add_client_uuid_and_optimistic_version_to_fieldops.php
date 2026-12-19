<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const CLIENT_UUID_TABLES = [
        'fo_terrains',
        'fo_structures',
        'fo_luminaire_frames',
        'fo_luminaires',
        'media',
    ];

    /** @var list<string> */
    private const VERSION_TABLES = [
        'fo_complexes',
        'fo_terrains',
        'fo_structures',
        'fo_luminaire_frames',
        'fo_luminaires',
        'fo_electrical_boards',
    ];

    public function up(): void
    {
        foreach (self::CLIENT_UUID_TABLES as $tableName) {
            if (! Schema::hasColumn($tableName, 'client_uuid')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $table->uuid('client_uuid')->nullable();
                    $table->unique('client_uuid', "{$tableName}_client_uuid_unique");
                });
            }
        }

        if (! Schema::hasColumn('media', 'uploaded_by_user_id')) {
            Schema::table('media', function (Blueprint $table): void {
                $table->foreignId('uploaded_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        foreach (self::VERSION_TABLES as $tableName) {
            if (! Schema::hasColumn($tableName, 'version')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedInteger('version')->default(1);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::VERSION_TABLES as $tableName) {
            if (Schema::hasColumn($tableName, 'version')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('version');
                });
            }
        }

        if (Schema::hasColumn('media', 'uploaded_by_user_id')) {
            Schema::table('media', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('uploaded_by_user_id');
            });
        }

        foreach (self::CLIENT_UUID_TABLES as $tableName) {
            if (Schema::hasColumn($tableName, 'client_uuid')) {
                $indexes = collect(Schema::getIndexes($tableName))->pluck('name')->all();
                $indexName = "{$tableName}_client_uuid_unique";

                Schema::table($tableName, function (Blueprint $table) use ($indexes, $indexName): void {
                    if (in_array($indexName, $indexes, true)) {
                        $table->dropUnique($indexName);
                    }
                    $table->dropColumn('client_uuid');
                });
            }
        }
    }
};
