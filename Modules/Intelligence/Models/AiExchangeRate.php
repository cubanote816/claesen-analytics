<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * CLA-738: dated rate, 1 `base` = `rate` `quote` (EUR/USD), valid from `effective_from`.
 */
class AiExchangeRate extends Model
{
    protected $table = 'ai_exchange_rates';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:6',
            'effective_from' => 'date',
        ];
    }
}
