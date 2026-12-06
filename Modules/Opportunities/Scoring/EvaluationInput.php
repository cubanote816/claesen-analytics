<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring;

use Carbon\CarbonImmutable;
use Modules\Opportunities\Enums\CommercialPreferenceDimension;
use Modules\Opportunities\Enums\CommercialPreferenceDisposition;
use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\CapabilityRegistryEntry;
use Modules\Opportunities\Models\CommercialOutcome;
use Modules\Opportunities\Models\CommercialPreference;
use Modules\Opportunities\Models\CostAssessment;
use Modules\Opportunities\Models\Feedback;
use Modules\Opportunities\Models\NoticeExtraction;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\PursuitDecision;

/**
 * Immutable snapshot of everything the evaluator reads for one notice: the
 * notice itself, resolved scoring parameters, active preferences, the
 * capability registry, the latest cost assessment/feedback/decision/outcome,
 * and the notice's evidence extraction (if any). Two builds with identical
 * substance produce an identical hash() — see canonical() below.
 */
final class EvaluationInput
{
    // v2 (CLA-747): CPV specificity tiers in the technical axis and a
    // zero-weight temporal axis. Bumped so v1 and v2 rows are never confused.
    public const SCORING_VERSION = 'v2';

    /**
     * @param  array{amount: string, currency: string}  $minMargin
     * @param  array{technical_fit: int, economic_attractiveness: int, temporal_viability: int}  $axisWeights
     * @param  array{cpv_in_scope: int, verified_capability_match: int, preferred_segment: int}  $technicalFitRubric
     * @param  list<string>  $requiredCostCategories
     * @param  array<string, int>  $parametersSnapshot
     * @param  list<string>  $excludedCountries
     * @param  array<string, string>  $capabilityStatuses  capability key => CapabilityVerificationStatus value
     */
    public function __construct(
        public readonly OpportunityNotice $notice,
        public readonly Opportunity $opportunity,
        public readonly array $minMargin,
        public readonly array $axisWeights,
        public readonly array $technicalFitRubric,
        public readonly array $requiredCostCategories,
        public readonly int $minPreparationDays,
        public readonly float $minEvidenceCoverage,
        public readonly array $parametersSnapshot,
        public readonly array $excludedCountries,
        public readonly array $capabilityStatuses,
        public readonly ?CostAssessment $costAssessment,
        public readonly ?Feedback $latestFeedback,
        public readonly ?PursuitDecision $latestPursuitDecision,
        public readonly ?CommercialOutcome $latestCommercialOutcome,
        public readonly ?NoticeExtraction $extraction,
        public readonly CarbonImmutable $today,
    ) {}

    public static function build(OpportunityNotice $notice, ScoringParameters $parameters, ?NoticeExtraction $extraction): self
    {
        $opportunity = $notice->opportunity;

        $excludedCountries = CommercialPreference::query()
            ->where('is_active', true)
            ->where('dimension', CommercialPreferenceDimension::GeographyCountry)
            ->where('disposition', CommercialPreferenceDisposition::Excluded)
            ->where(function ($query) use ($notice) {
                $query->whereNull('opportunity_source_id')
                    ->orWhere('opportunity_source_id', $notice->opportunity_source_id);
            })
            ->pluck('declared_value')
            ->all();

        $capabilityStatuses = CapabilityRegistryEntry::query()
            ->pluck('verification_status', 'key')
            ->map(static fn ($status) => $status instanceof \BackedEnum ? $status->value : $status)
            ->all();

        return new self(
            notice: $notice,
            opportunity: $opportunity,
            minMargin: $parameters->current(ScoringParameterKey::MinMargin)->value,
            axisWeights: $parameters->current(ScoringParameterKey::AxisWeights)->value,
            technicalFitRubric: $parameters->current(ScoringParameterKey::TechnicalFitRubric)->value,
            requiredCostCategories: $parameters->current(ScoringParameterKey::RequiredCostCategories)->value,
            minPreparationDays: $parameters->current(ScoringParameterKey::MinPreparationDays)->value,
            minEvidenceCoverage: (float) $parameters->current(ScoringParameterKey::MinEvidenceCoverage)->value,
            parametersSnapshot: $parameters->snapshot(),
            excludedCountries: array_values($excludedCountries),
            capabilityStatuses: $capabilityStatuses,
            costAssessment: CostAssessment::query()
                ->where('opportunity_id', $opportunity->id)
                ->orderByDesc('assessed_at')
                ->orderByDesc('id')
                ->first(),
            latestFeedback: Feedback::query()
                ->where('opportunity_id', $opportunity->id)
                ->orderByDesc('assessed_at')
                ->orderByDesc('id')
                ->first(),
            latestPursuitDecision: PursuitDecision::query()
                ->where('opportunity_id', $opportunity->id)
                ->orderByDesc('decided_at')
                ->orderByDesc('id')
                ->first(),
            latestCommercialOutcome: CommercialOutcome::query()
                ->where('opportunity_id', $opportunity->id)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first(),
            extraction: $extraction,
            today: CarbonImmutable::now()->startOfDay(),
        );
    }

    public function hash(): string
    {
        return hash('sha256', json_encode($this->canonical(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function canonical(): array
    {
        $data = [
            'scoring_version' => self::SCORING_VERSION,
            'parameters_snapshot' => $this->parametersSnapshot,
            'notice' => [
                'id' => $this->notice->id,
                'title' => $this->notice->title,
                'description' => $this->notice->description,
                'value_amount' => (string) $this->notice->value_amount,
                'value_currency' => $this->notice->value_currency,
                'country_code' => $this->notice->country_code,
                'cpv_codes' => $this->notice->cpv_codes,
                'submission_deadline_at' => $this->notice->submission_deadline_at?->toIso8601String(),
                'normalized_status' => $this->notice->normalized_status->value,
            ],
            'excluded_countries' => $this->excludedCountries,
            'capability_statuses' => $this->capabilityStatuses,
            'cost_assessment_id' => $this->costAssessment?->id,
            'feedback' => $this->latestFeedback === null ? null : [
                'id' => $this->latestFeedback->id,
                'assessment' => $this->latestFeedback->assessment->value,
            ],
            'pursuit_decision' => $this->latestPursuitDecision?->id,
            'commercial_outcome' => $this->latestCommercialOutcome?->id,
            'extraction' => $this->extraction === null ? null : [
                'id' => $this->extraction->id,
                'claims_hash' => $this->extraction->claims === null
                    ? null
                    : hash('sha256', json_encode($this->sortRecursive($this->extraction->claims), JSON_THROW_ON_ERROR)),
                'status' => $this->extraction->status->value,
            ],
            'evaluation_day' => $this->today->toDateString(),
        ];

        return $this->sortRecursive($data);
    }

    private function sortRecursive(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(fn ($value) => is_array($value) ? $this->sortRecursive($value) : $value, $data);
        }

        ksort($data);

        return array_map(fn ($value) => is_array($value) ? $this->sortRecursive($value) : $value, $data);
    }
}
