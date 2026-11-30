<?php

declare(strict_types=1);

namespace Modules\Mailing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Prospects\Models\Prospect;

/** CLA-712: latest engagement score of a prospect (see EngagementScoringService). */
class EngagementScore extends Model
{
    protected $table = 'mailing_engagement_scores';

    protected $fillable = ['prospect_id', 'score', 'reasons', 'signals', 'rules_version', 'last_human_activity_at', 'computed_at'];

    protected $casts = [
        'score' => 'float',
        'reasons' => 'array',
        'signals' => 'array',
        'computed_at' => 'datetime',
        'last_human_activity_at' => 'datetime',
    ];

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }
}
