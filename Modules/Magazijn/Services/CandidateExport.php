<?php

namespace Modules\Magazijn\Services;

use Modules\Magazijn\Models\Candidate;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * MAG-11 S5: the candidates the office has to create in CAFCA by hand, in the order CAFCA asks for the fields
 * (reference / supplier reference, description, brand, unit, EAN, warehouse, position, quantity, reporter),
 * in the professional layout of StockExport. Never writes formulas: every text is an explicit string.
 */
class CandidateExport
{
    private const NO_WAREHOUSE = 'Zonder magazijn';

    private const HEAD = ['Referentie / lev.ref.', 'Omschrijving', 'Merk', 'Eenheid', 'EAN', 'Magazijn', 'Positie', 'Aantal', 'Gemeld door'];

    private const WIDTHS = [22, 48, 18, 10, 18, 18, 12, 11, 20];

    private const HEADER_FILL = 'D9E2F3';

    /** @param list<int> $ids */
    public function write(string $path, array $ids): void
    {
        $now = now()->setTimezone('Europe/Brussels');
        $candidates = $this->candidates($ids);

        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Nieuwe producten');
        $this->widths($sheet);

        $writer->addRow(new Row([$this->text('Electro Bertels · Nieuwe producten voor CAFCA')], (new Style)->setFontBold()->setFontSize(16)));
        $writer->addRow(new Row([$this->text(sprintf('Geëxporteerd %s · %d regels', $now->format('d-m-Y H:i'), count($candidates)))], (new Style)->setFontColor('595959')));
        $writer->addRow(new Row([]));
        $header = (new Style)->setFontBold()->setBackgroundColor(self::HEADER_FILL);
        $writer->addRow(new Row(array_map(fn (string $h) => $this->text($h, $header), self::HEAD)));

        $plain = new Style;
        foreach ($candidates as $candidate) {
            $quantity = $candidate->latestCount?->quantity;
            $writer->addRow(new Row([
                $this->text($candidate->supplier_reference, $plain),
                $this->text($candidate->description, $plain),
                $this->text($candidate->brand, $plain),
                $this->text($candidate->unit, $plain),
                $this->text($candidate->barcode, $plain),
                $this->text($candidate->warehouse, $plain),
                $this->text($candidate->position, $plain),
                $quantity === null ? new Cell\EmptyCell(null, $plain) : new Cell\NumericCell(round((float) $quantity, 3), $plain),
                $this->text($candidate->reporter?->name, $plain),
            ]));
        }

        if ($candidates !== []) {
            $sheet->setAutoFilter(new AutoFilter(0, 4, count(self::HEAD) - 1, 4 + count($candidates)));
        }
        $sheet->setSheetView((new SheetView)->setFreezeRow(5));

        $writer->close();
    }

    /**
     * By warehouse in natural order (none last), then position and description.
     *
     * @param  list<int>  $ids
     * @return list<Candidate>
     */
    private function candidates(array $ids): array
    {
        $candidates = Candidate::with(['latestCount', 'reporter'])->whereIn('id', $ids)->get()->all();
        $warehouse = static fn (Candidate $c): string => $c->warehouse !== null && trim($c->warehouse) !== '' ? $c->warehouse : self::NO_WAREHOUSE;

        usort($candidates, static fn (Candidate $a, Candidate $b) => ($warehouse($a) === self::NO_WAREHOUSE) <=> ($warehouse($b) === self::NO_WAREHOUSE)
            ?: strnatcasecmp($warehouse($a), $warehouse($b))
            ?: ((($a->position === null) <=> ($b->position === null)) ?: strnatcasecmp((string) $a->position, (string) $b->position))
            ?: strnatcasecmp($a->description, $b->description)
            ?: $a->id <=> $b->id);

        return $candidates;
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
}
