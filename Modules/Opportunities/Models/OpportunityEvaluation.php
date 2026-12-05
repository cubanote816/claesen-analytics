<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Enums\ProfitabilityStatus;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * Append-only, deterministic evaluation of one notice revision: the hard
 * filter, the per-axis breakdown, the resulting score/tier, and every
 * scoring parameter row that was read to compute it. Same (notice,
 * input_hash) never produces a second row — see Scoring/EvaluationInput.
 */
class OpportunityEvaluation extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_evaluations';

    protected $fillable = [
        'opportunity_id',
        'opportunity_notice_id',
        'scoring_version',
        'parameters_snapshot',
        'notice_extraction_id',
        'cost_assessment_id',
        'input_hash',
        'tier',
        'hard_filter',
        'axes',
        'flags',
        'relevance_override',
        'fit_score',
        'evidence_coverage',
        'profitability_status',
        'estimated_margin_amount',
        'estimated_margin_currency',
        'ai_status',
        'evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'parameters_snapshot' => 'array',
            'tier' => EvaluationTier::class,
            'hard_filter' => 'array',
            'axes' => 'array',
            'flags' => 'array',
            'relevance_override' => RelevanceAssessment::class,
            'fit_score' => 'decimal:2',
            'evidence_coverage' => 'decimal:3',
            'profitability_status' => ProfitabilityStatus::class,
            'estimated_margin_amount' => 'decimal:4',
            'ai_status' => ExtractionStatus::class,
            'evaluated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(OpportunityNotice::class, 'opportunity_notice_id');
    }

    public function extraction(): BelongsTo
    {
        return $this->belongsTo(NoticeExtraction::class, 'notice_extraction_id');
    }

    public function costAssessment(): BelongsTo
    {
        return $this->belongsTo(CostAssessment::class);
    }
}
