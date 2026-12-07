<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\User;
use Modules\Opportunities\Database\Factories\PursuitDecisionFactory;
use Modules\Opportunities\Enums\PursuitState;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

class PursuitDecision extends Model
{
    use GuardsAppendOnlyRecords;
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_pursuit_decisions';

    protected $fillable = [
        'opportunity_id',
        'state',
        'rationale',
        'evidence_notice_id',
        'evidence_locator',
        'evidence_sha256',
        'actor_user_id',
        'actor_user_id_snapshot',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'state' => PursuitState::class,
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): PursuitDecisionFactory
    {
        return PursuitDecisionFactory::new();
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function evidenceNotice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'evidence_notice_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
