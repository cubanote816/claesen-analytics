<?php

namespace Modules\Magazijn\Cafca;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Magazijn\Services\CafcaWriteBack;

/**
 * Lee las tablas reales de CAFCA: stock, vendor, stock_location y location.
 * No necesita vistas ni permisos nuevos: solo SELECT.
 */
final class SqlServerCafcaProductSource implements CafcaHistorySource, CafcaProductSource
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $barcodeColumn,
        private readonly int $chunk = 500,
    ) {
        if (! preg_match('/^\w+$/', $barcodeColumn)) {
            throw new \InvalidArgumentException('Columna de código de barras no válida.');
        }

        // Segunda barrera. La primera debe ser el login SQL con permiso SELECT únicamente.
        $connection->beforeExecuting(static function (string $sql): void {
            if (! preg_match('/^\s*select\b/i', $sql)) {
                throw new \LogicException('CAFCA es de solo lectura: consulta bloqueada.');
            }
        });
    }

    public function all(): iterable
    {
        // Avanza por la clave, no por número de página: si CAFCA cambia a mitad, no se salta ningún artículo
        $last = null;
        do {
            $rows = $this->query()
                ->when($last, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                    ->where('s.art_id', '>', $last->art_id)
                    ->orWhere(fn (Builder $q) => $q->where('s.art_id', $last->art_id)->where('s.art_type', '>', $last->art_type))))
                ->orderBy('s.art_id')->orderBy('s.art_type')->limit($this->chunk)->get();
            yield from $this->hydrate($rows);
            $last = $rows->last();
        } while ($rows->count() === $this->chunk);
    }

    public function findByBarcodes(array $barcodes): array
    {
        return $this->hydrate($this->query()->whereIn("s.$this->barcodeColumn", $barcodes)->limit(20)->get());
    }

    public function search(string $term, int $limit): array
    {
        $grammar = $this->connection->getQueryGrammar();
        $id = 'cast('.$grammar->wrap('s.art_id').' as varchar(20))';
        $reference = $grammar->wrap('s.call_id');
        $name = $grammar->wrap('s.descr_l1');
        $barcode = $grammar->wrap("s.$this->barcodeColumn");
        // En SQL Server también "[" es comodín
        $like = static fn (string $text): string => (string) preg_replace('/[!%_\[]/', '!$0', $text);

        // La app muestra "10100-1" (art_id-art_type)
        if (preg_match('/^(\d{1,9})-(\d{1,4})$/', $term, $key)) {
            $exact = $this->hydrate($this->query()->where('s.art_id', (int) $key[1])->where('s.art_type', (int) $key[2])->get());
            if ($exact !== []) {
                return $exact;
            }
        }

        return $this->hydrate($this->query()
            ->where(function (Builder $query) use ($term, $id, $name, $reference, $like) {
                $query->whereRaw("$id like ? escape '!'", [$like($term).'%'])
                    ->orWhereRaw("$reference like ? escape '!'", ['%'.$like($term).'%'])
                    // Todas las palabras, en cualquier orden: "kabel 16" encuentra "Grondkabel 4x16"
                    ->orWhere(function (Builder $query) use ($term, $name, $like) {
                        foreach (preg_split('/\s+/', $term) as $word) {
                            $query->whereRaw("$name like ? escape '!'", ['%'.$like($word).'%']);
                        }
                    });
            })
            ->orderByRaw("case when $id = ? then 0 when $barcode is null or $barcode = '' then 1 else 2 end", [$term])
            ->orderBy('s.descr_l1')
            ->limit($limit)
            ->get());
    }

    public function maxHistoryId(): int
    {
        return (int) $this->connection->scalar('select max(id) from stock_history');
    }

    /**
     * MAG-23 S5: two SELECTs over one id range (the primary key, so a range scan, never a scan of the whole table):
     * the last movement date per article, and the stock-take rows themselves (few). Nothing else is read.
     */
    public function historyChunk(int $afterId, int $untilId): HistoryChunk
    {
        $range = [$afterId, $untilId];
        $stamp = static fn (mixed $date): ?string => $date === null || trim((string) $date) === '' ? null : Carbon::parse((string) $date)->format('Y-m-d H:i:s');

        $rows = 0;
        $movements = [];
        foreach ($this->connection->select('select art_id, art_type, max([date]) as last_at, count(*) as n from stock_history where id > ? and id <= ? group by art_id, art_type', $range) as $row) {
            $rows += (int) $row->n;
            if (($at = $stamp($row->last_at)) !== null) {
                $movements[$row->art_id.'-'.$row->art_type] = $at;
            }
        }

        $counts = [];
        foreach ($this->connection->select('select id, art_id, art_type, [date] as counted_date, [user] as login, user_crea from stock_history where id > ? and id <= ? and source = '.CafcaWriteBack::SOURCE_STOCK_TAKE.' order by id', $range) as $row) {
            if (($at = $stamp($row->counted_date)) === null) {
                continue;
            }
            $login = trim((string) ($row->login ?? '')) ?: trim((string) ($row->user_crea ?? ''));
            $counts[] = ['cafcaId' => $row->art_id.'-'.$row->art_type, 'id' => (int) $row->id, 'at' => $at, 'by' => $login === '' ? null : mb_substr($login, 0, 50)];
        }

        return new HistoryChunk($rows, $movements, $counts);
    }

    private function query(): Builder
    {
        return $this->connection->table('stock as s')
            ->leftJoin('vendor as v', 'v.id', '=', 's.vendor_id')
            ->where(fn (Builder $q) => $q->whereNull('s.fl_active')->orWhere('s.fl_active', 1))
            ->select(['s.art_id', 's.art_type', 's.call_id', "s.$this->barcodeColumn as barcode", 's.descr_l1 as name', 'v.vendor as brand', 's.unit', 's.costprice as unit_price', 's.supp_ref as supplier_reference']);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<CafcaProduct>
     */
    private function hydrate(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $places = $this->connection->table('stock_location as sl')
            ->leftJoin('location as l', 'l.id', '=', 'sl.location_id')
            ->whereIn('sl.art_id', $rows->pluck('art_id')->unique()->values()->all())
            ->orderByDesc('sl.fl_prefered')->orderByDesc('sl.fl_default')->orderBy('sl.location_id')->orderBy('sl.position')
            ->get(['sl.art_id', 'sl.art_type', 'sl.location_id', 'l.location as warehouse', 'sl.position', 'sl.qty_on_stock'])
            ->map(static fn (object $place) => (array) $place)
            ->groupBy(static fn (array $place) => $place['art_id'].'-'.$place['art_type']);

        return $rows->map(static fn (object $row) => CafcaProduct::fromRow(
            (array) $row,
            $places->get($row->art_id.'-'.$row->art_type)?->all() ?? [],
        ))->all();
    }
}
