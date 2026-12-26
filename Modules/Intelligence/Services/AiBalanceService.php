<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiProviderBudget;
use Modules\Intelligence\Models\AiUsageEvent;

/**
 * CLA-738: estimated money available per AI provider, in EUR. No provider
 * exposes its remaining balance, so this is hand-entered credit or budget
 * minus the spend measured in `ai_usage_events`.
 *
 * Approximations (by design):
 * - Spend is converted per day, each day at that day's EUR/USD rate, and the
 *   cents are summed. Prepaid consumption is not attributed to individual
 *   top-ups: all active top-ups form one pool, drained by the spend since the
 *   earliest active purchase.
 * - Google bills in its own currency; the USD estimate is converted, so the
 *   real invoice can differ.
 * - `available_eur` is never clamped: overspend shows as a negative number.
 * - A provider whose top-ups all expired is prepaid with 0.00 credit.
 * - An amount that needs a rate and finds none is null.
 */
class AiBalanceService
{
    public const PROVIDERS = [
        AiUsageRecorder::PROVIDER_GEMINI,
        AiUsageRecorder::PROVIDER_ANTHROPIC,
        AiUsageRecorder::PROVIDER_OPENAI,
    ];

    public function __construct(private readonly AiMoney $money) {}

    /**
     * Credit and budget are global (the provider accounts are shared); only
     * the spend is filtered by $organizationId.
     *
     * @return array<string, array{mode: string, spend_month_eur: ?string, spend_total_eur: ?string, available_eur: ?string, budget_or_credit_eur: ?string, unpriced_calls: int, incomplete: bool, next_expiry: ?string}>
     */
    public function summary(?CarbonInterface $now = null, ?int $organizationId = null): array
    {
        $now = $now === null ? Carbon::now() : Carbon::instance($now);
        $today = $now->toDateString();
        $monthStart = $now->copy()->startOfMonth()->toDateString();

        $out = [];

        foreach (self::PROVIDERS as $provider) {
            $topups = AiCreditTopup::query()->where('provider', $provider)->orderBy('purchased_at')->get();
            $budget = AiProviderBudget::query()
                ->where('provider', $provider)
                ->whereDate('effective_from', '<=', $today)
                ->orderByDesc('effective_from')
                ->first();

            $mode = $topups->isNotEmpty() ? 'prepaid' : ($budget !== null ? 'postpaid' : 'none');
            $spendMonth = $this->spendCents($provider, $monthStart, $today, $organizationId);
            $spendTotal = $this->spendCents($provider, null, $today, $organizationId);

            $credit = null;
            $available = null;
            $nextExpiry = null;
            $windowStart = null; // unpriced window: all history for `none`

            if ($mode === 'prepaid') {
                $active = $topups->filter(fn (AiCreditTopup $t): bool => $t->purchased_at->toDateString() <= $today
                    && ($t->expires_at === null || $t->expires_at->toDateString() > $today));

                $credit = 0;
                foreach ($active as $topup) {
                    $cents = $this->amountCents((string) $topup->amount, $topup->currency, $topup->purchased_at->toDateString());
                    $credit = ($credit === null || $cents === null) ? null : $credit + $cents;
                }

                $expiries = $active->whereNotNull('expires_at')->map(fn (AiCreditTopup $t): string => $t->expires_at->toDateString());
                $nextExpiry = $expiries->isEmpty() ? null : $expiries->min();

                if ($active->isEmpty()) {
                    $available = 0;
                    $windowStart = $today;
                } else {
                    $windowStart = $active->first()->purchased_at->toDateString();
                    $since = $this->spendCents($provider, $windowStart, $today, $organizationId);
                    $available = ($credit === null || $since === null) ? null : $credit - $since;
                }
            } elseif ($mode === 'postpaid') {
                $windowStart = $monthStart;
                $credit = $this->amountCents((string) $budget->monthly_amount, $budget->currency, $today);
                $available = ($credit === null || $spendMonth === null) ? null : $credit - $spendMonth;
            }

            $unpriced = $this->unpriced($provider, $windowStart, $today, $organizationId);

            $out[$provider] = [
                'mode' => $mode,
                'spend_month_eur' => self::eur($spendMonth),
                'spend_total_eur' => self::eur($spendTotal),
                'available_eur' => self::eur($available),
                'budget_or_credit_eur' => self::eur($credit),
                'unpriced_calls' => $unpriced,
                'incomplete' => $unpriced > 0,
                'next_expiry' => $nextExpiry,
            ];
        }

        return $out;
    }

    private static function eur(?int $cents): ?string
    {
        return $cents === null ? null : AiMoney::formatCents($cents);
    }

    /** A hand-entered amount in EUR cents; USD is converted at $date, EUR is not. */
    private function amountCents(string $amount, string $currency, string $date): ?int
    {
        $cents = AiMoney::centsFromDecimal($amount);

        if ($currency === 'EUR') {
            return $cents;
        }

        return $this->money->usdToEurCents($cents * 10_000, $date); // cents -> micro
    }

    /**
     * EUR cents of the spend with created_at on [$from, $to] (dates, inclusive; null $from = all).
     * Days are converted one by one, each at its own rate.
     */
    private function spendCents(string $provider, ?string $from, string $to, ?int $organizationId): ?int
    {
        $rows = $this->events($provider, $from, $to, $organizationId)
            ->selectRaw('DATE(created_at) as day, SUM(estimated_cost) as total')
            ->groupBy('day')
            ->get();

        $sum = 0;

        foreach ($rows as $row) {
            $cents = $this->money->usdToEurCents(AiMoney::microFromDecimal((string) $row->total), (string) $row->day);

            if ($cents === null) {
                return null;
            }

            $sum += $cents;
        }

        return $sum;
    }

    private function unpriced(string $provider, ?string $from, string $to, ?int $organizationId): int
    {
        return $this->events($provider, $from, $to, $organizationId)
            ->whereNull('estimated_cost')
            ->where('cache_hit', false)
            ->count();
    }

    /** @return Builder<AiUsageEvent> */
    private function events(string $provider, ?string $from, string $to, ?int $organizationId)
    {
        $query = AiUsageEvent::query()
            ->where('provider', $provider)
            ->whereDate('created_at', '<=', $to);

        if ($from !== null) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        return $query;
    }
}
