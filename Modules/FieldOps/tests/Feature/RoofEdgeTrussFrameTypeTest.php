<?php

namespace Modules\FieldOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Database\Seeders\LuminaireFrameTypeSeeder;
use Tests\TestCase;

/**
 * CLA-892: frame type for luminaires hung from the edge of a roof (stadiums).
 * New installations get it from the catalog values; production adds it from the panel.
 */
class RoofEdgeTrussFrameTypeTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Roof edge truss';

    private const IMAGE = '/assets/frame-types/roof-edge-truss.png';

    public function test_catalog_values_list_roof_edge_truss_last_after_the_six_headframes(): void
    {
        $types = FieldOpsCatalogValues::luminaireFrameTypes();

        $this->assertCount(7, $types);
        $this->assertSame(['name' => self::NAME, 'image' => self::IMAGE], end($types));
        $this->assertSame(
            ['Curved stadium headframe', 'Fixed cross-arm headframe', 'Fixed platform stadium headframe', 'Lowering headframe', 'Oval stadium headframe', 'Tubular cage headframe'],
            array_slice(array_column($types, 'name'), 0, 6),
        );
    }

    public function test_the_image_ships_as_a_non_executable_1200_by_480_png(): void
    {
        $path = public_path(ltrim(self::IMAGE, '/'));

        $this->assertFileExists($path);
        $this->assertSame(0, fileperms($path) & 0111, 'roof-edge-truss.png must not be executable');

        $size = getimagesize($path);
        $this->assertNotFalse($size);
        $this->assertSame([1200, 480, 'image/png'], [$size[0], $size[1], $size['mime']]);
    }

    public function test_the_frame_type_seeder_creates_it_as_a_fixed_manual_catalog_row(): void
    {
        $this->seed(LuminaireFrameTypeSeeder::class);

        $row = DB::table('fo_luminaire_frame_types')->where('name', self::NAME)->first();

        $this->assertNotNull($row);
        $this->assertSame(self::IMAGE, $row->image);
        $this->assertSame('manual', $row->source);
        $this->assertNull($row->created_by_user_id);
        $this->assertNull($row->verified_by_user_id);
        $this->assertNull($row->deleted_at);
        $this->assertSame(7, DB::table('fo_luminaire_frame_types')->whereNull('deleted_at')->count());
    }
}
