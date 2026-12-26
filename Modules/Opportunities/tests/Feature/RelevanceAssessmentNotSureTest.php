<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityExposure;
use Modules\Opportunities\Models\OpportunitySource;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-418 Work Unit 1 — RelevanceAssessment gains a third value (`not_sure`)
 * and `opportunities_feedback` gains an optional `reason_category`. Both are
 * additive: the CHECK constraints are hand-written SQL (not enum-derived,
 * see the 2026_09_11_100004 migration), so this proves the new migrations
 * widen them correctly without loosening them beyond the intended set.
 */
class RelevanceAssessmentNotSureTest extends TestCase
{
    use RefreshDatabase;

    private function makeExposure(): OpportunityExposure
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();

        return OpportunityExposure::factory()->for($opportunity)->create();
    }

    private function baseFeedbackRow(OpportunityExposure $exposure, array $overrides = []): array
    {
        return array_merge([
            'opportunity_id' => $exposure->opportunity_id,
            'opportunity_exposure_id' => $exposure->id,
            'assessment' => 'relevant',
            'actor_user_id_snapshot' => 1,
            'assessed_at' => now(),
            'created_at' => now(),
        ], $overrides);
    }

    public function test_assessment_check_accepts_not_sure(): void
    {
        $exposure = $this->makeExposure();

        DB::table('opportunities_feedback')->insert(
            $this->baseFeedbackRow($exposure, ['assessment' => 'not_sure'])
        );

        $this->assertSame(
            1,
            DB::table('opportunities_feedback')->where('assessment', 'not_sure')->count()
        );
    }

    public function test_assessment_check_still_rejects_an_unknown_value(): void
    {
        $exposure = $this->makeExposure();

        $this->expectException(QueryException::class);

        DB::table('opportunities_feedback')->insert(
            $this->baseFeedbackRow($exposure, ['assessment' => 'maybe'])
        );
    }

    public function test_reason_category_accepts_each_catalog_value_and_null(): void
    {
        $exposure = $this->makeExposure();

        foreach (['service_fit', 'cost_margin', 'travel', 'temporal_capacity', 'deadline', 'other', null] as $category) {
            DB::table('opportunities_feedback')->insert(
                $this->baseFeedbackRow($exposure, [
                    'opportunity_exposure_id' => $exposure->id,
                    'reason_category' => $category,
                ])
            );
        }

        $this->assertSame(7, DB::table('opportunities_feedback')->count());
    }

    public function test_reason_category_check_rejects_an_unknown_value(): void
    {
        $exposure = $this->makeExposure();

        $this->expectException(QueryException::class);

        DB::table('opportunities_feedback')->insert(
            $this->baseFeedbackRow($exposure, ['reason_category' => 'bribery'])
        );
    }

    public function test_migration_down_refuses_to_roll_back_while_not_sure_rows_exist(): void
    {
        $exposure = $this->makeExposure();

        DB::table('opportunities_feedback')->insert(
            $this->baseFeedbackRow($exposure, ['assessment' => 'not_sure'])
        );

        $migration = require __DIR__.'/../../database/migrations/2026_09_18_100000_add_not_sure_to_opportunities_feedback_assessment.php';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not_sure');

        $migration->down();
    }

    public function test_migration_down_round_trips_when_no_not_sure_rows_exist(): void
    {
        $reasonCategoryMigration = require __DIR__.'/../../database/migrations/2026_09_18_100001_add_reason_category_to_opportunities_feedback.php';
        $assessmentMigration = require __DIR__.'/../../database/migrations/2026_09_18_100000_add_not_sure_to_opportunities_feedback_assessment.php';

        $reasonCategoryMigration->down();
        $assessmentMigration->down();

        try {
            $this->expectException(QueryException::class);
            DB::table('opportunities_feedback')->insert(
                $this->baseFeedbackRow($this->makeExposure(), ['assessment' => 'not_sure'])
            );
        } finally {
            $assessmentMigration->up();
            $reasonCategoryMigration->up();
        }
    }
}
