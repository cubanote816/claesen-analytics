<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $addCountryCode = ! Schema::hasColumn('fo_complexes', 'country_code');
        $addLocationConfirmedAt = ! Schema::hasColumn('fo_complexes', 'location_confirmed_at');

        if ($addCountryCode || $addLocationConfirmedAt) {
            Schema::table('fo_complexes', function (Blueprint $table) use ($addCountryCode, $addLocationConfirmedAt) {
                if ($addCountryCode) {
                    $table->string('country_code', 2)->nullable()->after('zipcode');
                }
                if ($addLocationConfirmedAt) {
                    $table->timestamp('location_confirmed_at')->nullable()->after('zoom');
                }
            });
        }
    }

    public function down(): void
    {
        $dropColumns = array_values(array_filter(
            ['country_code', 'location_confirmed_at'],
            fn (string $column): bool => Schema::hasColumn('fo_complexes', $column),
        ));

        if ($dropColumns !== []) {
            Schema::table('fo_complexes', function (Blueprint $table) use ($dropColumns) {
                $table->dropColumn($dropColumns);
            });
        }
    }
};
