<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * CLA-746: an AI alert that was already sent (unique per provider, kind and period).
 */
class AiAlertDelivery extends Model
{
    protected $table = 'ai_alert_deliveries';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
