<?php

declare(strict_types=1);

namespace Modules\Mailing\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Mailing\Enums\MessageEventType;
use Modules\Mailing\Models\CampaignMessage;
use Modules\Mailing\Models\EngagementScore;
use Modules\Mailing\Models\MessageEvent;
use Modules\Mailing\Models\SuppressionEntry;
use Modules\Mailing\Services\EngagementScoringService;
use Modules\Prospects\Models\Prospect;
use Tests\TestCase;

/** CLA-712 (S6c, S6d, S6e): scores stored per prospect, exclusions, idempotency. */
final class EngagementScoringTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $sent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sent = CarbonImmutable::parse('2026-11-14 15:00:00');
        $this->travelTo($this->sent->addDay());
    }

    private function message(?Prospect $prospect = null, string $email = 'club@example.be'): CampaignMessage
    {
        return CampaignMessage::factory()->sent()->create([
            'prospect_id' => ($prospect ?? Prospect::factory()->create())->id,
            'email' => $email,
            'sent_at' => $this->sent,
        ]);
    }

    private function event(CampaignMessage $message, MessageEventType $type, int $secondsAfterSend, string $ua = 'Mozilla/5.0 (Windows NT 10.0) Outlook', ?string $link = 'https://www.claesen-verlichting.be'): void
    {
        MessageEvent::create([
            'message_id' => $message->id,
            'event_type' => $type,
            'occurred_at' => $this->sent->addSeconds($secondsAfterSend),
            'metadata' => ['ip' => '1.2.3.4', 'user_agent' => $ua] + ($type === MessageEventType::CLICKED ? ['link_url' => $link] : []),
        ]);
    }

    private function recompute(): array
    {
        return app(EngagementScoringService::class)->recompute();
    }

    public function test_a_human_click_beats_scanner_only_clicks(): void
    {
        $human = $this->message();
        $this->event($human, MessageEventType::CLICKED, 7 * 3600);
        $this->event($human, MessageEventType::OPENED, 7 * 3600 - 30);

        $scanned = $this->message();
        $this->event($scanned, MessageEventType::CLICKED, 9);
        $this->event($scanned, MessageEventType::CLICKED, 23);
        $this->event($scanned, MessageEventType::OPENED, 3600, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/42.0.2311.135 Safari/537.36 Edge/12.10136');

        $this->assertSame(['scored' => 1, 'excluded' => 0, 'removed' => 0], $this->recompute());

        $row = EngagementScore::query()->sole();
        $this->assertSame($human->prospect_id, $row->prospect_id);
        $this->assertGreaterThan(10, $row->score);
        $this->assertContains('1 human click', $row->reasons);
        $this->assertSame(config('mailing.engagement.rules_version'), $row->rules_version);
        $this->assertNotNull($row->computed_at);
        $this->assertSame($this->sent->addSeconds(7 * 3600)->toDateTimeString(), $row->last_human_activity_at?->toDateTimeString());
        $this->assertNull(EngagementScore::query()->where('prospect_id', $scanned->prospect_id)->first());
    }

    public function test_messages_of_the_same_prospect_are_summed(): void
    {
        $prospect = Prospect::factory()->create();
        $a = $this->message($prospect, 'a@example.be');
        $b = $this->message($prospect, 'b@example.be');
        $this->event($a, MessageEventType::OPENED, 4000);
        $this->event($b, MessageEventType::OPENED, 5000);

        $this->recompute();

        $row = EngagementScore::query()->sole();
        $this->assertSame(2, $row->signals['engaged_contacts']);
        $this->assertContains('2 contacts engaged', $row->reasons);
    }

    public function test_excluded_prospects_get_no_score(): void
    {
        $cases = [
            'unsubscribe' => fn (CampaignMessage $m) => $this->event($m, MessageEventType::UNSUBSCRIBED, 7200),
            'complaint' => fn (CampaignMessage $m) => $this->event($m, MessageEventType::COMPLAINED, 7200),
            'hard bounce' => fn (CampaignMessage $m) => $this->event($m, MessageEventType::BOUNCED_HARD, 7200),
            'suppressed email' => fn (CampaignMessage $m) => SuppressionEntry::factory()->create(['email' => strtoupper($m->email), 'prospect_id' => null]),
            'suppressed prospect' => fn (CampaignMessage $m) => SuppressionEntry::factory()->create(['email' => 'other@example.be', 'prospect_id' => $m->prospect_id]),
            'unsubscribed prospect' => fn (CampaignMessage $m) => Prospect::query()->whereKey($m->prospect_id)->update(['unsubscribed_at' => now()]),
        ];

        foreach ($cases as $case => $exclude) {
            $message = $this->message(email: str_replace(' ', '-', $case).'@example.be');
            $this->event($message, MessageEventType::CLICKED, 7200);
            $exclude($message);
        }

        $this->assertSame(['scored' => 0, 'excluded' => 6, 'removed' => 0], $this->recompute());
        $this->assertSame(0, EngagementScore::query()->count());
    }

    public function test_recomputing_does_not_duplicate_and_removes_newly_excluded(): void
    {
        $message = $this->message();
        $this->event($message, MessageEventType::CLICKED, 7200);

        $this->recompute();
        $this->recompute();
        $this->assertSame(1, EngagementScore::query()->count());

        $this->event($message, MessageEventType::UNSUBSCRIBED, 9000);

        $this->assertSame(['scored' => 0, 'excluded' => 1, 'removed' => 1], $this->recompute());
        $this->assertSame(0, EngagementScore::query()->count());
    }

    public function test_the_command_reports_counts(): void
    {
        $message = $this->message();
        $this->event($message, MessageEventType::OPENED, 7200);

        $this->artisan('mailing:score-engagement')
            ->expectsOutputToContain('Scored 1 prospects, excluded 0, removed 0.')
            ->assertExitCode(0);

        $this->assertSame(1, EngagementScore::query()->count());
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'mailing:score-engagement'));

        $this->assertNotNull($event);
        $this->assertSame('0 6 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
