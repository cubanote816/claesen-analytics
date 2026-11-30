<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Intelligence\Models\AiExchangeRate;
use Modules\Intelligence\Services\AiMoney;
use Tests\TestCase;

/**
 * CLA-738: USD micro-amounts to EUR cents with the dated EUR/USD rate.
 */
final class AiMoneyTest extends TestCase
{
    use RefreshDatabase;

    private function rate(string $rate, string $from): void
    {
        AiExchangeRate::query()->create([
            'base' => 'EUR', 'quote' => 'USD', 'rate' => $rate, 'effective_from' => $from, 'source' => 'test',
        ]);
    }

    private function money(): AiMoney
    {
        return new AiMoney;
    }

    public function test_migration_seeds_the_initial_ecb_rate(): void
    {
        $row = DB::table('ai_exchange_rates')->where('effective_from', '2026-11-27')->first();

        $this->assertNotNull($row);
        $this->assertSame('EUR', $row->base);
        $this->assertSame('USD', $row->quote);
        $this->assertSame('1.095700', $row->rate);
        $this->assertSame('ECB euro reference rate 2026-11-27 (dpa-AFX/BTA report)', $row->source);
    }

    public function test_usd_converts_to_exact_eur_cents(): void
    {
        // Seeded rate 1.0957: 10.957 USD = 10.00 EUR.
        $this->assertSame(1000, $this->money()->usdToEurCents(10_957_000, '2026-11-27'));
    }

    public function test_rounding_is_half_up(): void
    {
        DB::table('ai_exchange_rates')->delete();
        $this->rate('2.000000', '2026-01-01');

        $this->assertSame(2, $this->money()->usdToEurCents(30_000, '2026-11-01'), '0.015 EUR -> 0.02');
        $this->assertSame(1, $this->money()->usdToEurCents(29_000, '2026-11-01'), '0.0145 EUR -> 0.01');
        $this->assertSame(0, $this->money()->usdToEurCents(0, '2026-11-01'));
    }

    public function test_rate_is_selected_by_date(): void
    {
        DB::table('ai_exchange_rates')->delete();
        $this->rate('2.000000', '2026-01-01');
        $this->rate('4.000000', '2026-06-01');

        $this->assertSame(400, $this->money()->usdToEurCents(8_000_000, '2026-05-31'));
        $this->assertSame(200, $this->money()->usdToEurCents(8_000_000, '2026-06-01'));
    }

    public function test_earliest_rate_is_used_before_the_first_effective_date(): void
    {
        DB::table('ai_exchange_rates')->delete();
        $this->rate('2.000000', '2026-01-01');
        $this->rate('4.000000', '2026-06-01');

        $this->assertSame(400, $this->money()->usdToEurCents(8_000_000, '2025-12-31'));
    }

    public function test_no_rate_gives_null(): void
    {
        DB::table('ai_exchange_rates')->delete();

        $this->assertNull($this->money()->usdToEurCents(8_000_000, '2026-11-01'));
    }

    public function test_eur_is_formatted_with_two_decimals(): void
    {
        $this->assertSame('0.05', AiMoney::formatCents(5));
        $this->assertSame('1234.50', AiMoney::formatCents(123_450));
        $this->assertSame('-5.00', AiMoney::formatCents(-500));
    }
}
