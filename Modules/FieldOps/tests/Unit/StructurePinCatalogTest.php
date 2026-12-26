<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Unit;

use Modules\FieldOps\Support\StructurePinCatalog;
use Tests\TestCase;

class StructurePinCatalogTest extends TestCase
{
    public function test_definitions_expose_the_four_mast_codes(): void
    {
        self::assertSame(['conical', 'lattice', 'hinged', 'roof'], StructurePinCatalog::codes());
    }

    public function test_lattice_and_hinged_are_distinct_drawings_and_hinged_keeps_its_hinge(): void
    {
        $lattice = StructurePinCatalog::find('lattice');
        $hinged = StructurePinCatalog::find('hinged');

        self::assertNotNull($lattice);
        self::assertStringContainsString('<svg viewBox="0 0 160 230"', $lattice['svg']);
        self::assertNotSame($hinged['svg'], $lattice['svg']);
        self::assertNotSame(StructurePinCatalog::find('conical')['svg'], $lattice['svg']);
        self::assertStringContainsString('<circle cx="80" cy="150" r="16"', $hinged['svg']);
        self::assertStringNotContainsString('<circle cx="80" cy="150" r="16"', $lattice['svg']);
    }

    public function test_every_pin_label_exists_in_all_four_locales(): void
    {
        $expected = [
            'nl' => ['lattice' => 'Vakwerkmast', 'hinged' => 'Kantelmast'],
            'en' => ['lattice' => 'Lattice mast', 'hinged' => 'Hinged mast'],
            'fr' => ['lattice' => 'Mât treillis', 'hinged' => 'Mât rabattable'],
            'de' => ['lattice' => 'Gittermast', 'hinged' => 'Klappmast'],
        ];

        foreach ($expected as $locale => $labels) {
            foreach (StructurePinCatalog::definitions() as $pin) {
                $label = trans($pin['labelKey'], [], $locale);

                self::assertNotSame($pin['labelKey'], $label, "{$locale}: {$pin['labelKey']} is missing");
            }

            foreach ($labels as $code => $text) {
                self::assertSame($text, trans("fieldops::resource.catalogs.structure_pin_catalog.{$code}", [], $locale));
            }
        }
    }

    public function test_find_returns_the_matching_definition(): void
    {
        $pin = StructurePinCatalog::find('hinged');

        self::assertNotNull($pin);
        self::assertSame('hinged', $pin['code']);
        self::assertStringContainsString('<svg', $pin['svg']);
    }

    public function test_find_returns_null_for_an_unknown_or_missing_code(): void
    {
        self::assertNull(StructurePinCatalog::find('other'));
        self::assertNull(StructurePinCatalog::find(null));
    }

    public function test_fallback_svg_is_a_standalone_svg_document(): void
    {
        $svg = StructurePinCatalog::fallbackSvg();

        self::assertStringContainsString('<svg', $svg);
        self::assertStringContainsString('viewBox="0 0 160 230"', $svg);
    }
}
