<?php

declare(strict_types=1);

namespace Modules\Mailing\Support;

use Carbon\CarbonInterface;

/**
 * CLA-712 (S6a, S6b): deterministic, explainable engagement score for one
 * prospect, from all of its messages. Pure: no database, no AI.
 *
 * Bot filter: an open or click does not count when it happens less than
 * bot.min_seconds_after_send after the message was sent, when its user agent
 * matches a bot.scanner_user_agents regex, or when it is a click inside a
 * burst (clicks on bot.burst_min_links+ distinct links of the same message
 * within bot.burst_seconds).
 *
 * Points: human click = weights.click (per message, capped at
 * weights.click_cap_per_message); each distinct day with human activity =
 * weights.active_day; human opens = weights.open_per_day per distinct day, at
 * most weights.open_cap days; weights.multi_contact when 2+ messages of the
 * prospect have human activity. Every point is multiplied by
 * 0.5^(age_days / half_life_days) of the event it comes from; caps apply to
 * the decayed points (clicks) and to the number of counted days (opens),
 * keeping the most recent ones.
 *
 * @phpstan-type Event array{type: string, at: CarbonInterface, user_agent: ?string, link_url: ?string}
 * @phpstan-type Message array{id: int, sent_at: ?CarbonInterface, events: list<Event>}
 */
final class EngagementRules
{
    /** @param  array<string, mixed>  $config  config('mailing.engagement') */
    public function __construct(private readonly array $config) {}

    /**
     * @param  list<Message>  $messages
     * @return array{score: float, reasons: list<string>, signals: array<string, int>, last_human_activity_at: ?CarbonInterface}
     */
    public function score(array $messages, CarbonInterface $now): array
    {
        $weights = $this->config['weights'];
        $timezone = $this->config['timezone'] ?? 'Europe/Brussels';

        $clickPoints = 0.0;
        $humanClicks = 0;
        $ignored = 0;
        $openDays = [];
        $activeDays = [];
        $engagedContacts = 0;
        $latestFactor = 0.0;
        $lastHuman = null;

        foreach ($messages as $message) {
            $engagement = array_values(array_filter(
                $message['events'],
                fn (array $event): bool => in_array($event['type'], ['opened', 'clicked'], true),
            ));
            $burst = $this->burstClicks($engagement);
            $messageClickPoints = 0.0;
            $engaged = false;

            foreach ($engagement as $index => $event) {
                if (isset($burst[$index]) || $this->isAutomated($event, $message['sent_at'])) {
                    $ignored++;

                    continue;
                }

                $engaged = true;
                $lastHuman = $lastHuman === null || $event['at'] > $lastHuman ? $event['at'] : $lastHuman;
                $factor = $this->decay($event['at'], $now);
                $latestFactor = max($latestFactor, $factor);
                $day = $event['at']->copy()->setTimezone($timezone)->toDateString();
                $activeDays[$day] = max($activeDays[$day] ?? 0.0, $factor);

                if ($event['type'] === 'clicked') {
                    $humanClicks++;
                    $messageClickPoints += $weights['click'] * $factor;
                } else {
                    $openDays[$day] = max($openDays[$day] ?? 0.0, $factor);
                }
            }

            $clickPoints += min((float) $weights['click_cap_per_message'], $messageClickPoints);
            $engagedContacts += $engaged ? 1 : 0;
        }

        $countedOpenDays = $openDays;
        rsort($countedOpenDays);
        $countedOpenDays = array_slice($countedOpenDays, 0, (int) $weights['open_cap']);

        $score = $clickPoints
            + $weights['open_per_day'] * array_sum($countedOpenDays)
            + $weights['active_day'] * array_sum($activeDays)
            + ($engagedContacts >= 2 ? $weights['multi_contact'] * $latestFactor : 0.0);

        $signals = [
            'human_clicks' => $humanClicks,
            'open_days' => count($openDays),
            'active_days' => count($activeDays),
            'engaged_contacts' => $engagedContacts,
            'ignored_automated' => $ignored,
        ];

        return [
            'score' => round($score, 2),
            'reasons' => $this->reasons($signals, count($countedOpenDays)),
            'signals' => $signals,
            'last_human_activity_at' => $lastHuman,
        ];
    }

    /** @param  Event  $event */
    private function isAutomated(array $event, ?CarbonInterface $sentAt): bool
    {
        $bot = $this->config['bot'];

        if ($sentAt !== null && $sentAt->diffInSeconds($event['at'], false) < $bot['min_seconds_after_send']) {
            return true;
        }

        foreach ($bot['scanner_user_agents'] as $pattern) {
            if (preg_match($pattern, (string) ($event['user_agent'] ?? '')) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indexes of clicks that belong to a burst.
     *
     * @param  list<Event>  $events
     * @return array<int, true>
     */
    private function burstClicks(array $events): array
    {
        $bot = $this->config['bot'];
        $clicks = array_filter($events, fn (array $event): bool => $event['type'] === 'clicked');
        $burst = [];

        foreach ($clicks as $i => $first) {
            $window = array_filter($clicks, fn (array $click): bool => $click['at'] >= $first['at']
                && $first['at']->diffInSeconds($click['at']) <= $bot['burst_seconds']);
            $links = array_unique(array_map(fn (array $click): string => (string) $click['link_url'], $window));

            if (count($links) >= $bot['burst_min_links']) {
                $burst += array_fill_keys(array_keys($window), true);
            }
        }

        return $burst;
    }

    private function decay(CarbonInterface $at, CarbonInterface $now): float
    {
        $ageDays = max(0.0, $at->diffInSeconds($now, false) / 86400);

        return 0.5 ** ($ageDays / $this->config['half_life_days']);
    }

    /**
     * @param  array<string, int>  $signals
     * @return list<string>
     */
    private function reasons(array $signals, int $countedOpenDays): array
    {
        $plural = fn (int $n, string $one, string $many): string => $n.' '.($n === 1 ? $one : $many);
        $reasons = [];

        if ($signals['human_clicks'] > 0) {
            $reasons[] = $plural($signals['human_clicks'], 'human click', 'human clicks');
        }

        if ($signals['open_days'] > 0) {
            $reasons[] = $signals['open_days'] > $countedOpenDays
                ? "opened on {$signals['open_days']} days (counted {$countedOpenDays})"
                : 'opened on '.$plural($signals['open_days'], 'day', 'days');
        }

        if ($signals['active_days'] > 0) {
            $reasons[] = $plural($signals['active_days'], 'active day', 'active days');
        }

        if ($signals['engaged_contacts'] >= 2) {
            $reasons[] = "{$signals['engaged_contacts']} contacts engaged";
        }

        if ($signals['ignored_automated'] > 0) {
            $reasons[] = 'ignored '.$plural($signals['ignored_automated'], 'automated event', 'automated events');
        }

        return $reasons;
    }
}
