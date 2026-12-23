<?php

namespace Modules\Magazijn\Services;

use Modules\Magazijn\Models\InventoryArchiveLine;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * KNX-82 S6: one archived year of the Inventaris in the professional layout of StockExport:
 * grouped per magazijn with subtotals, the block outside CAFCA as its own group, a grand total.
 * Never writes formulas: totals are values and every text is an explicit string.
 */
class ArchiveExport
{
    public const OUTSIDE = 'Buiten CAFCA';

    private const NO_WAREHOUSE = 'Zonder magazijn';

    private const HEAD = ['Magazijn', 'Positie', 'Artikelnummer', 'Omschrijving', 'EP', 'Aantal', 'Totaal', 'In CAFCA', 'Rij'];

    private const WIDTHS = [18, 12, 20, 48, 12, 11, 14, 10, 8];

    private const TOTAL_COLUMN = 6;

    private const EURO = '"€ "#,##0.00';

    private const HEADER_FILL = 'D9E2F3';

    private const TOTAL_FILL = 'F2F2F2';

    public function write(string $path, int $year): void
    {
        $now = now()->setTimezone('Europe/Brussels');
        $groups = $this->groups($year);

        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName("Inventaris $year (archief)");
        $this->widths($sheet);

        $plain = new Style;
        $euro = (new Style)->setFormat(self::EURO);
        $boldTotal = (new Style)->setFontBold()->setBackgroundColor(self::TOTAL_FILL);
        $boldEuro = (new Style)->setFontBold()->setBackgroundColor(self::TOTAL_FILL)->setFormat(self::EURO);

        $count = array_sum(array_map('count', $groups));
        $writer->addRow(new Row([$this->text("Electro Bertels · Inventaris $year (archief)")], (new Style)->setFontBold()->setFontSize(16)));
        $writer->addRow(new Row([$this->text(sprintf('Geëxporteerd %s · %d regels · alleen lezen', $now->format('d-m-Y H:i'), $count))], (new Style)->setFontColor('595959')));
        $writer->addRow(new Row([]));
        $headerStyle = (new Style)->setFontBold()->setBackgroundColor(self::HEADER_FILL);
        $writer->addRow(new Row(array_map(fn (string $h) => $this->text($h, $headerStyle), self::HEAD)));
        $headerRow = 4;

        $rowNumber = $headerRow;
        $grand = 0.0;
        $outsideTotal = 0.0;
        foreach ($groups as $name => $lines) {
            $subtotal = 0.0;
            foreach ($lines as $line) {
                $subtotal += (float) $line->total;
                $writer->addRow(new Row([
                    $this->text($name, $plain), $this->text($line->position, $plain), $this->text($line->reference, $plain), $this->text($line->description, $plain),
                    $this->number($line->unit_price, 4, $euro), $this->number($line->quantity, 3, $plain), $this->number($line->total, 4, $euro),
                    $this->text($line->product_id !== null ? 'Ja' : 'Nee', $plain), new Cell\NumericCell($line->sheet_row, $plain),
                ]));
                $rowNumber++;
            }
            $grand += $subtotal;
            if ($name === self::OUTSIDE) {
                $outsideTotal = $subtotal;
            }
            $writer->addRow($this->totalRow('Subtotaal '.$name, $subtotal, $boldTotal, $boldEuro));
            $rowNumber++;
        }

        if ($rowNumber > $headerRow) {
            // The filter covers the header and the data; the TOTAAL rows stay outside it
            $sheet->setAutoFilter(new AutoFilter(0, $headerRow, count(self::HEAD) - 1, $rowNumber));
        }
        $writer->addRow($this->totalRow('TOTAAL', $grand, $boldTotal, $boldEuro));
        $writer->addRow($this->totalRow('Totaal CAFCA (zonder '.self::OUTSIDE.')', $grand - $outsideTotal, $boldTotal, $boldEuro));
        $sheet->setSheetView((new SheetView)->setFreezeRow($headerRow + 1));

        $writer->close();
    }

    /**
     * magazijns in natural order, "Zonder magazijn" after them and "Buiten CAFCA" last; inside a group
     * by position (none last) and then by sheet row.
     *
     * @return array<string, list<InventoryArchiveLine>>
     */
    private function groups(int $year): array
    {
        $groups = [];
        InventoryArchiveLine::where('year', $year)->lazyById(500)->each(function (InventoryArchiveLine $l) use (&$groups) {
            $name = $l->block === 'outside' ? self::OUTSIDE : ($l->warehouse !== null && trim($l->warehouse) !== '' ? $l->warehouse : self::NO_WAREHOUSE);
            $groups[$name][] = $l;
        });

        $rank = fn (string $name): int => match ($name) {
            self::OUTSIDE => 2,
            self::NO_WAREHOUSE => 1,
            default => 0,
        };
        uksort($groups, fn (string $a, string $b) => $rank($a) <=> $rank($b) ?: strnatcasecmp($a, $b));
        foreach ($groups as &$lines) {
            usort($lines, function (InventoryArchiveLine $a, InventoryArchiveLine $b) {
                $none = fn (InventoryArchiveLine $l) => $l->position === null || trim($l->position) === '';

                return ($none($a) <=> $none($b)) ?: strnatcasecmp((string) $a->position, (string) $b->position) ?: $a->sheet_row <=> $b->sheet_row;
            });
        }

        return $groups;
    }

    private function totalRow(string $label, float $total, Style $text, Style $euro): Row
    {
        $cells = array_fill(0, count(self::HEAD), $this->text(null, $text));
        $cells[0] = $this->text($label, $text);
        $cells[self::TOTAL_COLUMN] = new Cell\NumericCell(round($total, 4), $euro);

        return new Row($cells);
    }

    private function widths(Sheet $sheet): void
    {
        foreach (self::WIDTHS as $i => $width) {
            $sheet->setColumnWidth($width, $i + 1);
        }
    }

    /** Explicit StringCell: keeps leading zeros and stops "=..." from becoming a formula. */
    private function text(?string $value, ?Style $style = null): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, $style) : new Cell\StringCell($value, $style);
    }

    private function number(string|float|null $value, int $decimals, Style $style): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, $style) : new Cell\NumericCell(round((float) $value, $decimals), $style);
    }
}
