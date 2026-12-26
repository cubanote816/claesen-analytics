<?php

declare(strict_types=1);

namespace Modules\Mailing\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Mailing\Models\CampaignMessage;
use Modules\Mailing\Models\EngagementScore;
use Modules\Mailing\Models\SuppressionEntry;
use Modules\Mailing\Support\EngagementRules;
use Modules\Prospects\Models\Prospect;

/**
 * CLA-712 (S6c, S6d): recomputes mailing_engagement_scores for every prospect
 * that received a campaign message. Excluded prospects (unsubscribe,
 * complaint or hard bounce event, suppression list, unsubscribed_at) and
 * prospects scoring 0 get no row; their old row is removed. Idempotent.
 * Reads mailing_message_events only (append-only, never written here).
 */
class EngagementScoringService
{
    private const NEGATIVE_EVENTS = ['unsubscribed', 'complained', 'bounced_hard'];

    private const CHUNK = 200;

    /** @return array{scored: int, excluded: int, removed: int} */
    public function recompute(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $config = config('mailing.engagement');
        $rules = new EngagementRules($config);
        $totals = ['scored' => 0, 'excluded' => 0, 'removed' => 0];

        $suppressedEmails = SuppressionEntry::query()->pluck('email')->map(fn (string $email): string => mb_strtolower(trim($email)))->flip();
        $suppressedProspects = SuppressionEntry::query()->whereNotNull('prospect_id')->pluck('prospect_id')->flip();
        $unsubscribed = Prospect::query()->whereNotNull('unsubscribed_at')->pluck('id')->flip();

        $prospectIds = CampaignMessage::query()->whereNotNull('prospect_id')->distinct()->pluck('prospect_id');

        foreach ($prospectIds->chunk(self::CHUNK) as $chunk) {
            $messages = CampaignMessage::query()->with('events')->whereIn('prospect_id', $chunk)->get()->groupBy('prospect_id');
            $rows = [];
            $remove = [];

            foreach ($messages as $prospectId => $prospectMessages) {
                if ($this->isExcluded($prospectMessages, (int) $prospectId, $suppressedEmails, $suppressedProspects, $unsubscribed)) {
                    $totals['excluded']++;
                    $remove[] = $prospectId;

                    continue;
                }

                $result = $rules->score($this->toRuleInput($prospectMessages), $now);

                if ($result['score'] <= 0) {
                    $remove[] = $prospectId;

                    continue;
                }

                $totals['scored']++;
                $rows[] = [
                    'prospect_id' => $prospectId,
                    'score' => $result['score'],
                    'reasons' => json_encode($result['reasons']),
                    'signals' => json_encode($result['signals']),
                    'rules_version' => (string) $config['rules_version'],
                    'last_human_activity_at' => $result['last_human_activity_at'],
                    'computed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::transaction(function () use ($rows, $remove, &$totals): void {
                if ($rows !== []) {
                    EngagementScore::query()->upsert($rows, ['prospect_id'], ['score', 'reasons', 'signals', 'rules_version', 'last_human_activity_at', 'computed_at', 'updated_at']);
                }

                if ($remove !== []) {
                    $totals['removed'] += EngagementScore::query()->whereIn('prospect_id', $remove)->delete();
                }
            });
        }

        $totals['removed'] += EngagementScore::query()->whereNotIn('prospect_id', $prospectIds)->delete();

        return $totals;
    }

    /** @param  Collection<int, CampaignMessage>  $messages */
    private function isExcluded(Collection $messages, int $prospectId, Collection $suppressedEmails, Collection $suppressedProspects, Collection $unsubscribed): bool
    {
        if ($unsubscribed->has($prospectId) || $suppressedProspects->has($prospectId)) {
            return true;
        }

        return $messages->contains(fn (CampaignMessage $message): bool => $suppressedEmails->has(mb_strtolower(trim((string) $message->email)))
            || $message->events->contains(fn ($event): bool => in_array($event->event_type->value, self::NEGATIVE_EVENTS, true)));
    }

    /**
     * @param  Collection<int, CampaignMessage>  $messages
     * @return list<array{id: int, sent_at: ?CarbonInterface, events: list<array{type: string, at: CarbonInterface, user_agent: ?string, link_url: ?string}>}>
     */
    private function toRuleInput(Collection $messages): array
    {
        return $messages->filter(fn (CampaignMessage $message): bool => $message->sent_at !== null)->map(fn (CampaignMessage $message): array => [
            'id' => $message->id,
            'sent_at' => CarbonImmutable::instance($message->sent_at),
            'events' => $message->events->map(fn ($event): array => [
                'type' => $event->event_type->value,
                'at' => CarbonImmutable::instance($event->occurred_at),
                'user_agent' => $event->metadata['user_agent'] ?? null,
                'link_url' => $event->metadata['link_url'] ?? null,
            ])->values()->all(),
        ])->values()->all();
    }
}
