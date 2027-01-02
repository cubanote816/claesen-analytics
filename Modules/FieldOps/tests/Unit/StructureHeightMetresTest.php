<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Unit;

use Modules\FieldOps\Services\StructureHeightSync;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 022 A2: the backoffice speaks metres, the database and the API keep centimetres. This is the one place
 * that converts (18,5 m <-> 1850).
 */
class StructureHeightMetresTest extends TestCase
{
    public function test_it_converts_centimetres_to_metres(): void
    {
        $this->assertSame(18.5, StructureHeightSync::cmToMetres(1850));
        $this->assertSame(3.0, StructureHeightSync::cmToMetres(StructureHeightSync::MIN_HEIGHT_CM));
        $this->assertSame(80.0, StructureHeightSync::cmToMetres(StructureHeightSync::MAX_HEIGHT_CM));
        $this->assertNull(StructureHeightSync::cmToMetres(null));
    }

    public function test_it_converts_metres_to_centimetres(): void
    {
        $this->assertSame(1850, StructureHeightSync::metresToCm(18.5));
        $this->assertSame(1850, StructureHeightSync::metresToCm('18.5'));
        $this->assertSame(1850, StructureHeightSync::metresToCm('18,5'));
        $this->assertSame(1855, StructureHeightSync::metresToCm('18,55'));
        $this->assertSame(1850, StructureHeightSync::metresToCm(' 18,50 '));
        $this->assertSame(900, StructureHeightSync::metresToCm(9));
        $this->assertSame(300, StructureHeightSync::metresToCm('3'));
        $this->assertSame(8000, StructureHeightSync::metresToCm('80,00'));
        $this->assertNull(StructureHeightSync::metresToCm(null));
        $this->assertNull(StructureHeightSync::metresToCm(''));
        $this->assertNull(StructureHeightSync::metresToCm('abc'));
        $this->assertNull(StructureHeightSync::metresToCm('18.555'));
    }

    public function test_the_round_trip_is_exact_for_every_allowed_height(): void
    {
        for ($cm = StructureHeightSync::MIN_HEIGHT_CM; $cm <= StructureHeightSync::MAX_HEIGHT_CM; $cm++) {
            $this->assertSame($cm, StructureHeightSync::metresToCm(StructureHeightSync::cmToMetres($cm)));
            $this->assertSame($cm, StructureHeightSync::metresToCm(StructureHeightSync::formatMetresNumber($cm, 'nl')));
            $this->assertSame($cm, StructureHeightSync::metresToCm(StructureHeightSync::formatMetresNumber($cm, 'en')));
        }
    }

    /**
     * @return array<string, array{mixed, ?string}>
     */
    public static function metresErrors(): array
    {
        return [
            'empty' => [null, null],
            'blank' => ['  ', null],
            'comma' => ['18,5', null],
            'dot' => ['18.5', null],
            'integer' => ['9', null],
            'float' => [18.5, null],
            'minimum' => ['3', null],
            'minimum with decimals' => ['3,00', null],
            'maximum' => ['80', null],
            'maximum with decimals' => ['80.00', null],
            'just under the minimum' => ['2.99', StructureHeightSync::METRES_ERROR_RANGE],
            'just over the maximum' => ['80,01', StructureHeightSync::METRES_ERROR_RANGE],
            'way over' => ['123456789012345678901', StructureHeightSync::METRES_ERROR_RANGE],
            'too many decimals' => ['18.555', StructureHeightSync::METRES_ERROR_DECIMALS],
            'too many decimals and out of range' => ['2,999', StructureHeightSync::METRES_ERROR_DECIMALS],
            'text' => ['high', StructureHeightSync::METRES_ERROR_INVALID],
            'unit typed' => ['18,5 m', StructureHeightSync::METRES_ERROR_INVALID],
            'negative' => ['-5', StructureHeightSync::METRES_ERROR_INVALID],
            'two separators' => ['1,8,5', StructureHeightSync::METRES_ERROR_INVALID],
            'array' => [[18], StructureHeightSync::METRES_ERROR_INVALID],
        ];
    }

    #[DataProvider('metresErrors')]
    public function test_it_names_why_a_typed_height_is_rejected(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, StructureHeightSync::metresError($value));
    }

    public function test_the_limits_in_metres_come_from_the_centimetre_constants(): void
    {
        $this->assertSame(300, StructureHeightSync::MIN_HEIGHT_CM);
        $this->assertSame(8000, StructureHeightSync::MAX_HEIGHT_CM);
        $this->assertNull(StructureHeightSync::metresError(StructureHeightSync::MIN_HEIGHT_CM / 100));
        $this->assertNull(StructureHeightSync::metresError(StructureHeightSync::MAX_HEIGHT_CM / 100));
    }

    public function test_it_formats_the_height_per_locale(): void
    {
        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertSame('18,5 m', StructureHeightSync::formatMetres(1850, $locale));
            $this->assertSame('18,55 m', StructureHeightSync::formatMetres(1855, $locale));
            $this->assertSame('9 m', StructureHeightSync::formatMetres(900, $locale));
            $this->assertSame('10 m', StructureHeightSync::formatMetres(1000, $locale));
            $this->assertSame('18,5', StructureHeightSync::formatMetresNumber(1850, $locale));
        }

        $this->assertSame('18.5 m', StructureHeightSync::formatMetres(1850, 'en'));
        $this->assertSame('3 m', StructureHeightSync::formatMetres(300, 'en'));
        $this->assertSame('80 m', StructureHeightSync::formatMetres(8000, 'en'));
        $this->assertSame('18.5', StructureHeightSync::formatMetresNumber(1850, 'en'));
        $this->assertNull(StructureHeightSync::formatMetres(null, 'en'));

        app()->setLocale('fr');
        $this->assertSame('18,5 m', StructureHeightSync::formatMetres(1850));
    }

    public function test_the_form_payload_is_turned_into_height_cm_and_the_legacy_height(): void
    {
        $data = StructureHeightSync::applyToPayload(StructureHeightSync::applyMetresToPayload([
            'height_m' => '18,5',
            'lat' => 1,
        ]));

        $this->assertSame(1850, $data['height_cm']);
        $this->assertSame(19, $data['height']);
        $this->assertSame(1, $data['lat']);
        $this->assertArrayNotHasKey('height_m', $data);

        $cleared = StructureHeightSync::applyToPayload(StructureHeightSync::applyMetresToPayload(['height_m' => null]));

        $this->assertNull($cleared['height_cm']);
        $this->assertNull($cleared['height']);
    }

    public function test_a_payload_without_the_form_field_is_left_alone(): void
    {
        $this->assertSame(['height_cm' => 900], StructureHeightSync::applyMetresToPayload(['height_cm' => 900]));
        $this->assertSame(['lat' => 1], StructureHeightSync::applyMetresToPayload(['lat' => 1]));
    }

    public function test_the_api_payload_sync_is_unchanged(): void
    {
        $this->assertEquals(['height' => 19, 'height_cm' => 1850], StructureHeightSync::applyToPayload(['height_cm' => 1850]));
        $this->assertEquals(['height' => 9, 'height_cm' => 900], StructureHeightSync::applyToPayload(['height' => 9]));
    }
}
