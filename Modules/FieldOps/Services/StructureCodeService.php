<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Support\Facades\DB;
use Modules\FieldOps\Models\Complex;
use Modules\FieldOps\Models\Structure;

class StructureCodeService
{
    /**
     * Generates the next immutable pole code (P1, P2, P3, ...) for a complex inside a
     * transaction that locks the parent fo_complexes row. Soft-deleted rows are included
     * so a code is never reused once assigned.
     */
    public function nextCodeForComplex(int $complexId): string
    {
        $generate = function () use ($complexId): string {
            Complex::query()->whereKey($complexId)->lockForUpdate()->first();

            $codes = Structure::withTrashed()
                ->where('complex_id', $complexId)
                ->whereNotNull('code')
                ->where('code', 'like', 'P%')
                ->pluck('code');

            $max = 0;
            foreach ($codes as $code) {
                if (preg_match('/^P(\d+)$/', (string) $code, $matches) === 1) {
                    $max = max($max, (int) $matches[1]);
                }
            }

            return 'P'.($max + 1);
        };

        if (DB::transactionLevel() > 0) {
            return $generate();
        }

        return DB::transaction($generate);
    }
}
