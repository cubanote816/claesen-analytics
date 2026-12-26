<?php

declare(strict_types=1);

namespace Modules\Intelligence\Services;

use Modules\Intelligence\Models\AiExchangeRate;

/**
 * CLA-738: USD to EUR with the dated EUR/USD rate, in integers (no floats, no bcmath).
 *
 * Amounts are micro-USD (6 decimals, as `ai_usage_events.estimated_cost`) and
 * EUR cents. With rate R (1 EUR = R USD, stored with 6 decimals as `r` micro),
 * EUR cents = microUsd x 100 / r, rounded half up. The rate is the latest with
 * `effective_from` <= the date; before the first one, the earliest rate; with
 * no rate at all, null.
 */
class AiMoney
{
    /** @var array<int, array{0: string, 1: int}>|null [effective_from, rate micro], ascending */
    private ?array $rates = null;

    /**
     * @return int|null EUR cents, or null when there is no rate.
     */
    public function usdToEurCents(int $microUsd, string $date): ?int
    {
        if ($microUsd === 0) {
            return 0;
        }

        $rate = $this->rateAt($date);

        if ($rate === null) {
            return null;
        }

        return intdiv(2 * $microUsd * 100 + $rate, 2 * $rate);
    }

    /** Rate in micro (1.0957 -> 1095700) effective at $date (Y-m-d). */
    public function rateAt(string $date): ?int
    {
        $this->rates ??= AiExchangeRate::query()
            ->where('base', 'EUR')
            ->where('quote', 'USD')
            ->orderBy('effective_from')
            ->get()
            ->map(fn (AiExchangeRate $r): array => [$r->effective_from->toDateString(), self::microFromDecimal((string) $r->rate)])
            ->all();

        if ($this->rates === []) {
            return null;
        }

        $found = $this->rates[0][1]; // earliest as fallback

        foreach ($this->rates as [$from, $micro]) {
            if ($from <= $date) {
                $found = $micro;
            }
        }

        return $found;
    }

    /** "12.345600" -> 12345600; "2.5" -> 2500000. */
    public static function microFromDecimal(string $decimal): int
    {
        [$whole, $frac] = array_pad(explode('.', $decimal, 2), 2, '');

        return (int) $whole * 1_000_000 + (int) str_pad(substr($frac, 0, 6), 6, '0');
    }

    /** "20.50" -> 2050 EUR/USD cents. */
    public static function centsFromDecimal(string $decimal): int
    {
        [$whole, $frac] = array_pad(explode('.', $decimal, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($frac, 0, 2), 2, '0');
    }

    public static function formatCents(int $cents): string
    {
        $abs = abs($cents);

        return ($cents < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
