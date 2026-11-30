<?php

declare(strict_types=1);

namespace Modules\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Intelligence\Enums\AiFeature;

/**
 * CLA-703: usage metadata of one AI provider call. Append-only, and never
 * holds a prompt or a response.
 */
class AiUsageEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_usage_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cached_input_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'input_images' => 'integer',
            'output_images' => 'integer',
            'estimated_cost' => 'decimal:6',
            'latency_ms' => 'integer',
            'cache_hit' => 'boolean',
            'user_id' => 'integer',
            'organization_id' => 'integer',
        ];
    }
}
