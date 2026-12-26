<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Opportunities\Enums\EvaluationTier;
use Modules\Opportunities\Enums\OpportunityStatus;
use Modules\Opportunities\Mail\WeeklyPipelineDigestMail;
use Modules\Opportunities\Models\DigestRecipient;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityDigestDelivery;
use Modules\Opportunities\Models\OpportunityNotice;
use Modules\Opportunities\Models\OpportunitySource;
use RuntimeException;
use Tests\TestCase;

/**
 * CLA-419 Work Unit 3 — the command is the only entry point that actually
 * sends. Every test fakes Mail (D2, never a real transport). Covers
 * recipient gating (D1), idempotency (D3), qualification content (D4),
 * profit-labelling (D5), and delivery-history/PII (D6).
 */
class SendWeeklyPipelineDigestCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = '2026-09-21';

    private function makeQualifyingOpportunity(string $title): Opportunity
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        $notice = OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'title' => $title,
            'normalized_status' => OpportunityStatus::Active,
            'submission_deadline_at' => now()->addDays(10),
            'value_amount' => '25000.0000',
            'value_currency' => 'EUR',
        ]);

        DB::table('opportunities_evaluations')->insert([
            'opportunity_id' => $opportunity->id,
            'opportunity_notice_id' => $notice->id,
            'scoring_version' => 'v1',
            'parameters_snapshot' => json_encode([]),
            'input_hash' => hash('sha256', Str::random(16)),
            'tier' => EvaluationTier::Scored->value,
            'hard_filter' => json_encode([]),
            'axes' => json_encode([]),
            'flags' => json_encode([]),
            'fit_score' => 82.0,
            'profitability_status' => 'unknown_needs_review',
            'ai_status' => 'succeeded',
            'evaluated_at' => now(),
            'created_at' => now(),
        ]);

        return $opportunity;
    }

    private function makeNonQualifyingOpportunity(string $title): Opportunity
    {
        $source = OpportunitySource::factory()->create();
        $opportunity = Opportunity::factory()->for($source, 'source')->create();
        OpportunityNotice::factory()->for($source, 'source')->for($opportunity)->create([
            'title' => $title,
            'normalized_status' => OpportunityStatus::Cancelled,
        ]);

        return $opportunity;
    }

    public function test_zero_recipients_sends_nothing(): void
    {
        Mail::fake();

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, OpportunityDigestDelivery::count());
    }

    public function test_one_active_confirmed_recipient_receives_exactly_one_digest(): void
    {
        Mail::fake();
        $recipient = DigestRecipient::factory()->activeConfirmed()->create();
        $this->makeQualifyingOpportunity('Sports hall lighting upgrade');

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertSent(WeeklyPipelineDigestMail::class, 1);
        $this->assertSame(1, OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)
            ->where('period_key', self::PERIOD)
            ->where('status', 'sent')
            ->count());
    }

    public function test_an_inactive_recipient_is_never_mailed(): void
    {
        Mail::fake();
        DigestRecipient::factory()->confirmed()->create(['is_active' => false]);

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_an_unconfirmed_recipient_is_never_mailed(): void
    {
        // DigestRecipient::booted() rejects is_active=true with a null
        // confirmed_at via Eloquent -- that combination is unreachable
        // through the model. This proves the command's own
        // whereNotNull('confirmed_at') filter is real defense-in-depth,
        // not dead code, against a row that could only exist via a raw
        // insert (e.g. a future migration bug), bypassing the guard.
        Mail::fake();
        DB::table('opportunities_digest_recipients')->insert([
            'delivery_email' => encrypt('nobody@example.test'),
            'is_active' => true,
            'confirmed_at' => null,
            'confirmed_by_user_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_running_twice_for_the_same_period_sends_only_once(): void
    {
        Mail::fake();
        DigestRecipient::factory()->activeConfirmed()->create();
        $this->makeQualifyingOpportunity('Repeat-safe opportunity');

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();
        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertSent(WeeklyPipelineDigestMail::class, 1);
        $this->assertSame(1, OpportunityDigestDelivery::where('status', 'sent')->count());
    }

    public function test_a_prior_failed_delivery_does_not_block_a_retry(): void
    {
        $recipient = DigestRecipient::factory()->activeConfirmed()->create();
        OpportunityDigestDelivery::create([
            'digest_recipient_id' => $recipient->id,
            'period_key' => self::PERIOD,
            'status' => 'failed',
            'opportunity_ids' => [],
            'error_message' => 'RuntimeException: previous attempt failed',
            'attempted_at' => now(),
        ]);

        Mail::fake();
        $this->makeQualifyingOpportunity('Retried opportunity');

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertSent(WeeklyPipelineDigestMail::class, 1);
        $this->assertSame(
            2,
            OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)->where('period_key', self::PERIOD)->count()
        );
        $this->assertSame(
            1,
            OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)->where('period_key', self::PERIOD)->where('status', 'sent')->count()
        );
    }

    public function test_a_send_failure_is_recorded_without_recipient_pii(): void
    {
        $recipient = DigestRecipient::factory()->activeConfirmed()->create([
            'display_name' => 'Secret Reviewer Name',
        ]);
        $plainEmail = $recipient->delivery_email;

        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP connection refused'));

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        $delivery = OpportunityDigestDelivery::where('digest_recipient_id', $recipient->id)->first();
        $this->assertNotNull($delivery);
        $this->assertSame('failed', $delivery->status->value);
        $this->assertStringContainsString('SMTP connection refused', $delivery->error_message);
        $this->assertStringNotContainsString('Secret Reviewer Name', $delivery->error_message);
        $this->assertStringNotContainsString($plainEmail, $delivery->error_message);
    }

    public function test_qualifying_opportunity_appears_and_non_qualifying_does_not(): void
    {
        Mail::fake();
        DigestRecipient::factory()->activeConfirmed()->create();
        $this->makeQualifyingOpportunity('Qualifying Sports Hall Project');
        $this->makeNonQualifyingOpportunity('Cancelled Ghost Project');

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertSent(WeeklyPipelineDigestMail::class, function (WeeklyPipelineDigestMail $mail): bool {
            $rendered = $mail->render();

            return str_contains($rendered, 'Qualifying Sports Hall Project')
                && ! str_contains($rendered, 'Cancelled Ghost Project');
        });
    }

    public function test_contract_value_is_never_labelled_as_profit(): void
    {
        Mail::fake();
        DigestRecipient::factory()->activeConfirmed()->create();
        $this->makeQualifyingOpportunity('Value labelling check project');

        $this->artisan('opportunities:send-weekly-digest', ['--date' => self::PERIOD])->assertSuccessful();

        Mail::assertSent(WeeklyPipelineDigestMail::class, function (WeeklyPipelineDigestMail $mail): bool {
            // strip_tags() removes inline `style="margin: ..."` CSS along
            // with the tags themselves, so this checks only the visible
            // text -- a CSS margin declaration must never be mistaken for
            // a financial claim about profit/margin.
            $visibleText = mb_strtolower(strip_tags($mail->render()));

            return ! str_contains($visibleText, 'beneficio') && ! str_contains($visibleText, 'profit') && ! str_contains($visibleText, 'margin');
        });
    }
}
