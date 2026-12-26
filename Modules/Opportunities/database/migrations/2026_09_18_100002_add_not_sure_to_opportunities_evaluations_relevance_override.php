<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Correction to CLA-418 Work Unit 1: OpportunityEvaluator (CLA-417) writes
 * the latest Feedback::assessment verbatim into
 * opportunities_evaluations.relevance_override. RelevanceAssessment gained
 * a third value (`not_sure`) in the previous migration, so this CHECK must
 * widen the same way or the evaluator throws the moment a reviewer picks
 * "not sure". Purely a storage widening -- OpportunityEvaluator::resolveTier()
 * already treats anything that isn't Irrelevant as a non-override, so no
 * Scoring/** code changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE opportunities_evaluations DROP CONSTRAINT opportunities_evaluations_relevance_override_allowed');

        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_relevance_override_allowed '.
            "CHECK (relevance_override IS NULL OR relevance_override IN ('relevant', 'irrelevant', 'not_sure'))"
        );
    }

    public function down(): void
    {
        if (DB::table('opportunities_evaluations')->where('relevance_override', 'not_sure')->exists()) {
            throw new RuntimeException(
                'Cannot roll back: opportunities_evaluations has rows with relevance_override = not_sure, '.
                'which the 2-value CHECK being restored would reject.'
            );
        }

        DB::statement('ALTER TABLE opportunities_evaluations DROP CONSTRAINT opportunities_evaluations_relevance_override_allowed');

        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_relevance_override_allowed '.
            "CHECK (relevance_override IS NULL OR relevance_override IN ('relevant', 'irrelevant'))"
        );
    }
};
