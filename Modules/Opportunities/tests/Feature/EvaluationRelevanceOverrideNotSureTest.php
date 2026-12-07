<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 1 (correction) — OpportunityEvaluator (CLA-417) writes
 * the latest Feedback::assessment verbatim into
 * opportunities_evaluations.relevance_override (Scoring/EvaluationInput.php,
 * Scoring/OpportunityEvaluator.php). RelevanceAssessment now has a third
 * value (`not_sure`, this ticket), so the same CHECK constraint that gates
 * opportunities_feedback.assessment must also gate this column, or the
 * evaluator throws the moment a reviewer picks "not sure". No change to
 * Scoring/** itself: resolveTier() already treats anything that isn't
 * Irrelevant as a non-override, so NotSure needs no new tier branch.
 */
class EvaluationRelevanceOverrideNotSureTest extends TestCase
{
    use RefreshDatabase;

    private function insertEvaluation(string $relevanceOverride): void
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create();

        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $opportunity->id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => str_repeat('a', 64),
            'tier' => 'needs_review',
            'hard_filter' => json_encode([]),
            'axes' => json_encode([]),
            'flags' => json_encode([]),
            'relevance_override' => $relevanceOverride,
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function test_relevance_override_accepts_not_sure(): void
    {
        $this->insertEvaluation('not_sure');

        $this->assertSame(
            1,
            DB::table('opportunities_evaluations')->where('relevance_override', 'not_sure')->count()
        );
    }

    public function test_relevance_override_still_rejects_an_unknown_value(): void
    {
        $this->expectException(QueryException::class);

        $this->insertEvaluation('maybe');
    }

    public function test_relevance_override_still_accepts_the_original_two_values(): void
    {
        $this->insertEvaluation('relevant');

        $this->assertSame(
            1,
            DB::table('opportunities_evaluations')->where('relevance_override', 'relevant')->count()
        );
    }

    public function test_migration_down_refuses_to_roll_back_while_not_sure_rows_exist(): void
    {
        $this->insertEvaluation('not_sure');

        $migration = require __DIR__.'/../../database/migrations/2026_09_18_100002_add_not_sure_to_opportunities_evaluations_relevance_override.php';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not_sure');

        $migration->down();
    }

    public function test_migration_down_round_trips_when_no_not_sure_rows_exist(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_09_18_100002_add_not_sure_to_opportunities_evaluations_relevance_override.php';

        $migration->down();

        try {
            $this->expectException(QueryException::class);
            $this->insertEvaluation('not_sure');
        } finally {
            $migration->up();
        }
    }
}
