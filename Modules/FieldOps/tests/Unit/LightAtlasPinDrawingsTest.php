<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Unit;

use DOMDocument;
use Modules\FieldOps\Database\Seeders\Data\FieldOpsCatalogValues;
use Modules\FieldOps\Support\LightAtlasPinDrawings;
use Modules\FieldOps\Support\StructurePinCatalog;
use Modules\FieldOps\Support\TerrainPinCatalog;
use Tests\TestCase;

/**
 * CLA-937 (E1a): the approved LightAtlas drawings, backoffice only. No site («C») drawing exists.
 */
class LightAtlasPinDrawingsTest extends TestCase
{
    private const PINS_DIR = __DIR__.'/../../resources/pins';

    private const SVG_NS = 'http://www.w3.org/2000/svg';

    /** @return array<string, mixed> */
    private function pinsJson(): array
    {
        return json_decode((string) file_get_contents(self::PINS_DIR.'/pin-drawings.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertValidSvg(string $svg): DOMDocument
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($svg);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        self::assertTrue($loaded, 'Not valid XML: '.json_encode(array_map(fn ($e) => trim($e->message), $errors)));
        self::assertSame('svg', $doc->documentElement->localName);
        self::assertSame(self::SVG_NS, $doc->documentElement->namespaceURI);
        self::assertStringNotContainsString('<script', strtolower($svg));
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $svg);
        self::assertStringNotContainsString('javascript:', strtolower($svg));
        self::assertStringNotContainsString('<foreignobject', strtolower($svg));
        self::assertStringNotContainsString('href', strtolower($svg));

        return $doc;
    }

    public function test_every_known_pole_type_code_maps_to_its_own_svg(): void
    {
        $codes = array_merge(
            StructurePinCatalog::codes(),
            array_values(array_filter(array_column(FieldOpsCatalogValues::structureTypes(), 'code'))),
        );
        self::assertEqualsCanonicalizing(['conical', 'lattice', 'hinged', 'roof'], array_unique($codes));

        $seen = [];
        foreach (array_unique($codes) as $code) {
            $svg = LightAtlasPinDrawings::pole($code);
            $this->assertValidSvg($svg);
            self::assertStringContainsString('viewBox="0 0 32 46"', $svg);
            $seen[$code] = $svg;
        }

        self::assertCount(4, array_unique($seen), 'each pole type has its own drawing');
        self::assertNotSame(LightAtlasPinDrawings::pole('other'), $seen['conical']);
        self::assertSame(['conical', 'lattice', 'hinged', 'roof', 'other'], LightAtlasPinDrawings::poleCodes());
    }

    public function test_unknown_or_missing_pole_code_falls_back_to_other(): void
    {
        $other = LightAtlasPinDrawings::pole('other');

        self::assertSame($other, LightAtlasPinDrawings::pole(null));
        self::assertSame($other, LightAtlasPinDrawings::pole(''));
        self::assertSame($other, LightAtlasPinDrawings::pole('no-such-mast'));
        self::assertSame($other, LightAtlasPinDrawings::pole('<script>alert(1)</script>'));
        self::assertStringNotContainsString('alert', LightAtlasPinDrawings::pole('<script>alert(1)</script>'));
    }

    public function test_roof_pole_uses_the_roof_drawing(): void
    {
        $roof = LightAtlasPinDrawings::pole('roof');
        $file = trim((string) file_get_contents(self::PINS_DIR.'/pole-roof.svg'));

        self::assertSame($file, $roof);
        self::assertStringContainsString($this->pinsJson()['pole']['types']['roof']['silhouette'], $roof);
        self::assertStringContainsString('M16,2L31,13V18H1V13Z', $roof);
        self::assertNotSame(LightAtlasPinDrawings::pole('other'), $roof);
    }

    public function test_every_terrain_code_has_a_field_svg_and_ok_state_equals_the_reference_file(): void
    {
        $codes = TerrainPinCatalog::codes();
        self::assertCount(19, $codes);
        self::assertEqualsCanonicalizing($codes, LightAtlasPinDrawings::fieldCodes());

        $seen = [];
        foreach ($codes as $code) {
            $svg = LightAtlasPinDrawings::field($code);
            $this->assertValidSvg($svg);
            self::assertStringContainsString('viewBox="-18 -18 36 36"', $svg);
            self::assertSame(trim((string) file_get_contents(self::PINS_DIR."/field-{$code}.svg")), $svg, $code);
            $seen[$svg] = true;
        }

        self::assertCount(19, $seen, 'each sport has its own drawing');
    }

    public function test_unknown_field_code_is_a_plain_tile_not_a_sport_drawing(): void
    {
        $svg = LightAtlasPinDrawings::field('curling');
        $this->assertValidSvg($svg);

        self::assertSame($svg, LightAtlasPinDrawings::field(null));
        self::assertStringContainsString('<circle cx="0" cy="0"', $svg);
        foreach (LightAtlasPinDrawings::fieldCodes() as $code) {
            self::assertNotSame(LightAtlasPinDrawings::field($code), $svg);
        }
    }

    public function test_board_svg_is_valid_and_ok_state_equals_the_reference_file(): void
    {
        $svg = LightAtlasPinDrawings::board();
        $this->assertValidSvg($svg);

        self::assertStringContainsString('viewBox="0 0 28 34"', $svg);
        self::assertSame(trim((string) file_get_contents(self::PINS_DIR.'/board.svg')), $svg);
        self::assertSame($svg, LightAtlasPinDrawings::board('ok'));
    }

    public function test_every_pole_ok_state_equals_its_reference_file(): void
    {
        foreach (LightAtlasPinDrawings::poleCodes() as $code) {
            self::assertSame(
                trim((string) file_get_contents(self::PINS_DIR."/pole-{$code}.svg")),
                LightAtlasPinDrawings::pole($code),
                $code,
            );
        }
    }

    public function test_anchor_is_the_foot_of_the_pole(): void
    {
        self::assertSame([16, 43], LightAtlasPinDrawings::poleAnchor());
        self::assertSame(LightAtlasPinDrawings::poleAnchor(), $this->pinsJson()['pole']['anchor']);
        self::assertSame(['x' => 16, 'y' => 43, 'width' => 32, 'height' => 46], LightAtlasPinDrawings::anchor('pole'));
        self::assertSame(['x' => 14, 'y' => 17, 'width' => 28, 'height' => 34], LightAtlasPinDrawings::anchor('board'));
        self::assertSame(['x' => 18, 'y' => 18, 'width' => 36, 'height' => 36], LightAtlasPinDrawings::anchor('field'));
    }

    public function test_rendered_size_of_each_kind_is_the_one_in_the_reference_files(): void
    {
        self::assertSame([28, 40], LightAtlasPinDrawings::size('pole'));
        self::assertSame([36, 36], LightAtlasPinDrawings::size('field'));
        self::assertSame([24, 29], LightAtlasPinDrawings::size('board'));
    }

    public function test_the_four_states_of_the_json_are_exposed(): void
    {
        self::assertSame(['ok', 'selected', 'fault', 'pending'], LightAtlasPinDrawings::states());
        self::assertSame(array_keys($this->pinsJson()['states']), LightAtlasPinDrawings::states());
    }

    public function test_each_state_renders_its_colours_for_field_pole_and_board(): void
    {
        foreach ($this->pinsJson()['states'] as $state => $c) {
            $poleSvg = LightAtlasPinDrawings::pole('conical', $state);
            $fieldSvg = LightAtlasPinDrawings::field('soccer', $state);
            $boardSvg = LightAtlasPinDrawings::board($state);

            foreach ([$poleSvg, $fieldSvg, $boardSvg] as $svg) {
                $this->assertValidSvg($svg);
                self::assertStringContainsString('stroke="'.$c['ring'].'"', $svg, "$state ring");
                self::assertStringContainsString('fill="'.$c['body'].'"', $svg, "$state body");
                self::assertStringContainsString('fill="'.$c['ink'].'"', $svg, "$state ink");
                self::assertStringContainsString('stroke="'.$c['edge'].'"', $svg, "$state edge");

                if ($c['dash'] === 'none') {
                    self::assertStringNotContainsString('stroke-dasharray', $svg, $state);
                } else {
                    self::assertStringContainsString('stroke-dasharray="'.$c['dash'].'"', $svg, $state);
                }
            }
        }

        // The colours the design approved, spelled out.
        self::assertStringContainsString('fill="#00aeef"', LightAtlasPinDrawings::pole('hinged', 'selected'));
        self::assertStringContainsString('fill="#b80065"', LightAtlasPinDrawings::board('fault'));
        self::assertStringContainsString('stroke="#006e99"', LightAtlasPinDrawings::field('tennis', 'pending'));
        self::assertStringContainsString('stroke-dasharray="4 2.6"', LightAtlasPinDrawings::field('tennis', 'pending'));
    }

    public function test_the_hole_of_a_field_glyph_follows_the_body_colour_of_the_state(): void
    {
        // padel has a «hole» path painted with the body colour.
        $svg = LightAtlasPinDrawings::field('padel', 'selected');

        self::assertSame(1, substr_count($svg, 'M-2.65,-6.2a0.85,0.85') );
        self::assertMatchesRegularExpression('/M-2\.65,-6\.2a0\.85[^"]*" fill="#00aeef"/', $svg);
    }

    public function test_unknown_state_falls_back_to_ok_and_never_echoes_input(): void
    {
        self::assertSame(LightAtlasPinDrawings::pole('roof'), LightAtlasPinDrawings::pole('roof', 'bogus'));
        self::assertSame(LightAtlasPinDrawings::board(), LightAtlasPinDrawings::board('"><script>x</script>'));
        self::assertStringNotContainsString('bogus', LightAtlasPinDrawings::field('golf', 'bogus'));
    }

    public function test_a_tennis_glyph_keeps_its_rotation(): void
    {
        self::assertStringContainsString('<g transform="rotate(35)"', LightAtlasPinDrawings::field('tennis'));
        self::assertStringNotContainsString('rotate', LightAtlasPinDrawings::field('soccer'));
    }

    public function test_lattice_pole_keeps_its_cross_bracing_in_the_ink_colour(): void
    {
        $svg = LightAtlasPinDrawings::pole('lattice', 'selected');

        self::assertMatchesRegularExpression('/M12\.6,18\.5L20\.8,25\.5[^"]*" fill="none" stroke="#0b0b0f" stroke-width="1\.3"/', $svg);
        self::assertStringNotContainsString('stroke-width="1.3"', LightAtlasPinDrawings::pole('conical'));
    }

    public function test_data_uri_round_trips_the_svg(): void
    {
        $svg = LightAtlasPinDrawings::pole('roof');
        $uri = LightAtlasPinDrawings::dataUri($svg);

        self::assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        self::assertSame($svg, base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true));
    }

    public function test_there_is_no_site_drawing(): void
    {
        self::assertFalse(method_exists(LightAtlasPinDrawings::class, 'site'));
        self::assertFalse(method_exists(LightAtlasPinDrawings::class, 'complex'));
        self::assertSame([], glob(self::PINS_DIR.'/*site*') ?: []);
        self::assertSame([], glob(self::PINS_DIR.'/*complex*') ?: []);
    }

    public function test_asset_files_are_not_executable_and_the_svg_files_are_plain_svg(): void
    {
        $files = glob(self::PINS_DIR.'/*') ?: [];
        self::assertGreaterThanOrEqual(27, count($files)); // 25 svg + json + README

        foreach ($files as $file) {
            self::assertFalse(is_executable($file), "$file must not be executable");
            self::assertSame('0644', substr(sprintf('%o', fileperms($file)), -4), $file);
        }

        self::assertCount(25, glob(self::PINS_DIR.'/*.svg') ?: []);
        foreach (glob(self::PINS_DIR.'/*.svg') ?: [] as $file) {
            $this->assertValidSvg((string) file_get_contents($file));
        }
        self::assertFileExists(self::PINS_DIR.'/README.md');
        self::assertFileExists(self::PINS_DIR.'/pin-drawings.json');
    }

    public function test_the_api_pin_catalogs_are_untouched(): void
    {
        // The API keeps its own icons; the LightAtlas drawings never leak into it.
        self::assertStringNotContainsString('rgba(11,11,15', StructurePinCatalog::svg('roof'));
        self::assertSame(['conical', 'lattice', 'hinged', 'roof'], StructurePinCatalog::codes());
        self::assertCount(19, TerrainPinCatalog::codes());
    }
}
