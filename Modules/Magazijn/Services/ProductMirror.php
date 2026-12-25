<?php

namespace Modules\Magazijn\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Cafca\CafcaHistorySource;
use Modules\Magazijn\Cafca\CafcaProduct;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Models\LocationChange;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\SyncRun;
use Throwable;

/** Mantiene la copia local de los productos de CAFCA. Nunca toca el stock. */
class ProductMirror
{
    private const UPDATABLE = ['reference', 'supplier_reference', 'barcode', 'name', 'brand', 'unit', 'warehouse', 'location', 'cafca_position', 'cafca_location_rows', 'cafca_location_id', 'cafca_row_position', 'cafca_quantity', 'other_locations', 'unit_price', 'is_active', 'synced_at', 'updated_at'];

    public function __construct(private readonly CafcaProductSource $cafca) {}

    public function sync(): SyncRun
    {
        $lock = Cache::lock('magazijn-sync', 1800);
        if (! $lock->get()) {
            throw new \RuntimeException('Ya hay una sincronización en curso.');
        }

        $run = SyncRun::create(['started_at' => now(), 'status' => 'running']);

        try {
            $activeBefore = Product::where('is_active', true)->count();
            $read = 0;
            $batch = [];

            foreach ($this->cafca->all() as $product) {
                $batch[$product->cafcaId] = $product;
                if (count($batch) === 500) {
                    $this->upsert($batch, $run->id);
                    $read += count($batch);
                    $batch = [];
                }
            }
            $this->upsert($batch, $run->id);
            $read += count($batch);

            // Una lectura sospechosamente corta no debe vaciar el catálogo
            $complete = $read > 0 && $read >= $activeBefore * config('magazijn.min_expected_ratio');
            $deactivated = $complete
                ? Product::where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('last_sync_run_id')->orWhere('last_sync_run_id', '<', $run->id))
                    ->update(['is_active' => false])
                : 0;

            // MAG-23 S5: the incremental, capped read of stock_history. A failure there never fails the product copy.
            $history = config('magazijn.history.enabled') && $this->cafca instanceof CafcaHistorySource ? app(StockHistorySync::class, ['source' => $this->cafca])->run() : null;

            $run->update([
                'finished_at' => now(),
                'status' => $complete ? 'ok' : 'partial',
                'products_read' => $read,
                'products_deactivated' => $deactivated,
            ] + ($history === null ? [] : [
                'history_from_id' => $history['from'],
                'history_to_id' => $history['to'],
                'history_max_id' => $history['max'],
                'history_rows' => $history['rows'],
                'error' => $history['error'] === null ? null : 'Historial: '.$history['error'],
            ]));
        } catch (Throwable $e) {
            $run->update(['finished_at' => now(), 'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        } finally {
            $lock->release();
        }

        return $run;
    }

    /**
     * Busca en el espejo y, si no está, pregunta a CAFCA y copia el producto.
     *
     * @return array{products: Collection<int, Product>, cafca_available: bool}
     */
    public function lookup(string $barcode): array
    {
        $codes = Barcode::candidates($barcode);
        $products = $this->active($codes);

        if ($products->isNotEmpty()) {
            return ['products' => $products, 'cafca_available' => true];
        }

        try {
            $fresh = $this->cafca->findByBarcodes($codes);
        } catch (Throwable $e) {
            report($e);

            return ['products' => $products, 'cafca_available' => false];
        }

        $this->upsert($fresh);

        return ['products' => $this->active($codes), 'cafca_available' => true];
    }

    /**
     * KNX-85: reads one product again from CAFCA and copies it, so Magazijn shows CAFCA's state right
     * after a write (or a refused one). Read only; the KNX-83 rule clears the app location when CAFCA
     * now has a position.
     */
    public function refresh(Product $product): void
    {
        $found = array_values(array_filter(
            $this->cafca->search($product->cafca_id, 5),
            static fn (CafcaProduct $found) => $found->cafcaId === $product->cafca_id,
        ));

        $this->upsert($found);
    }

    /**
     * Busca en CAFCA en vivo y copia los resultados al espejo, para poder contarlos.
     * Si CAFCA no responde, busca en lo ya copiado.
     *
     * @return array{products: Collection<int, Product>, cafca_available: bool}
     */
    public function search(string $term, int $limit = 30): array
    {
        try {
            $found = $this->cafca->search($term, $limit);
        } catch (Throwable $e) {
            report($e);

            return ['products' => $this->searchMirror($term, $limit), 'cafca_available' => false];
        }

        $this->upsert($found);
        $order = array_flip(array_map(static fn (CafcaProduct $p) => $p->cafcaId, $found));
        $products = Product::with(Product::PAYLOAD)->whereIn('cafca_id', array_map('strval', array_keys($order)))->get()
            ->sortBy(static fn (Product $p) => $order[$p->cafca_id])->values();

        return ['products' => $products, 'cafca_available' => true];
    }

    private function searchMirror(string $term, int $limit): Collection
    {
        $like = addcslashes($term, '%_\\');

        return Product::with(Product::PAYLOAD)->where('is_active', true)
            ->where(fn ($q) => $q->whereLike('cafca_id', "$like%")->orWhereLike('reference', "%$like%")
                ->orWhere(function ($q) use ($term) {
                    foreach (preg_split('/\s+/', $term) as $word) {
                        $q->whereLike('name', '%'.addcslashes($word, '%_\\').'%');
                    }
                }))
            ->orderByRaw('case when cafca_id like ? then 0 when barcode is null then 1 else 2 end', ["$like-%"])
            ->orderBy('name')->limit($limit)->get();
    }

    /** @param list<string> $codes */
    private function active(array $codes): Collection
    {
        return Product::with(Product::PAYLOAD)->where('is_active', true)->whereIn('barcode', $codes)->orderBy('reference')->get();
    }

    /** @param iterable<CafcaProduct> $products */
    private function upsert(iterable $products, ?int $runId = null): void
    {
        $rows = [];
        foreach ($products as $product) {
            $rows[] = $product->toMirror() + ['is_active' => true, 'synced_at' => now()] + ($runId ? ['last_sync_run_id' => $runId] : []);
        }

        if ($rows === []) {
            return;
        }

        DB::transaction(function () use ($rows, $runId) {
            $this->cafcaTakesOver($rows);
            Product::upsert($rows, ['cafca_id'], $runId ? [...self::UPDATABLE, 'last_sync_run_id'] : self::UPDATABLE);
            // MAG-21 S8: a barcode or brand that CAFCA now has closes the pending suggestion for it
            app(ProductSuggestions::class)->closeFilledBySync($rows);
        });
    }

    /**
     * KNX-83 S7, "CAFCA manda": a product with a location from the app whose CAFCA data now has a
     * position loses the app location, and the history keeps what it was. The app columns are never
     * in the upsert, so without a CAFCA position the sync leaves them untouched.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function cafcaTakesOver(array $rows): void
    {
        $ids = array_column(array_filter($rows, fn (array $row) => $row['cafca_position'] !== null), 'cafca_id');
        if ($ids === []) {
            return;
        }

        $overridden = Product::whereIn('cafca_id', $ids)->whereNotNull('app_position')->lockForUpdate()->get();
        foreach ($overridden as $product) {
            LocationChange::create([
                'product_id' => $product->id,
                'user_id' => null,
                'action' => 'cafca_override',
                'warehouse_before' => $product->app_warehouse,
                'position_before' => $product->app_position,
            ]);
            $product->forceFill(['app_warehouse' => null, 'app_position' => null, 'app_location_by' => null, 'app_location_at' => null])->save();
        }
    }
}
