<?php

namespace Modules\Magazijn\Support;

/** KNX-82 S2: one data row of an Inventaris.xlsx sheet, already normalized. */
final readonly class InventoryRow
{
    public const BLOCK_CAFCA = 'cafca';

    public const BLOCK_OUTSIDE = 'outside';

    public function __construct(
        public int $sheetRow,
        public string $block,
        public ?string $warehouse,
        public ?string $position,
        public ?string $reference,
        public ?string $description,
        public ?float $unitPrice,
        public ?float $quantity,
        public ?float $total,
    ) {}

    /** Case-insensitive, trimmed artikelnummer used to look the product up. */
    public function key(): ?string
    {
        return $this->reference === null ? null : mb_strtolower($this->reference);
    }
}
