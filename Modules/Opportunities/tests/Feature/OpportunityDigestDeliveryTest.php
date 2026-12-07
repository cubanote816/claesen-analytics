<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Opportunities\Enums\DigestDeliveryStatus;
use Modules\Opportunities\Models\DigestRecipient;
use Modules\Opportunities\Models\OpportunityDigestDelivery;
use Tests\TestCase;

/**
 * CLA-419 Work Unit 1 — opportunities_digest_deliveries is append-only
 * history: a retry after a failure creates a new row, never edits the
 * failed one. No unique constraint forces one row per (recipient, period)
 * -- idempotency is an application-level check (Work Unit 3), not a DB
 * constraint, precisely so this history stays intact.
 */
class OpportunityDigestDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function makeRecipient(): DigestRecipient
    {
        return DigestRecipient::factory()->activeConfirmed()->create();
    }

    public function test_status_check_accepts_sent_and_failed(): void
    {
        $recipient = $this->makeRecipient();

        foreach (['sent', 'failed'] as $status) {
            OpportunityDigestDelivery::create([
                'digest_recipient_id' => $recipient->id,
                'period_key' => '2026-09-21',
                'status' => $status,
                'opportunity_ids' => [1, 2],
                'attempted_at' => now(),
            ]);
        }

        $this->assertSame(2, OpportunityDigestDelivery::count());
    }

    public function test_status_check_rejects_an_unknown_value(): void
    {
        $recipient = $this->makeRecipient();

        $this->expectException(QueryException::class);

        DB::table('opportunities_digest_deliveries')->insert([
            'digest_recipient_id' => $recipient->id,
            'period_key' => '2026-09-21',
            'status' => 'pending',
            'opportunity_ids' => json_encode([]),
            'attempted_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function test_multiple_rows_for_the_same_recipient_and_period_are_allowed(): void
    {
        $recipient = $this->makeRecipient();

        OpportunityDigestDelivery::create([
            'digest_recipient_id' => $recipient->id,
            'period_key' => '2026-09-21',
            'status' => DigestDeliveryStatus::Failed,
            'opportunity_ids' => [],
            'error_message' => 'RuntimeException: boom',
            'attempted_at' => now(),
        ]);
        OpportunityDigestDelivery::create([
            'digest_recipient_id' => $recipient->id,
            'period_key' => '2026-09-21',
            'status' => DigestDeliveryStatus::Sent,
            'opportunity_ids' => [1],
            'attempted_at' => now(),
        ]);

        $this->assertSame(
            2,
            OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)
                ->where('period_key', '2026-09-21')
                ->count()
        );
    }

    public function test_delivery_cannot_be_updated_after_creation(): void
    {
        $delivery = OpportunityDigestDelivery::create([
            'digest_recipient_id' => $this->makeRecipient()->id,
            'period_key' => '2026-09-21',
            'status' => DigestDeliveryStatus::Sent,
            'opportunity_ids' => [],
            'attempted_at' => now(),
        ]);

        $this->expectException(LogicException::class);

        $delivery->status = DigestDeliveryStatus::Failed;
        $delivery->save();
    }

    public function test_delivery_cannot_be_deleted(): void
    {
        $delivery = OpportunityDigestDelivery::create([
            'digest_recipient_id' => $this->makeRecipient()->id,
            'period_key' => '2026-09-21',
            'status' => DigestDeliveryStatus::Sent,
            'opportunity_ids' => [],
            'attempted_at' => now(),
        ]);

        $this->expectException(LogicException::class);

        $delivery->delete();
    }
}
