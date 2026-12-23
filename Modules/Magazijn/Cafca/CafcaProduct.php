<?php

namespace Modules\Magazijn\Cafca;

use Modules\Magazijn\Services\Barcode;

/** Un artículo de stock de CAFCA, ya limpio. */
final readonly class CafcaProduct
{
    public function __construct(
        public string $cafcaId,
        public string $reference,
        public ?string $barcode,
        public string $name,
        public ?string $brand,
        public ?string $unit,
        public ?string $warehouse,
        public ?string $location,
        public ?string $otherLocations,
        public ?string $unitPrice = null,
        /** KNX-83: the raw CAFCA position (null when CAFCA only knows the warehouse). */
        public ?string $position = null,
    ) {}

    /**
     * @param  array<string, mixed>  $row  fila de stock
     * @param  list<array{warehouse: ?string, position: ?string}>  $places  la preferida primero
     */
    public static function fromRow(array $row, array $places = []): self
    {
        $clean = static function (mixed $value): ?string {
            $value = trim((string) ($value ?? ''));

            return $value === '' ? null : $value;
        };

        // En CAFCA la clave es doble: el mismo art_id puede existir como material y como equipo
        $id = $row['art_id'].'-'.$row['art_type'];
        $reference = $clean($row['call_id'] ?? null) ?? $id;
        $barcode = Barcode::normalize($clean($row['barcode'] ?? null) ?? '');

        $names = array_values(array_unique(array_filter(array_map(
            static fn (array $place) => $clean($place['position']) ?? $clean($place['warehouse']),
            $places,
        ))));

        // costprice de CAFCA: vacío o no numérico = sin precio
        $price = $row['unit_price'] ?? null;
        $price = is_numeric($price) ? number_format((float) $price, 4, '.', '') : null;

        return new self(
            $id,
            $reference,
            $barcode === '' ? null : $barcode,
            $clean($row['name'] ?? null) ?? $reference,
            $clean($row['brand'] ?? null),
            $clean($row['unit'] ?? null),
            $clean($places[0]['warehouse'] ?? null),
            $names[0] ?? null,
            count($names) > 1 ? mb_substr(implode(', ', array_slice($names, 1)), 0, 255) : null,
            $price,
            $clean($places[0]['position'] ?? null) === null ? null : mb_substr($clean($places[0]['position']), 0, 100),
        );
    }

    /** @return array<string, ?string> */
    public function toMirror(): array
    {
        return [
            'cafca_id' => $this->cafcaId,
            'reference' => $this->reference,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'brand' => $this->brand,
            'unit' => $this->unit,
            'warehouse' => $this->warehouse,
            'location' => $this->location,
            'cafca_position' => $this->position,
            'other_locations' => $this->otherLocations,
            'unit_price' => $this->unitPrice,
        ];
    }
}
