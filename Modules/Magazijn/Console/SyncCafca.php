<?php

namespace Modules\Magazijn\Console;

use Illuminate\Console\Command;
use Modules\Magazijn\Services\ProductMirror;

class SyncCafca extends Command
{
    protected $signature = 'magazijn:sync';

    protected $description = 'Copia los productos de CAFCA al espejo MySQL (no toca el stock)';

    public function handle(ProductMirror $mirror): int
    {
        $run = $mirror->sync();
        $this->info("Leídos: {$run->products_read}. Desactivados: {$run->products_deactivated}. Estado: {$run->status}.");

        return $run->status === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
