<?php

namespace Modules\Magazijn\Services;

use Modules\Magazijn\Support\InventoryRow;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * KNX-82 S2: reads the office's Inventaris.xlsx. Columns: A magazijn, B positie, C artikelnummer,
 * D omschrijving, E EP, F aantal (counted), G totaal (a formula E×F in the real file).
 * Row 1 is the header. Rows 2–259 are the "outside CAFCA" block, rows 260+ the CAFCA block;
 * whether a row matches a product is decided later by the artikelnummer, not by the block.
 * Rows with neither artikelnummer nor omschrijving (the SUM row, blank rows) are skipped.
 */
class InventoryWorkbookReader
{
    public const FIRST_CAFCA_ROW = 260;

    /** @return list<string> */
    public function sheetNames(string $path): array
    {
        $reader = $this->open($path);
        try {
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $names[] = $sheet->getName();
            }

            return $names;
        } finally {
            $reader->close();
        }
    }

    /** @return list<InventoryRow> in sheet order */
    public function rows(string $path, string $sheetName): array
    {
        $reader = $this->open($path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() !== $sheetName) {
                    continue;
                }

                $rows = [];
                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number < 2 || ($parsed = $this->parse($number, $row)) === null) {
                        continue;
                    }
                    $rows[] = $parsed;
                }

                return $rows;
            }
        } finally {
            $reader->close();
        }

        throw new \InvalidArgumentException("Sheet [$sheetName] not found.");
    }

    private function open(string $path): Reader
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true; // row numbers must stay the sheet's own

        $reader = new Reader($options);
        $reader->open($path);

        return $reader;
    }

    private function parse(int $number, Row $row): ?InventoryRow
    {
        $cells = $row->getCells();
        $reference = $this->text($cells[2] ?? null);
        $description = $this->text($cells[3] ?? null);
        if ($reference === null && $description === null) {
            return null;
        }

        $price = $this->number($cells[4] ?? null);
        $quantity = $this->number($cells[5] ?? null);
        // The total is E×F in the real file: a formula is always recomputed (its cached value may be
        // missing or stale); a typed value or a blank total follows the cell, else EP × aantal.
        $recomputed = $price !== null && $quantity !== null ? round($price * $quantity, 4) : null;
        $total = ($cells[6] ?? null) instanceof FormulaCell
            ? ($recomputed ?? $this->number($cells[6]))
            : ($this->number($cells[6] ?? null) ?? $recomputed);

        return new InventoryRow(
            sheetRow: $number,
            block: $number < self::FIRST_CAFCA_ROW ? InventoryRow::BLOCK_OUTSIDE : InventoryRow::BLOCK_CAFCA,
            warehouse: $this->text($cells[0] ?? null),
            position: $this->text($cells[1] ?? null),
            reference: $reference,
            description: $description,
            unitPrice: $price,
            quantity: $quantity,
            total: $total,
        );
    }

    private function value(mixed $cell): mixed
    {
        $value = $cell?->getValue();

        return $cell instanceof FormulaCell ? $cell->getComputedValue() : $value;
    }

    private function text(mixed $cell): ?string
    {
        $value = $this->value($cell);
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value; // a numeric artikelnummer such as 10234
        }
        if (! is_scalar($value) || is_bool($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function number(mixed $cell): ?float
    {
        $value = $this->value($cell);
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
