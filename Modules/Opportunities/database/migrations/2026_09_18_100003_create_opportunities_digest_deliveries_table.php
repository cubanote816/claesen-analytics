<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities_digest_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('digest_recipient_id')
                ->constrained('opportunities_digest_recipients')
                ->restrictOnDelete();
            $table->date('period_key');
            $table->string('status', 16);
            $table->json('opportunity_ids');
            $table->string('error_message', 2000)->nullable();
            $table->dateTime('attempted_at');
            $table->dateTime('created_at');

            $table->index(['digest_recipient_id', 'period_key'], 'opportunities_digest_deliveries_recipient_period_idx');
        });

        DB::statement(
            'ALTER TABLE opportunities_digest_deliveries ADD CONSTRAINT opportunities_digest_deliveries_status_allowed '.
            "CHECK (status IN ('sent', 'failed'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities_digest_deliveries');
    }
};
