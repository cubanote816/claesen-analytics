<?php

declare(strict_types=1);

namespace Modules\Mailing\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Mailing\Support\EngagementRules;
use PHPUnit\Framework\TestCase;

/** CLA-712 (S6a, S6b): deterministic engagement rules, no database. */
final class EngagementRulesTest extends TestCase
{
    private CarbonImmutable $sent;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sent = CarbonImmutable::parse('2026-11-14 15:00:00', 'Europe/Brussels');
        $this->now = $this->sent->addDay();
    }

    private function rules(array $override = []): EngagementRules
    {
        return new EngagementRules(array_replace_recursive([
            'bot' => [
                'min_seconds_after_send' => 60,
                'scanner_user_agents' => ['/Chrome\/42\.0\.2311\.135/', '/^Mozilla\/5\.0$/'],
                'burst_seconds' => 10,
                'burst_min_links' => 2,
            ],
            'weights' => ['click' => 10, 'click_cap_per_message' => 30, 'active_day' => 3, 'open_per_day' => 1, 'open_cap' => 5, 'multi_contact' => 3],
            'half_life_days' => 30,
            'timezone' => 'Europe/Brussels',
        ], $override));
    }

    private function event(string $type, string $at, string $ua = 'Mozilla/5.0 (Windows NT 10.0) Outlook', ?string $link = null): array
    {
        return ['type' => $type, 'at' => CarbonImmutable::parse($at, 'Europe/Brussels'), 'user_agent' => $ua, 'link_url' => $link];
    }

    private function message(int $id, array $events): array
    {
        return ['id' => $id, 'sent_at' => $this->sent, 'events' => $events];
    }

    public function test_no_signal_scores_zero(): void
    {
        $result = $this->rules()->score([$this->message(1, [])], $this->now);

        $this->assertSame(0.0, $result['score']);
        $this->assertSame([], $result['reasons']);
    }

    public function test_a_human_click_is_worth_ten_plus_its_active_day(): void
    {
        $result = $this->rules()->score([$this->message(1, [
            $this->event('clicked', '2026-11-14 22:00:00', link: 'https://x.be'),
        ])], $this->sent->addHours(7));

        $this->assertSame(13.0, $result['score']);
        $this->assertSame(1, $result['signals']['human_clicks']);
        $this->assertContains('1 human click', $result['reasons']);
        $this->assertContains('1 active day', $result['reasons']);
    }

    public function test_events_within_sixty_seconds_of_sending_are_ignored(): void
    {
        $result = $this->rules()->score([$this->message(1, [
            $this->event('clicked', '2026-11-14 15:00:09', link: 'https://x.be'),
            $this->event('opened', '2026-11-14 15:00:59'),
        ])], $this->now);

        $this->assertSame(0.0, $result['score']);
        $this->assertSame(2, $result['signals']['ignored_automated']);
        $this->assertContains('ignored 2 automated events', $result['reasons']);
    }

    public function test_scanner_user_agents_are_ignored(): void
    {
        $result = $this->rules()->score([$this->message(1, [
            $this->event('opened', '2026-11-14 18:00:00', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/42.0.2311.135 Safari/537.36 Edge/12.10136'),
            $this->event('opened', '2026-11-14 18:30:00', 'Mozilla/5.0'),
        ])], $this->now);

        $this->assertSame(0.0, $result['score']);
        $this->assertSame(2, $result['signals']['ignored_automated']);
    }

    public function test_google_image_proxy_opens_count(): void
    {
        $result = $this->rules(['half_life_days' => 100000])->score([$this->message(1, [
            $this->event('opened', '2026-11-14 18:00:00', 'Mozilla/5.0 (Windows NT 5.1; rv:11.0) Gecko Firefox/11.0 (via ggpht.com GoogleImageProxy)'),
        ])], $this->now);

        $this->assertSame(4.0, $result['score']);
    }

    public function test_a_burst_of_clicks_on_different_links_is_ignored(): void
    {
        $result = $this->rules()->score([$this->message(1, [
            $this->event('clicked', '2026-11-14 18:00:00', link: 'https://x.be/a'),
            $this->event('clicked', '2026-11-14 18:00:04', link: 'https://x.be/b'),
            $this->event('clicked', '2026-11-15 09:00:00', link: 'https://x.be/a'),
        ])], $this->sent->addDays(2));

        $this->assertSame(1, $result['signals']['human_clicks']);
        $this->assertSame(2, $result['signals']['ignored_automated']);
    }

    public function test_clicks_are_capped_per_message(): void
    {
        $clicks = [];
        foreach (range(0, 4) as $i) {
            $clicks[] = $this->event('clicked', '2026-11-14 18:0'.$i.':30', link: 'https://x.be');
        }

        $result = $this->rules(['half_life_days' => 100000])->score([$this->message(1, $clicks)], $this->now);

        $this->assertSame(5, $result['signals']['human_clicks']);
        $this->assertSame(33.0, $result['score']);
    }

    public function test_opens_count_once_per_day_and_are_capped(): void
    {
        $opens = [];
        foreach (range(1, 7) as $day) {
            $opens[] = $this->event('opened', sprintf('2026-11-%02d 10:00:00', 14 + $day));
            $opens[] = $this->event('opened', sprintf('2026-11-%02d 11:00:00', 14 + $day));
        }

        $result = $this->rules(['half_life_days' => 100000])->score([$this->message(1, $opens)], CarbonImmutable::parse('2026-11-22 12:00:00', 'Europe/Brussels'));

        $this->assertSame(7, $result['signals']['open_days']);
        $this->assertSame(7, $result['signals']['active_days']);
        $this->assertSame(26.0, $result['score']);
        $this->assertContains('opened on 7 days (counted 5)', $result['reasons']);
    }

    public function test_two_engaged_contacts_add_a_bonus(): void
    {
        $result = $this->rules(['half_life_days' => 100000])->score([
            $this->message(1, [$this->event('opened', '2026-11-14 18:00:00')]),
            $this->message(2, [$this->event('opened', '2026-11-14 19:00:00')]),
        ], $this->now);

        $this->assertSame(2, $result['signals']['engaged_contacts']);
        $this->assertSame(1, $result['signals']['active_days']);
        $this->assertSame(7.0, $result['score']);
        $this->assertContains('2 contacts engaged', $result['reasons']);
    }

    public function test_last_human_activity_ignores_automated_events(): void
    {
        $result = $this->rules()->score([$this->message(1, [
            $this->event('opened', '2026-11-14 18:00:00'),
            $this->event('opened', '2026-11-15 09:00:00', 'Mozilla/5.0'),
        ])], $this->now);

        $this->assertSame('2026-11-14 18:00:00', $result['last_human_activity_at']?->format('Y-m-d H:i:s'));
        $this->assertNull($this->rules()->score([$this->message(1, [])], $this->now)['last_human_activity_at']);
    }

    public function test_points_halve_every_half_life(): void
    {
        $message = $this->message(1, [$this->event('clicked', '2026-11-14 22:00:00', link: 'https://x.be')]);
        $fresh = $this->rules()->score([$message], CarbonImmutable::parse('2026-11-14 22:00:00', 'Europe/Brussels'));
        $old = $this->rules()->score([$message], CarbonImmutable::parse('2026-12-14 22:00:00', 'Europe/Brussels'));

        $this->assertSame(13.0, $fresh['score']);
        $this->assertSame(6.5, $old['score']);
    }
}
