<?php

namespace Modules\Magazijn\Tests;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * KNX-82: a small invented Inventaris.xlsx with the layout of the real one (sheets "2026" then "2025",
 * header in row 1, "outside CAFCA" rows 2–259, CAFCA rows from 260). Never the real file.
 */
final class InventoryWorkbookFixture
{
    private const HEADER = ['jaar is aangepast', null, 'artikelnummer', 'omschrijving', 'EP', null, 'totaal'];

    public static function build(string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('2026');
        self::sheet($writer, [
            2 => [null, null, 'OUT-1', 'Buiten artikel 1', 2.5, 1],
            260 => ['Magazijn', '10', 'ARM-LED-400', 'Led-armatuur', 3.2332, 4],
            261 => ['Magazijn', '11', ' arm-led-400', 'Led-armatuur', 3.2332, 1.5],
            262 => ['Magazijn', '12', 'KAB-EXVB-4X16', 'Grondkabel', 12.75, 3],
            263 => ['Magazijn', '13', 'MOF-GIET-16', 'Gietmof', 0.5, 9],
            264 => ['Magazijn', '14', 'NOPE-1', 'Onbekend artikel', 1, 2],
            265 => ['Magazijn', '15', 'KAB-SCH-16', 'Kabelschoen', 0.2, null],
        ]);

        $writer->addNewSheetAndMakeItCurrent();
        $writer->getCurrentSheet()->setName('2025');
        self::sheet($writer, [
            2 => [null, null, 'OUT-1', 'Buiten artikel 1', 2.5, 4, 'formula'],
            3 => [null, null, 'OUT-2', 'Buiten artikel 2', 1, 10, 10],
            260 => ['Magazijn', '10', 'ARM-LED-400', 'Led-armatuur', 3.2332, 2, 'cached:6.4664'],
            261 => ['Magazijn', '11', 'arm-led-400 ', 'Led-armatuur', 3.2332, 3],
            262 => ['Bestelwagen 1', null, 'KAB-EXVB-4X16', 'Grondkabel', 12.75, 10, 'formula'],
            263 => ['Magazijn', '13', 'UNKNOWN-9', 'Onbekend artikel', 2, 5, 'formula'],
            264 => ['Magazijn', '14', 'MOF-GIET-16', 'Gietmof', 0.5, 7, 'formula'],
            265 => ['Magazijn', '15', 'KAB-SCH-16', 'Kabelschoen', 0.2, null],
            266 => [null, null, null, null, null, null, 'sum'],
        ]);

        $writer->close();
    }

    /** @param array<int, list<mixed>> $rows keyed by sheet row; gaps are written as blank rows */
    private static function sheet(Writer $writer, array $rows): void
    {
        $writer->addRow(new Row(array_map(fn ($v) => self::cell($v), self::HEADER)));
        for ($n = 2; $n <= max(array_keys($rows)); $n++) {
            $writer->addRow(isset($rows[$n]) ? self::row($n, $rows[$n]) : new Row([new Cell\StringCell('', null)]));
        }
    }

    private static function row(int $n, array $values): Row
    {
        $cells = [];
        foreach (array_slice($values, 0, 6) as $value) {
            $cells[] = self::cell($value);
        }
        $cells = array_pad($cells, 6, new Cell\EmptyCell(null, null));

        $total = $values[6] ?? null;
        $cells[] = match (true) {
            $total === 'formula' => new Cell\FormulaCell("=E$n*F$n", null),
            $total === 'sum' => new Cell\FormulaCell('=SUM(G260:G265)', null),
            is_string($total) && str_starts_with($total, 'cached:') => new Cell\FormulaCell("=E$n*F$n", null, (float) substr($total, 7)),
            default => self::cell($total),
        };

        return new Row($cells);
    }

    private static function cell(mixed $value): Cell
    {
        return match (true) {
            $value === null => new Cell\EmptyCell(null, null),
            is_int($value) || is_float($value) => new Cell\NumericCell($value, null),
            default => new Cell\StringCell((string) $value, null),
        };
    }
}
