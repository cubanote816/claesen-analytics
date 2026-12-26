<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiExchangeRate;
use Modules\Intelligence\Models\AiProviderBudget;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiBalanceService;
use Tests\TestCase;

/**
 * CLA-738: estimated balance per provider = hand-entered credit or budget - measured spend, in EUR.
 * Every test uses 1 EUR = 2 USD so the arithmetic is readable.
 */
final class AiBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('ai_exchange_rates')->delete();
        AiExchangeRate::query()->create([
            'base' => 'EUR', 'quote' => 'USD', 'rate' => '2.000000', 'effective_from' => '2026-01-01', 'source' => 'test',
        ]);
    }

    private function now(): Carbon
    {
        return Carbon::parse('2026-11-27 12:00:00');
    }

    private function summary(?int $organizationId = null): array
    {
        return app(AiBalanceService::class)->summary($this->now(), $organizationId);
    }

    private function topup(string $provider, string $amount, string $currency, string $purchased, ?string $expires = null): void
    {
        AiCreditTopup::query()->create([
            'provider' => $provider, 'amount' => $amount, 'currency' => $currency,
            'purchased_at' => $purchased, 'expires_at' => $expires,
        ]);
    }

    private function spend(string $provider, ?string $usd, string $date, bool $cacheHit = false, ?int $org = null): void
    {
        $event = AiUsageEvent::query()->create([
            'provider' => $provider, 'model' => 'm', 'feature' => AiFeature::Translation,
            'status' => 'success', 'estimated_cost' => $usd, 'cache_hit' => $cacheHit, 'organization_id' => $org,
        ]);
        $event->forceFill(['created_at' => Carbon::parse($date.' 10:00:00')])->save();
    }

    public function test_all_three_providers_are_present_and_none_has_no_available(): void
    {
        $summary = $this->summary();

        $this->assertSame(['gemini', 'anthropic', 'openai'], array_keys($summary));
        $this->assertSame('none', $summary['openai']['mode']);
        $this->assertNull($summary['openai']['available_eur']);
        $this->assertNull($summary['openai']['budget_or_credit_eur']);
        $this->assertNull($summary['openai']['next_expiry']);
        $this->assertSame(0, $summary['openai']['unpriced_calls']);
        $this->assertFalse($summary['openai']['incomplete']);
    }

    public function test_prepaid_sums_usd_and_eur_topups_minus_spend_since_the_earliest(): void
    {
        $this->topup('anthropic', '100.00', 'USD', '2026-11-01', '2026-12-15'); // 50.00 EUR
        $this->topup('anthropic', '20.00', 'EUR', '2026-11-10', '2026-12-31');
        $this->spend('anthropic', '10.000000', '2026-10-30'); // before the earliest top-up
        $this->spend('anthropic', '4.000000', '2026-11-05'); // 2.00 EUR
        $this->spend('anthropic', '6.000000', '2026-11-20'); // 3.00 EUR

        $row = $this->summary()['anthropic'];

        $this->assertSame('prepaid', $row['mode']);
        $this->assertSame('70.00', $row['budget_or_credit_eur']);
        $this->assertSame('65.00', $row['available_eur']);
        $this->assertSame('5.00', $row['spend_month_eur']);
        $this->assertSame('10.00', $row['spend_total_eur']);
        $this->assertSame('2026-12-15', $row['next_expiry']);
    }

    public function test_expired_topup_is_ignored_and_next_expiry_is_the_earliest_active(): void
    {
        $this->topup('anthropic', '40.00', 'EUR', '2026-01-10', '2026-11-27'); // expires today: not active
        $this->topup('anthropic', '30.00', 'EUR', '2026-11-01', '2027-03-01');
        $this->topup('anthropic', '10.00', 'EUR', '2026-11-02', '2026-12-01');
        $this->topup('anthropic', '99.00', 'EUR', '2026-12-05', null); // not yet purchased

        $row = $this->summary()['anthropic'];

        $this->assertSame('40.00', $row['budget_or_credit_eur']);
        $this->assertSame('40.00', $row['available_eur']);
        $this->assertSame('2026-12-01', $row['next_expiry']);
    }

    public function test_overspend_gives_a_negative_available_amount(): void
    {
        $this->topup('openai', '10.00', 'EUR', '2026-11-01');
        $this->spend('openai', '30.000000', '2026-11-10'); // 15.00 EUR

        $row = $this->summary()['openai'];

        $this->assertSame('-5.00', $row['available_eur']);
        $this->assertNull($row['next_expiry']);
    }

    public function test_postpaid_uses_the_budget_effective_this_month_minus_month_spend(): void
    {
        AiProviderBudget::query()->create(['provider' => 'gemini', 'monthly_amount' => '50.00', 'currency' => 'EUR', 'effective_from' => '2026-01-01']);
        AiProviderBudget::query()->create(['provider' => 'gemini', 'monthly_amount' => '200.00', 'currency' => 'USD', 'effective_from' => '2026-10-01']); // 100.00 EUR
        AiProviderBudget::query()->create(['provider' => 'gemini', 'monthly_amount' => '999.00', 'currency' => 'EUR', 'effective_from' => '2026-12-01']);
        $this->spend('gemini', '20.000000', '2026-10-31'); // previous month
        $this->spend('gemini', '40.000000', '2026-11-03'); // 20.00 EUR

        $row = $this->summary()['gemini'];

        $this->assertSame('postpaid', $row['mode']);
        $this->assertSame('100.00', $row['budget_or_credit_eur']);
        $this->assertSame('20.00', $row['spend_month_eur']);
        $this->assertSame('30.00', $row['spend_total_eur']);
        $this->assertSame('80.00', $row['available_eur']);
    }

    public function test_unpriced_calls_exclude_cache_hits_and_flag_incomplete(): void
    {
        $this->topup('openai', '10.00', 'EUR', '2026-11-01');
        $this->spend('openai', null, '2026-11-05');
        $this->spend('openai', null, '2026-11-06');
        $this->spend('openai', null, '2026-11-06', cacheHit: true);
        $this->spend('openai', '2.000000', '2026-11-06');
        $this->spend('openai', null, '2026-10-01'); // before the window

        $row = $this->summary()['openai'];

        $this->assertSame(2, $row['unpriced_calls']);
        $this->assertTrue($row['incomplete']);
        $this->assertSame('9.00', $row['available_eur']);
    }

    public function test_organization_filter_changes_spend_but_not_credit(): void
    {
        $a = Organization::factory()->create();
        $b = Organization::factory()->create();
        $this->topup('openai', '100.00', 'EUR', '2026-11-01');
        $this->spend('openai', '10.000000', '2026-11-05', org: $a->id); // 5.00 EUR
        $this->spend('openai', '20.000000', '2026-11-06', org: $b->id); // 10.00 EUR

        $all = $this->summary()['openai'];
        $onlyA = $this->summary($a->id)['openai'];

        $this->assertSame('15.00', $all['spend_total_eur']);
        $this->assertSame('5.00', $onlyA['spend_total_eur']);
        $this->assertSame('100.00', $all['budget_or_credit_eur']);
        $this->assertSame('100.00', $onlyA['budget_or_credit_eur']);
    }
}
