<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CLA-878: the `hinged` structure type mixed two masts (lattice in nl/de, hinged in en/fr).
 * The existing row becomes `lattice` (same id, so every structure keeps its type) and a new
 * `hinged` row is created.
 *
 * `code` is unique, so the existing row is renamed first and the new row inserted after.
 * Uses DB::table on purpose: no model events (no AI translation job) and no SoftDeletes
 * scope, so soft-deleted rows still count for the unique `code`.
 *
 * Empty table (production) or `lattice` already present: nothing to do.
 */
return new class extends Migration
{
    private const PIN_COLOR = '#f5a524';

    /** @var array<string, string> */
    private const OLD_HINGED_NAME = ['nl' => 'Vakwerk mast', 'en' => 'Hinged', 'fr' => 'À charnière', 'de' => 'Gittermast'];

    /** @var array<string, string> */
    private const LATTICE_NAME = ['nl' => 'Vakwerkmast', 'en' => 'Lattice', 'fr' => 'Treillis', 'de' => 'Gittermast'];

    /** @var array<string, string> */
    private const NEW_HINGED_NAME = ['nl' => 'Kantelmast', 'en' => 'Hinged', 'fr' => 'À charnière', 'de' => 'Klappmast'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $hinged = DB::table('fo_structure_types')->where('code', 'hinged')->first(['id']);

            if ($hinged === null || DB::table('fo_structure_types')->where('code', 'lattice')->exists()) {
                return;
            }

            DB::table('fo_structure_types')->where('id', $hinged->id)->update([
                'code' => 'lattice',
                'name' => $this->encode(self::LATTICE_NAME),
                'updated_at' => now(),
            ]);

            DB::table('fo_structure_types')->insert([
                'name' => $this->encode(self::NEW_HINGED_NAME),
                'code' => 'hinged',
                'pin_color' => self::PIN_COLOR,
                'ai_translation_status' => 'complete',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $hinged = DB::table('fo_structure_types')->where('code', 'hinged')->first(['id']);
            $lattice = DB::table('fo_structure_types')->where('code', 'lattice')->first(['id']);

            if ($hinged === null || $lattice === null) {
                return;
            }

            DB::table('fo_structures')->where('structure_type_id', $hinged->id)->update(['structure_type_id' => $lattice->id]);
            DB::table('fo_structure_types')->where('id', $hinged->id)->delete();
            DB::table('fo_structure_types')->where('id', $lattice->id)->update([
                'code' => 'hinged',
                'name' => $this->encode(self::OLD_HINGED_NAME),
                'updated_at' => now(),
            ]);
        });
    }

    /** @param array<string, string> $name */
    private function encode(array $name): string
    {
        return json_encode($name, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
};
