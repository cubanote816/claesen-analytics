<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;
use Modules\Opportunities\Database\Factories\FeedbackFactory;
use Modules\Opportunities\Enums\FeedbackReasonCategory;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

class Feedback extends Model
{
    use GuardsAppendOnlyRecords;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_feedback';

    protected $fillable = [
        'opportunity_id',
        'opportunity_exposure_id',
        'assessment',
        'reason',
        'reason_category',
        'actor_user_id',
        'actor_user_id_snapshot',
        'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'assessment' => RelevanceAssessment::class,
            'reason_category' => FeedbackReasonCategory::class,
            'assessed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): FeedbackFactory
    {
        return FeedbackFactory::new();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function exposure(): BelongsTo
    {
        return $this->belongsTo(OpportunityExposure::class, 'opportunity_exposure_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
