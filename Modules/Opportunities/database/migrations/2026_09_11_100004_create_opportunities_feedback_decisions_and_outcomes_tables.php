<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->foreignId('opportunity_exposure_id')
                ->constrained('opportunities_exposures')
                ->restrictOnDelete();
            $table->string('assessment', 16);
            $table->string('reason', 2000)->nullable();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id_snapshot');
            $table->dateTime('assessed_at');
            $table->dateTime('created_at');

            $table->foreign(
                ['opportunity_exposure_id', 'opportunity_id'],
                'opportunities_feedback_exposure_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_exposures');
        });

        DB::statement(
            'ALTER TABLE opportunities_feedback ADD CONSTRAINT opportunities_feedback_assessment_allowed '.
            "CHECK (assessment IN ('relevant', 'irrelevant'))"
        );

        Schema::create('opportunities_pursuit_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->string('state', 16);
            $table->string('rationale', 2000)->nullable();
            $table->foreignId('evidence_notice_id')
                ->nullable()
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->string('evidence_locator', 1024)->nullable();
            $table->char('evidence_sha256', 64)->nullable();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id_snapshot');
            $table->dateTime('decided_at');
            $table->dateTime('created_at');

            $table->foreign(
                ['evidence_notice_id', 'opportunity_id'],
                'opportunities_pursuit_evidence_notice_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_notices');
        });

        DB::statement(
            'ALTER TABLE opportunities_pursuit_decisions ADD CONSTRAINT opportunities_pursuit_state_allowed '.
            "CHECK (state IN ('unknown', 'pending', 'bid', 'no_bid'))"
        );

        Schema::create('opportunities_commercial_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')
                ->constrained('opportunities_opportunities')
                ->restrictOnDelete();
            $table->string('state', 24);
            $table->string('rationale', 2000)->nullable();
            $table->foreignId('evidence_notice_id')
                ->nullable()
                ->constrained('opportunities_notices')
                ->restrictOnDelete();
            $table->string('evidence_locator', 1024)->nullable();
            $table->char('evidence_sha256', 64)->nullable();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id_snapshot');
            $table->dateTime('recorded_at');
            $table->dateTime('outcome_at')->nullable();
            $table->dateTime('created_at');

            $table->foreign(
                ['evidence_notice_id', 'opportunity_id'],
                'opportunities_outcome_evidence_notice_opp_consistency_fk'
            )->references(['id', 'opportunity_id'])->on('opportunities_notices');
        });

        DB::statement(
            'ALTER TABLE opportunities_commercial_outcomes ADD CONSTRAINT opportunities_outcome_state_allowed '.
            "CHECK (state IN ('unknown', 'not_yet_known', 'won', 'lost'))"
        );
        DB::statement(
            'ALTER TABLE opportunities_commercial_outcomes ADD CONSTRAINT opportunities_outcome_affirmative_evidence '.
            "CHECK (state NOT IN ('won', 'lost') OR (outcome_at IS NOT NULL AND (evidence_notice_id IS NOT NULL OR evidence_locator IS NOT NULL OR evidence_sha256 IS NOT NULL)))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_commercial_outcomes');
        Schema::dropIfExists('opportunities_pursuit_decisions');
        Schema::dropIfExists('opportunities_feedback');
    }
};
