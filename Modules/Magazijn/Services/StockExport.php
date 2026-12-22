<?php

namespace Modules\Magazijn\Services;

use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockCount;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/** Genera el Excel por filas, sin cargar el catálogo entero en memoria. */
class StockExport
{
    private const STOCK_HEAD = ['Referentie', 'Barcode', 'Omschrijving', 'Merk', 'Magazijn', 'Locatie', 'Ook op', 'Eenheid', 'Voorraad', 'Geteld op', 'Geteld door', 'CAFCA-ID'];

    private const HISTORY_HEAD = ['Datum', 'Referentie', 'Omschrijving', 'Vorige', 'Nieuw', 'Verschil', 'Gebruiker'];

    public function write(string $path, bool $onlyCounted): void
    {
        $options = new Options;
        foreach ([18, 18, 46, 16, 16, 14, 18, 10, 12, 18, 20, 14] as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();
        $date = (new Style)->setFormat('dd/mm/yyyy hh:mm');

        $writer->getCurrentSheet()->setName('Voorraad');
        $writer->addRow(Row::fromValues(self::STOCK_HEAD, $bold));

        Product::with('stock.user')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('stock'))
            ->when($onlyCounted, fn ($q) => $q->whereHas('stock'))
            ->lazyById(500)
            ->each(fn (Product $p) => $writer->addRow(new Row([
                $this->text($p->reference), $this->text($p->barcode), $this->text($p->name), $this->text($p->brand),
                $this->text($p->warehouse), $this->text($p->location), $this->text($p->other_locations),
                $this->text($p->unit), $this->number($p->stock?->quantity),
                $this->date($p->stock?->counted_at, $date), $this->text($p->stock?->user?->name), $this->text($p->cafca_id),
            ])));

        $writer->addNewSheetAndMakeItCurrent()->setName('Tellingen');
        $writer->addRow(Row::fromValues(self::HISTORY_HEAD, $bold));

        StockCount::with(['product', 'user'])->lazyById(500)->each(fn (StockCount $c) => $writer->addRow(new Row([
            $this->date($c->created_at, $date), $this->text($c->product->reference), $this->text($c->product->name),
            $this->number($c->previous_quantity), $this->number($c->quantity),
            $this->number((float) $c->quantity - (float) $c->previous_quantity), $this->text($c->user->name),
        ])));

        $writer->close();
    }

    /** StringCell explícito: conserva ceros iniciales y evita que "=..." se convierta en fórmula. */
    private function text(?string $value): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, null) : new Cell\StringCell($value, null);
    }

    private function number(string|float|null $value): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, null) : new Cell\NumericCell(round((float) $value, 3), null);
    }

    private function date(?\DateTimeInterface $value, Style $style): Cell
    {
        return $value === null ? new Cell\EmptyCell(null, null) : new Cell\DateTimeCell($value, $style);
    }
}
