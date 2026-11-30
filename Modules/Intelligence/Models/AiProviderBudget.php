<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * CLA-738: monthly budget of a postpaid provider, valid from `effective_from`.
 */
class AiProviderBudget extends Model
{
    protected $table = 'ai_provider_budgets';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'monthly_amount' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }
}
