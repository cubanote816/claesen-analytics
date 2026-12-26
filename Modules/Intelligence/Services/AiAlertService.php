<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Intelligence\Models\AiAlertDelivery;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiUsageEvent;

/**
 * CLA-746 (F5): which AI alerts are pending right now. Pure detection: it reads
 * the balance summary and the usage events and skips what `ai_alert_deliveries`
 * already holds. Sending and recording is the command's job.
 *
 * Every alert is `{provider, kind, period_key, params}`; params carry only EUR
 * amounts, percentages, counts and dates, never provider text.
 */
class AiAlertService
{
    public const BUDGET_80 = 'budget_80';

    public const BUDGET_100 = 'budget_100';

    public const CREDIT_EXPIRING = 'credit_expiring';

    public const INSUFFICIENT_CREDIT = 'insufficient_credit';

    public const CREDENTIALS_FAILING = 'credentials_failing';

    public const EXPIRY_WINDOW_DAYS = 30;

    public function __construct(private readonly AiBalanceService $balance) {}

    /**
     * @return list<array{provider: string, kind: string, period_key: string, params: array<string, mixed>}>
     */
    public function detect(?CarbonInterface $now = null): array
    {
        $now = $now === null ? Carbon::now() : Carbon::instance($now);
        $summary = $this->balance->summary($now);

        $alerts = [];

        foreach (AiBalanceService::PROVIDERS as $provider) {
            array_push($alerts, ...$this->budgetAlerts($provider, $summary[$provider], $now));
            array_push($alerts, ...$this->expiryAlerts($provider, $now));
            array_push($alerts, ...$this->failureAlerts($provider, $now));
        }

        return array_values(array_filter($alerts, fn (array $a): bool => ! AiAlertDelivery::query()
            ->where(['provider' => $a['provider'], 'kind' => $a['kind'], 'period_key' => $a['period_key']])
            ->exists()));
    }

    /** @param  array<string, mixed>  $row */
    private function budgetAlerts(string $provider, array $row, Carbon $now): array
    {
        $credit = $row['budget_or_credit_eur'];
        $periodKey = null;

        if ($row['mode'] === 'postpaid') {
            $spend = $row['spend_month_eur'];
            $periodKey = $now->format('Y-m');
        } elseif ($row['mode'] === 'prepaid' && $credit !== null && $row['available_eur'] !== null) {
            $first = $this->activeTopups($provider, $now)->first();
            $spend = AiMoney::formatCents(AiMoney::centsFromDecimal($credit) - AiMoney::centsFromDecimal($row['available_eur']));
            $periodKey = $first === null ? null : $first->id.':'.$credit;
        } else {
            return [];
        }

        if ($credit === null || $spend === null || $periodKey === null) {
            return [];
        }

        $creditCents = AiMoney::centsFromDecimal($credit);
        $spendCents = AiMoney::centsFromDecimal($spend);

        if ($creditCents <= 0) {
            return [];
        }

        $kind = match (true) {
            $spendCents * 100 >= $creditCents * 100 => self::BUDGET_100,
            $spendCents * 100 >= $creditCents * 80 => self::BUDGET_80,
            default => null,
        };

        if ($kind === null) {
            return [];
        }

        return [[
            'provider' => $provider,
            'kind' => $kind,
            'period_key' => $periodKey,
            'params' => [
                'spend_eur' => $spend,
                'budget_eur' => $credit,
                'percent' => (string) intdiv($spendCents * 100, $creditCents),
            ],
        ]];
    }

    private function expiryAlerts(string $provider, Carbon $now): array
    {
        $limit = $now->copy()->startOfDay()->addDays(self::EXPIRY_WINDOW_DAYS);
        $alerts = [];

        foreach ($this->activeTopups($provider, $now) as $topup) {
            if ($topup->expires_at === null || $topup->expires_at->copy()->startOfDay()->gt($limit)) {
                continue;
            }

            $alerts[] = [
                'provider' => $provider,
                'kind' => self::CREDIT_EXPIRING,
                'period_key' => (string) $topup->id,
                'params' => [
                    'expires_at' => $topup->expires_at->toDateString(),
                    'days' => (string) $now->copy()->startOfDay()->diffInDays($topup->expires_at->copy()->startOfDay()),
                ],
            ];
        }

        return $alerts;
    }

    private function failureAlerts(string $provider, Carbon $now): array
    {
        $alerts = [];
        $kinds = [
            self::INSUFFICIENT_CREDIT => ['insufficient_credit'],
            self::CREDENTIALS_FAILING => ['missing_token', 'missing_endpoint'],
        ];

        foreach ($kinds as $kind => $codes) {
            $count = AiUsageEvent::query()
                ->where('provider', $provider)
                ->where('status', AiUsageRecorder::STATUS_ERROR)
                ->where('created_at', '>=', $now->copy()->subDay())
                ->where(function ($q) use ($codes): void {
                    foreach ($codes as $code) {
                        $q->orWhere('error', $code)->orWhere('error', 'like', '%: '.$code);
                    }
                })
                ->count();

            if ($count > 0) {
                $alerts[] = [
                    'provider' => $provider,
                    'kind' => $kind,
                    'period_key' => $now->format('Y-m-d'),
                    'params' => ['count' => (string) $count],
                ];
            }
        }

        return $alerts;
    }

    /** Top-ups in force today, oldest purchase first (same rule as AiBalanceService). */
    private function activeTopups(string $provider, Carbon $now)
    {
        $today = $now->toDateString();

        return AiCreditTopup::query()
            ->where('provider', $provider)
            ->orderBy('purchased_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (AiCreditTopup $t): bool => $t->purchased_at->toDateString() <= $today
                && ($t->expires_at === null || $t->expires_at->toDateString() > $today))
            ->values();
    }
}
