<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE opportunities_feedback DROP CONSTRAINT opportunities_feedback_assessment_allowed');

        DB::statement(
            'ALTER TABLE opportunities_feedback ADD CONSTRAINT opportunities_feedback_assessment_allowed '.
            "CHECK (assessment IN ('relevant', 'irrelevant', 'not_sure'))"
        );
    }

    public function down(): void
    {
        if (DB::table('opportunities_feedback')->where('assessment', 'not_sure')->exists()) {
            throw new RuntimeException(
                'Cannot roll back: opportunities_feedback has rows with assessment = not_sure, '.
                'which the 2-value CHECK being restored would reject.'
            );
        }

        DB::statement('ALTER TABLE opportunities_feedback DROP CONSTRAINT opportunities_feedback_assessment_allowed');

        DB::statement(
            'ALTER TABLE opportunities_feedback ADD CONSTRAINT opportunities_feedback_assessment_allowed '.
            "CHECK (assessment IN ('relevant', 'irrelevant'))"
        );
    }
};
