<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * CLA-730: USD price per 1M tokens of a provider model, valid from `effective_from`.
 */
class AiModelPrice extends Model
{
    protected $table = 'ai_model_prices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'input_per_mtok' => 'decimal:6',
            'output_per_mtok' => 'decimal:6',
            'cached_input_per_mtok' => 'decimal:6',
            'cache_write_per_mtok' => 'decimal:6',
            'effective_from' => 'date',
        ];
    }
}
