<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * CLA-738: prepaid credit bought from a provider (amount in EUR or USD), entered by hand.
 */
class AiCreditTopup extends Model
{
    protected $table = 'ai_credit_topups';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'purchased_at' => 'date',
            'expires_at' => 'date',
            'created_by' => 'integer',
        ];
    }
}
