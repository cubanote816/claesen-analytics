<?php

namespace Modules\Magazijn\Services;

use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * KNX-78 S8: el Excel de inventario (hoja "Inventaris <año>" + hoja "Tellingen").
 * Lo usan la API de la app y el panel. Nunca escribe fórmulas: los totales son valores
 * y todo texto va como cadena explícita, así "=..." no se interpreta.
 */
class StockExport
{
    private const NO_WAREHOUSE = 'Zonder magazijn';

    private const STOCK_HEAD = ['Magazijn', 'Positie', 'Artikelnummer', 'Barcode', 'Omschrijving', 'EP', 'Aantal', 'Totaal', 'Eenheid', 'Geteld door', 'Geteld op'];

    private const STOCK_WIDTHS = [18, 12, 20, 18, 48, 12, 11, 14, 10, 20, 18];

    private const HISTORY_HEAD = ['Datum', 'Magazijn', 'Positie', 'Artikelnummer', 'Barcode', 'Omschrijving', 'Vorige', 'Nieuw', 'Verschil', 'Gebruiker'];

    private const HISTORY_WIDTHS = [18, 18, 12, 20, 18, 48, 11, 11, 11, 20];

    private const EURO = '"€ "#,##0.00';

    private const DATETIME = 'dd-mm-yyyy hh:mm';

    private const HEADER_FILL = 'D9E2F3';

    private const TOTAL_FILL = 'F2F2F2';

    /** KNX-83 S6: a location assigned in the app, not yet in CAFCA. */
    private const APP_FILL = 'FFE0A3';

    private const LEGEND = 'Oranje = locatie toegewezen in de app, nog niet in CAFCA';

    public function write(string $path, bool $onlyCounted): void
    {
        $now = now()->setTimezone('Europe/Brussels');
        $products = $this->products($onlyCounted);

        $writer = new Writer;
        $writer->openToFile($path);

        $this->inventory($writer, $products, $onlyCounted, $now);

        $writer->addNewSheetAndMakeItCurrent();
        $this->history($writer);

        $writer->close();
    }

    /**
     * Agrupado por magazijn (sin magazijn al final) y dentro por posición natural y referencia.
     * Se carga entero (unos miles de filas) porque hay que ordenar y subtotalizar.
     *
     * @return array<string, list<Product>>
     */
    private function products(bool $onlyCounted): array
    {
        $groups = [];
        Product::with('stock.user')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('stock'))
            ->when($onlyCounted, fn ($q) => $q->whereHas('stock'))
            ->lazyById(500)
            ->each(function (Product $p) use (&$groups) {
                $warehouse = $p->effectiveWarehouse();
                $groups[$warehouse !== null && trim($warehouse) !== '' ? $warehouse : self::NO_WAREHOUSE][] = $p;
            });

        uksort($groups, fn (string $a, string $b) => ($a === self::NO_WAREHOUSE) <=> ($b === self::NO_WAREHOUSE) ?: $this->natural($a, $b));
        foreach ($groups as &$list) {
            usort($list, fn (Product $a, Product $b) => $this->positionOrder($this->position($a), $this->position($b)) ?: $this->natural($a->reference, $b->reference));
        }

        return $groups;
    }

    /** Sin posición, al final del grupo. */
    /**
     * The CAFCA position only. Without one, the mirror keeps the warehouse name in `location` so the
     * app has something to show (CafcaProduct::fromRow); in the Excel that is the Magazijn column.
     */
    private function position(Product $p): ?string
    {
        // KNX-83: without a CAFCA position, the one assigned from the app
        if ($p->hasAppLocation()) {
            return $p->app_position;
        }

        $location = $p->location !== null ? trim($p->location) : null;

        return $location === '' || ($p->warehouse !== null && $location === trim($p->warehouse)) ? null : $location;
    }

    private function positionOrder(?string $a, ?string $b): int
    {
        return (($a === null || $a === '') <=> ($b === null || $b === '')) ?: $this->natural((string) $a, (string) $b);
    }

    /** Orden natural: "2" < "06" < "10", sin distinguir mayúsculas; los ceros iniciales no cuentan. */
    private function natural(string $a, string $b): int
    {
        $parts = static fn (string $s): array => preg_split('/(\d+)/', mb_strtolower($s), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $left = $parts($a);
        $right = $parts($b);

        foreach ($left as $i => $x) {
            if (! isset($right[$i])) {
                return 1;
            }
            $y = $right[$i];
            $order = ctype_digit($x) && ctype_digit($y)
                ? (ltrim($x, '0') === ltrim($y, '0') ? 0 : (strlen(ltrim($x, '0')) <=> strlen(ltrim($y, '0')) ?: strcmp(ltrim($x, '0'), ltrim($y, '0'))))
                : strcmp($x, $y);
            if ($order !== 0) {
                return $order <=> 0;
            }
        }

        return count($right) > count($left) ? -1 : strcmp($a, $b) <=> 0;
    }

    /** @param array<string, list<Product>> $groups */
    private function inventory(Writer $writer, array $groups, bool $onlyCounted, \DateTimeInterface $now): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Inventaris '.$now->format('Y'));
        $this->widths($sheet, self::STOCK_WIDTHS);

        $plain = new Style;
        $app = (new Style)->setBackgroundColor(self::APP_FILL);
        $euro = (new Style)->setFormat(self::EURO);
        $date = (new Style)->setFormat(self::DATETIME);
        $boldTotal = (new Style)->setFontBold()->setBackgroundColor(self::TOTAL_FILL);
        $boldEuro = (new Style)->setFontBold()->setBackgroundColor(self::TOTAL_FILL)->setFormat(self::EURO);

        $count = array_sum(array_map('count', $groups));
        $writer->addRow(new Row([$this->text('Electro Bertels · Inventaris '.$now->format('Y'))], (new Style)->setFontBold()->setFontSize(16)));
        $writer->addRow(new Row([$this->text(sprintf('Geëxporteerd %s · %d artikelen%s', $now->format('d-m-Y H:i'), $count, $onlyCounted ? ' · alleen getelde artikelen' : ''))], (new Style)->setFontColor('595959')));
        // The legend takes the blank row, so the header stays on row 4; only when a cell uses the colour
        $fromApp = false;
        foreach ($groups as $products) {
            $fromApp = $fromApp || array_filter($products, fn (Product $p) => $p->hasAppLocation()) !== [];
        }
        $writer->addRow($fromApp ? new Row([$this->text(self::LEGEND)], (new Style)->setFontItalic()->setFontColor('595959')->setBackgroundColor(self::APP_FILL)) : new Row([]));
        $writer->addRow(new Row(array_map(fn (string $h) => $this->text($h, $this->header()), self::STOCK_HEAD)));
        $headerRow = 4;

        $rowNumber = $headerRow;
        $grand = 0.0;
        foreach ($groups as $warehouse => $products) {
            $subtotal = 0.0;
            foreach ($products as $p) {
                $quantity = $p->stock?->quantity;
                $price = $p->unit_price;
                $total = $quantity !== null && $price !== null ? round((float) $price * (float) $quantity, 4) : null;
                $subtotal += $total ?? 0;
                $location = $p->hasAppLocation() ? $app : $plain;
                $writer->addRow(new Row([
                    $this->text($warehouse, $location), $this->text($this->position($p), $location), $this->text($p->reference, $plain), $this->text($p->barcode, $plain),
                    $this->text($p->name, $plain), $this->number($price, 4, $euro), $this->number($quantity, 3, $plain), $this->number($total, 4, $euro),
                    $this->text($p->unit, $plain), $this->text($p->stock?->user?->name, $plain), $this->date($p->stock?->counted_at, $date),
                ]));
                $rowNumber++;
            }
            $grand += $subtotal;
            $writer->addRow($this->totalRow('Subtotaal '.$warehouse, $subtotal, $boldTotal, $boldEuro));
            $rowNumber++;
        }

        if ($rowNumber > $headerRow) {
            // El filtro cubre cabecera y datos; la fila TOTAAL queda fuera para que no se filtre
            $sheet->setAutoFilter(new AutoFilter(0, $headerRow, count(self::STOCK_HEAD) - 1, $rowNumber));
        }
        $writer->addRow($this->totalRow('TOTAAL', $grand, $boldTotal, $boldEuro));
        $sheet->setSheetView((new SheetView)->setFreezeRow($headerRow + 1));
    }

    private function history(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Tellingen');
        $this->widths($sheet, self::HISTORY_WIDTHS);
        $date = (new Style)->setFormat(self::DATETIME);
        $plain = new Style;

        $writer->addRow(new Row(array_map(fn (string $h) => $this->text($h, $this->header()), self::HISTORY_HEAD)));
        $rows = 1;

        // Más reciente primero
        StockCount::with(['product', 'user'])->lazyByIdDesc(500)->each(function (StockCount $c) use ($writer, &$rows, $date, $plain) {
            $p = $c->product;
            $writer->addRow(new Row([
                $this->date($c->created_at, $date), $this->text($p->effectiveWarehouse(), $plain), $this->text($this->position($p), $plain), $this->text($p->reference, $plain),
                $this->text($p->barcode, $plain), $this->text($p->name, $plain),
                $this->number($c->previous_quantity, 3, $plain), $this->number($c->quantity, 3, $plain),
                $this->number((float) $c->quantity - (float) $c->previous_quantity, 3, $plain), $this->text($c->user?->name, $plain),
            ]));
            $rows++;
        });

        $sheet->setAutoFilter(new AutoFilter(0, 1, count(self::HISTORY_HEAD) - 1, $rows));
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
    }

    private function totalRow(string $label, float $total, Style $text, Style $euro): Row
    {
        $cells = array_fill(0, count(self::STOCK_HEAD), $this->text(null, $text));
        $cells[0] = $this->text($label, $text);
        $cells[7] = new Cell\NumericCell(round($total, 4), $euro);

        return new Row($cells);
    }

    private function header(): Style
    {
        return (new Style)->setFontBold()->setBackgroundColor(self::HEADER_FILL);
    }

    /** @param list<int> $widths */
    private function widths(Sheet $sheet, array $widths): void
    {
        foreach ($widths as $i => $width) {
            $sheet->setColumnWidth($width, $i + 1);
        }
    }

    /** StringCell explícito: conserva ceros iniciales y evita que "=..." se convierta en fórmula. */
    private function text(?string $value, ?Style $style = null): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, $style) : new Cell\StringCell($value, $style);
    }

    private function number(string|float|null $value, int $decimals, Style $style): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, $style) : new Cell\NumericCell(round((float) $value, $decimals), $style);
    }

    private function date(?\DateTimeInterface $value, Style $style): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, $style) : new Cell\DateTimeCell($value, $style);
    }
}
