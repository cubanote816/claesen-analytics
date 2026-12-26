<?php

namespace Modules\Magazijn\Console;

use Illuminate\Console\Command;
use Modules\Magazijn\Cafca\CafcaHistorySource;
use Modules\Magazijn\Cafca\CafcaProductSource;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\StockHistorySync;

class SyncCafca extends Command
{
    protected $signature = 'magazijn:sync {--dry-run : Solo informa de hasta dónde llegaría la lectura incremental de stock_history (un SELECT MAX(id)); no copia ni escribe nada}';

    protected $description = 'Copia los productos de CAFCA al espejo MySQL (no toca el stock) y lee stock_history de forma incremental (último conteo y último movimiento)';

    public function handle(ProductMirror $mirror, CafcaProductSource $source): int
    {
        if ($this->option('dry-run')) {
            return $this->dryRun($source);
        }

        $run = $mirror->sync();
        $this->info("Leídos: {$run->products_read}. Desactivados: {$run->products_deactivated}. Estado: {$run->status}.");
        $this->reportHistory($run);

        return $run->status === 'ok' ? self::SUCCESS : self::FAILURE;
    }

    private function dryRun(CafcaProductSource $source): int
    {
        if (! $source instanceof CafcaHistorySource) {
            $this->warn('Esta fuente de CAFCA no lee stock_history.');

            return self::SUCCESS;
        }

        $plan = (new StockHistorySync($source))->plan();
        $this->info("Historial (simulación): ids {$plan['from']}–{$plan['to']} de {$plan['max']} ({$this->percent($plan['to'], $plan['max'])} %), {$plan['queries']} consultas por rango. Quedan {$this->runs($plan['runs'])}. No se ha escrito nada.");

        return self::SUCCESS;
    }

    private function reportHistory(SyncRun $run): void
    {
        if ($run->history_max_id === null) {
            return;
        }

        $left = (int) ceil(max(0, $run->history_max_id - $run->history_to_id) / StockHistorySync::cap());
        $this->info("Historial: ids {$run->history_from_id}–{$run->history_to_id} de {$run->history_max_id} ({$this->percent($run->history_to_id, $run->history_max_id)} %), {$run->history_rows} filas. Quedan {$this->runs($left)}.");
    }

    private function percent(int $done, int $of): string
    {
        return $of === 0 ? '100' : number_format(min(100, $done / $of * 100), 1, '.', '');
    }

    private function runs(int $n): string
    {
        return $n === 1 ? '1 ejecución' : "$n ejecuciones";
    }
}
