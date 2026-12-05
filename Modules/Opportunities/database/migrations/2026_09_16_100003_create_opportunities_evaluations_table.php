<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->foreignId('opportunity_notice_id')
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->string('scoring_version', 16);
            $table->json('parameters_snapshot');
            $table->foreignId('notice_extraction_id')
                ->nullable()
                ->constrained('opportunities_notice_extractions')
                ->restrictOnDelete();
            $table->foreignId('cost_assessment_id')
                ->nullable()
                ->constrained('opportunities_cost_assessments')
                ->restrictOnDelete();
            $table->char('input_hash', 64);
            $table->string('tier', 16);
            $table->json('hard_filter');
            $table->json('axes');
            $table->json('flags');
            $table->string('relevance_override', 16)->nullable();
            $table->decimal('fit_score', 5, 2)->nullable();
            $table->decimal('evidence_coverage', 4, 3)->nullable();
            $table->string('profitability_status', 32);
            $table->decimal('estimated_margin_amount', 19, 4)->nullable();
            $table->char('estimated_margin_currency', 3)->nullable();
            $table->string('ai_status', 16);
            $table->dateTime('evaluated_at');
            $table->dateTime('created_at');

            $table->unique(['opportunity_notice_id', 'input_hash'], 'opportunities_evaluations_notice_input_unique');
            $table->foreign(
                ['opportunity_notice_id', 'opportunity_id'],
                'opportunities_evaluations_notice_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_notices');
        });

        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_tier_allowed '.
            "CHECK (tier IN ('eliminated', 'incomplete', 'needs_review', 'scored', 'deprioritized'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_relevance_override_allowed '.
            "CHECK (relevance_override IS NULL OR relevance_override IN ('relevant', 'irrelevant'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_fit_score_range '.
            'CHECK (fit_score IS NULL OR (fit_score >= 0 AND fit_score <= 100))'
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_fit_score_tier_consistency '.
            // Only the eliminated/incomplete -> null direction always holds.
            // needs_review can go either way: no known axis at all (null) or
            // known axes with low coverage / open flags (non-null) -- see
            // design.md "No known axis => fit_score = null, tier needs_review".
            "CHECK (tier NOT IN ('eliminated', 'incomplete') OR fit_score IS NULL)"
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_coverage_range '.
            'CHECK (evidence_coverage IS NULL OR (evidence_coverage >= 0 AND evidence_coverage <= 1))'
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_profitability_allowed '.
            "CHECK (profitability_status IN ('unknown_needs_review', 'value_below_threshold', 'below_threshold', 'meets_threshold'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_margin_requires_status '.
            "CHECK ((profitability_status IN ('below_threshold', 'meets_threshold') AND estimated_margin_amount IS NOT NULL AND estimated_margin_currency IS NOT NULL) OR ".
            "(profitability_status NOT IN ('below_threshold', 'meets_threshold') AND estimated_margin_amount IS NULL AND estimated_margin_currency IS NULL))"
        );
        DB::statement(
            'ALTER TABLE opportunities_evaluations ADD CONSTRAINT opportunities_evaluations_ai_status_allowed '.
            "CHECK (ai_status IN ('succeeded', 'failed', 'unavailable'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_evaluations');
    }
};
