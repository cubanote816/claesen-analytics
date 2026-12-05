<?php

declare(strict_types=1);

namespace Modules\Opportunities\Scoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\ExtractionStatus;
use Modules\Opportunities\Enums\RelevanceAssessment;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Scoring\Axes\AxisResult;
use Modules\Opportunities\Scoring\Axes\EconomicAttractivenessScorer;
use Modules\Opportunities\Scoring\Axes\TechnicalFitScorer;
use Modules\Opportunities\Scoring\Axes\TemporalViabilityScorer;
use Modules\Opportunities\Scoring\Extraction\NoticeEvidenceExtractor;
use Modules\Opportunities\Scoring\Rules\ExcludedCountryRule;
use Modules\Opportunities\Scoring\Rules\UnavailableMandatoryCapabilityRule;

/**
 * Computes and persists a deterministic, explainable evaluation for one
 * notice: an evidence-only hard filter, three independently-known axes, a
 * weighted score, and a tier. Explicit human relevance overrides ranking but
 * never the score itself; No Bid / Lost are recorded as context only. Same
 * (notice, input_hash) never produces a second row.
 */
class OpportunityEvaluator
{
    public function __construct(
        private readonly NoticeEvidenceExtractor $extractor,
        private readonly ExcludedCountryRule $excludedCountryRule,
        private readonly UnavailableMandatoryCapabilityRule $unavailableMandatoryCapabilityRule,
        private readonly TechnicalFitScorer $technicalFitScorer,
        private readonly EconomicAttractivenessScorer $economicAttractivenessScorer,
        private readonly TemporalViabilityScorer $temporalViabilityScorer,
    ) {}

    public function evaluate(OpportunityNotice $notice): OpportunityEvaluation
    {
        $extraction = $this->extractor->extract($notice);
        $parameters = new ScoringParameters;
        $input = EvaluationInput::build($notice, $parameters, $extraction);
        $hash = $input->hash();

        $existing = OpportunityEvaluation::query()
            ->where('opportunity_notice_id', $notice->id)
            ->where('input_hash', $hash)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(fn () => $this->build($input, $hash));
    }

    private function build(EvaluationInput $input, string $hash): OpportunityEvaluation
    {
        $hardFilterOutcomes = [
            ...$this->excludedCountryRule->evaluate($input),
            ...$this->unavailableMandatoryCapabilityRule->evaluate($input),
        ];

        $eliminated = false;
        $hardFilter = [];
        $flags = [];

        foreach ($hardFilterOutcomes as $outcome) {
            $hardFilter[] = ['rule' => $outcome->rule, 'result' => $outcome->result, 'evidence' => $outcome->evidence];

            if ($outcome->result === 'fail') {
                $eliminated = true;
            }

            if ($outcome->result === 'flag' && $outcome->flagCode !== null) {
                $flags[] = ['code' => $outcome->flagCode, 'params' => $outcome->flagParams, 'evidence' => $outcome->evidence];
            }
        }

        $technical = $this->technicalFitScorer->score($input);
        $temporal = $this->temporalViabilityScorer->score($input);
        $economic = $this->economicAttractivenessScorer->assess($input);

        $axes = [
            'technical_fit' => $this->axisToArray($technical),
            'economic_attractiveness' => $this->axisToArray($economic->axis),
            'temporal_viability' => $this->axisToArray($temporal),
        ];

        foreach ([$technical, $economic->axis, $temporal] as $axisResult) {
            foreach ($axisResult->flags as $flag) {
                $flags[] = $flag;
            }
        }

        $weights = $input->axisWeights;
        $axisWeightKeys = [
            'technical_fit' => $weights['technical_fit'],
            'economic_attractiveness' => $weights['economic_attractiveness'],
            'temporal_viability' => $weights['temporal_viability'],
        ];
        $axisResults = [
            'technical_fit' => $technical,
            'economic_attractiveness' => $economic->axis,
            'temporal_viability' => $temporal,
        ];

        $totalWeight = array_sum($axisWeightKeys);
        $knownWeight = 0;
        $weightedSum = 0.0;

        foreach ($axisResults as $axis => $result) {
            if (! $result->known) {
                continue;
            }

            $w = $axisWeightKeys[$axis];
            $knownWeight += $w;
            $weightedSum += $result->points * $w;
        }

        $fitScore = $knownWeight > 0 ? round($weightedSum / $knownWeight, 2) : null;
        $coverage = $totalWeight > 0 ? round($knownWeight / $totalWeight, 3) : null;

        $relevanceOverride = $input->latestFeedback?->assessment;

        $contextFlags = $this->contextOnlyFlags($input);
        $flags = [...$flags, ...$contextFlags];

        $aiStatus = $input->extraction?->status ?? ExtractionStatus::Unavailable;

        $tier = $this->resolveTier($eliminated, $aiStatus, $relevanceOverride, $coverage, $input->minEvidenceCoverage, $flags);

        $scoreEligible = ! in_array($tier, [EvaluationTier::Eliminated, EvaluationTier::Incomplete], true);

        return OpportunityEvaluation::create([
            'opportunity_id' => $input->opportunity->id,
            'opportunity_notice_id' => $input->notice->id,
            'scoring_version' => EvaluationInput::SCORING_VERSION,
            'parameters_snapshot' => $input->parametersSnapshot,
            'notice_extraction_id' => $input->extraction?->id,
            'cost_assessment_id' => $input->costAssessment?->id,
            'input_hash' => $hash,
            'tier' => $tier,
            'hard_filter' => $hardFilter,
            'axes' => $axes,
            'flags' => $flags,
            'relevance_override' => $relevanceOverride,
            'fit_score' => $scoreEligible ? $fitScore : null,
            'evidence_coverage' => $coverage,
            'profitability_status' => $economic->profitabilityStatus,
            'estimated_margin_amount' => $economic->estimatedMarginAmount,
            'estimated_margin_currency' => $economic->estimatedMarginCurrency,
            'ai_status' => $aiStatus,
            'evaluated_at' => CarbonImmutable::now(),
        ]);
    }

    private function axisToArray(AxisResult $axis): array
    {
        return ['points' => $axis->points, 'known' => $axis->known, 'basis' => $axis->basis];
    }

    /**
     * @return list<array{code: string, params: array, evidence: ?string}>
     */
    private function contextOnlyFlags(EvaluationInput $input): array
    {
        $flags = [];

        if ($input->latestPursuitDecision?->state->value === 'no_bid') {
            $flags[] = ['code' => 'context_only', 'params' => ['source' => 'pursuit_decision', 'state' => 'no_bid'], 'evidence' => null];
        }

        if ($input->latestCommercialOutcome?->state->value === 'lost') {
            $flags[] = ['code' => 'context_only', 'params' => ['source' => 'commercial_outcome', 'state' => 'lost'], 'evidence' => null];
        }

        return $flags;
    }

    private function resolveTier(
        bool $eliminated,
        ExtractionStatus $aiStatus,
        ?RelevanceAssessment $relevanceOverride,
        ?float $coverage,
        float $minEvidenceCoverage,
        array $flags,
    ): EvaluationTier {
        if ($eliminated) {
            return EvaluationTier::Eliminated;
        }

        if ($aiStatus !== ExtractionStatus::Succeeded) {
            return EvaluationTier::Incomplete;
        }

        if ($relevanceOverride === RelevanceAssessment::Irrelevant) {
            return EvaluationTier::Deprioritized;
        }

        $nonContextFlags = array_filter($flags, static fn (array $flag): bool => $flag['code'] !== 'context_only');

        if ($coverage === null || $coverage < $minEvidenceCoverage || $nonContextFlags !== []) {
            return EvaluationTier::NeedsReview;
        }

        return EvaluationTier::Scored;
    }
}
