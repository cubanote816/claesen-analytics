<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Organization;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;

/**
 * CLA-741: read-only aggregations behind the "AI Usage & Costs" page, so the page stays thin.
 *
 * Every amount is EUR, in integers (AiMoney): a day's USD cost is converted at that day's rate and
 * the cents are summed, the same rule AiBalanceService uses. A day that needs a rate and finds
 * none makes the amount null (shown as a dash). Credit and budget are global (the provider
 * accounts are shared); only usage is filtered by organization.
 */
class AiUsageReportService
{
    /** Days in the feature inventory and the daily spend (today included). */
    public const WINDOW_DAYS = 30;

    public function __construct(
        private readonly AiBalanceService $balance,
        private readonly AiMoney $money,
    ) {}

    /** @return array<int, string> organization id => name */
    public function organizations(): array
    {
        return Organization::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * One card per provider: the F3 balance summary plus what is configured and what was seen.
     * Never returns a key, a URL or a path: only booleans and model ids.
     *
     * @return array<string, array<string, mixed>>
     */
    public function providerCards(?CarbonInterface $now = null, ?int $organizationId = null): array
    {
        $now = $now === null ? Carbon::now() : Carbon::instance($now);
        $cards = [];

        foreach ($this->balance->summary($now, $organizationId) as $provider => $summary) {
            $cards[$provider] = $summary + [
                'provider' => $provider,
                'budget_used_percent' => $this->budgetUsedPercent($summary),
                'latest_model' => AiUsageEvent::query()->where('provider', $provider)->whereNotNull('model')->orderByDesc('id')->value('model'),
                'configured_models' => $this->configuredModels($provider),
                'credentials_configured' => $this->credentialsConfigured($provider),
            ];
        }

        return $cards;
    }

    /**
     * One row per AiFeature with its last-30-days numbers, biggest spender first. Every feature is
     * listed (0 calls included) except `unattributed`, which only appears when it has calls.
     *
     * @return list<array{feature: AiFeature, module: string, providers: list<string>, models: list<string>, calls: int, errors: int, error_rate: string, cache_hits: int, spend_cents: ?int, spend_eur: ?string}>
     */
    public function featureInventory(?CarbonInterface $now = null, ?int $organizationId = null): array
    {
        [$from, $to] = $this->window($now);

        $counts = $this->events($from, $to, $organizationId)
            ->selectRaw("feature, provider, model, COUNT(*) as calls, SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as errors, SUM(CASE WHEN cache_hit = 1 THEN 1 ELSE 0 END) as cache_hits")
            ->groupBy('feature', 'provider', 'model')
            ->get();

        $spend = $this->spendByKey('feature', $from, $to, $organizationId);
        $rows = [];

        foreach (AiFeature::cases() as $feature) {
            $mine = $counts->where('feature', $feature->value);
            $calls = (int) $mine->sum('calls');

            if ($calls === 0 && $feature === AiFeature::Unattributed) {
                continue;
            }

            $errors = (int) $mine->sum('errors');
            $cents = $spend[$feature->value] ?? 0;

            $rows[] = [
                'feature' => $feature,
                'module' => $feature->module(),
                'providers' => $mine->pluck('provider')->unique()->sort()->values()->all(),
                'models' => $mine->pluck('model')->filter()->unique()->sort()->values()->all(),
                'calls' => $calls,
                'errors' => $errors,
                'error_rate' => self::tenths($errors, $calls),
                'cache_hits' => (int) $mine->sum('cache_hits'),
                'spend_cents' => $cents,
                'spend_eur' => $cents === null ? null : AiMoney::formatCents($cents),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$b['spend_cents'] ?? 0, $b['calls'], $a['feature']->value]
            <=> [$a['spend_cents'] ?? 0, $a['calls'], $b['feature']->value]);

        return $rows;
    }

    /**
     * Spend per day for the last 30 days (newest first) and per provider, EUR.
     *
     * @return list<array{date: string, providers: array<string, ?string>, total: ?string}>
     */
    public function dailySpend(?CarbonInterface $now = null, ?int $organizationId = null): array
    {
        $now = $now === null ? Carbon::now() : Carbon::instance($now);
        [$from, $to] = $this->window($now);

        $grid = [];
        $rows = $this->events($from, $to, $organizationId)
            ->selectRaw('provider, DATE(created_at) as day, SUM(estimated_cost) as total')
            ->groupBy('provider', 'day')
            ->get();

        foreach ($rows as $row) {
            $cents = $this->money->usdToEurCents(AiMoney::microFromDecimal((string) $row->total), (string) $row->day);
            $grid[(string) $row->day][$row->provider] = $cents;
        }

        $days = [];

        for ($i = 0; $i < self::WINDOW_DAYS; $i++) {
            $date = $now->copy()->subDays($i)->toDateString();
            $providers = [];
            $total = 0;

            foreach (AiBalanceService::PROVIDERS as $provider) {
                $has = array_key_exists($provider, $grid[$date] ?? []);
                $cents = $has ? $grid[$date][$provider] : 0;
                $providers[$provider] = $cents === null ? null : AiMoney::formatCents($cents);
                $total = ($total === null || $cents === null) ? null : $total + $cents;
            }

            $days[] = ['date' => $date, 'providers' => $providers, 'total' => $total === null ? null : AiMoney::formatCents($total)];
        }

        return $days;
    }

    /** "12.500000" USD at $at -> "6.25" EUR; null when there is no cost or no rate. */
    public function eurFromUsd(?string $usd, CarbonInterface $at): ?string
    {
        if ($usd === null) {
            return null;
        }

        $cents = $this->money->usdToEurCents(AiMoney::microFromDecimal($usd), $at->toDateString());

        return $cents === null ? null : AiMoney::formatCents($cents);
    }

    /** A hand-entered amount (top-up, budget) in EUR; USD is converted at $at. Null when there is no rate. */
    public function eurFromAmount(string $amount, string $currency, CarbonInterface $at): ?string
    {
        $cents = AiMoney::centsFromDecimal($amount);

        if ($currency !== 'EUR') {
            $cents = $this->money->usdToEurCents($cents * 10_000, $at->toDateString());
        }

        return $cents === null ? null : AiMoney::formatCents($cents);
    }

    /**
     * The `error` column as a safe, translated label. Stored text is never echoed: only a recognized
     * reason code (bare, or after the "<ClassName>: " prefix AiUsageRecorder::describe() writes) maps
     * to a fixed label. The class name is not shown. Anything else (older rows may hold raw
     * exception text) is hidden.
     */
    public static function errorLabel(?string $error): ?string
    {
        if ($error === null || $error === '') {
            return null;
        }

        $reason = '(http_\d{3}|transport|no_answer_text|no_image_data|missing_endpoint|missing_token|insufficient_credit)';

        if (preg_match('/^(?:[A-Z][A-Za-z0-9]*(?:Exception|Error): )?'.$reason.'$/', $error, $m) === 1) {
            return self::reasonLabel($m[1]);
        }

        return __('intelligence::ai_usage.error_codes.hidden');
    }

    private static function reasonLabel(string $code): string
    {
        return str_starts_with($code, 'http_')
            ? __('intelligence::ai_usage.error_codes.http', ['status' => substr($code, 5)])
            : __('intelligence::ai_usage.error_codes.'.$code);
    }

    /**
     * A catalog price per 1M tokens (USD, up to 6 decimals) in EUR at the rate effective on $at,
     * four decimals ("0.7500"); null when there is no rate.
     */
    public function eurPerMtok(string $usd, CarbonInterface $at): ?string
    {
        $rate = $this->money->rateAt($at->toDateString());

        if ($rate === null) {
            return null;
        }

        $tenThousandths = intdiv(2 * AiMoney::microFromDecimal($usd) * 10_000 + $rate, 2 * $rate);

        return intdiv($tenThousandths, 10_000).'.'.str_pad((string) ($tenThousandths % 10_000), 4, '0', STR_PAD_LEFT);
    }

    /** "1234.5" -> "€ 1,234.50" (nl: "€ 1.234,50"); null -> a dash; negatives lead with the minus. */
    public static function formatEur(?string $eur, string $locale = 'en', int $decimals = 2): string
    {
        if ($eur === null) {
            return '—';
        }

        $negative = str_starts_with($eur, '-');
        [$whole, $frac] = array_pad(explode('.', ltrim($eur, '-'), 2), 2, '');
        [$thousands, $decimal] = $locale === 'nl' ? ['.', ','] : [',', '.'];

        return ($negative ? '-' : '').'€ '.number_format((int) $whole, 0, '', $thousands).$decimal.str_pad(substr($frac, 0, $decimals), $decimals, '0');
    }

    public static function formatPercent(string $percent, string $locale = 'en'): string
    {
        return ($locale === 'nl' ? str_replace('.', ',', $percent) : $percent).' %';
    }

    /** @return array{0: string, 1: string} first and last date of the window */
    private function window(?CarbonInterface $now): array
    {
        $now = $now === null ? Carbon::now() : Carbon::instance($now);

        return [$now->copy()->subDays(self::WINDOW_DAYS - 1)->toDateString(), $now->toDateString()];
    }

    /** @return Builder<AiUsageEvent> */
    private function events(string $from, string $to, ?int $organizationId)
    {
        $query = AiUsageEvent::query()->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to);

        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        }

        return $query;
    }

    /** @return array<string, ?int> EUR cents per value of $column, each day converted at its own rate */
    private function spendByKey(string $column, string $from, string $to, ?int $organizationId): array
    {
        $rows = $this->events($from, $to, $organizationId)
            ->selectRaw("{$column} as k, DATE(created_at) as day, SUM(estimated_cost) as total")
            ->groupBy('k', 'day')
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $key = (string) $row->k;
            $cents = $this->money->usdToEurCents(AiMoney::microFromDecimal((string) $row->total), (string) $row->day);
            $out[$key] = (array_key_exists($key, $out) && $out[$key] === null) || $cents === null ? null : ($out[$key] ?? 0) + $cents;
        }

        return $out;
    }

    /** Postpaid only: month spend as a share of the monthly budget, one decimal ("8.0"). */
    private function budgetUsedPercent(array $summary): ?string
    {
        if ($summary['mode'] !== 'postpaid' || $summary['spend_month_eur'] === null || $summary['budget_or_credit_eur'] === null) {
            return null;
        }

        $budget = AiMoney::centsFromDecimal($summary['budget_or_credit_eur']);

        return $budget <= 0 ? null : self::tenths(AiMoney::centsFromDecimal($summary['spend_month_eur']), $budget);
    }

    /** $part / $whole as a percentage with one decimal, rounded half up; 0 of 0 is "0.0". */
    private static function tenths(int $part, int $whole): string
    {
        if ($whole <= 0) {
            return '0.0';
        }

        $tenths = intdiv(2 * $part * 1000 + $whole, 2 * $whole);

        return intdiv($tenths, 10).'.'.($tenths % 10);
    }

    /** @return list<string> plain model ids from config; for Gemini only the segment of the URL */
    private function configuredModels(string $provider): array
    {
        $models = match ($provider) {
            'gemini' => [preg_match('#models/([^/:?]+):#', (string) config('services.gemini.url'), $m) === 1 ? $m[1] : null],
            'anthropic' => [config('services.anthropic.vision_model')],
            'openai' => [config('services.openai.image_model'), config('services.openai.name_model')],
            default => [],
        };

        return array_values(array_unique(array_filter($models, fn ($m): bool => is_string($m) && $m !== '')));
    }

    private function credentialsConfigured(string $provider): bool
    {
        if ($provider === 'gemini') {
            $path = (string) config('services.gemini.service_account_path');

            return (string) config('services.gemini.url') !== '' && $path !== '' && is_file($path);
        }

        return (string) config("services.{$provider}.key") !== '';
    }
}
