<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiExchangeRate;
use Modules\Intelligence\Models\AiUsageEvent;
use Tests\TestCase;

/**
 * CLA-738: intelligence:ai-balance prints the estimated balance per provider in EUR.
 */
final class AiBalanceCommandTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = '| Provider  | Mode    | Spend this month (EUR) | Total spend (EUR) | Credit/Budget (EUR) | Available (EUR) | Unpriced calls | Next expiry |';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-27 12:00:00');
        DB::table('ai_exchange_rates')->delete();
        AiExchangeRate::query()->create([
            'base' => 'EUR', 'quote' => 'USD', 'rate' => '2.000000', 'effective_from' => '2026-01-01', 'source' => 'test',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usage(?string $usd): void
    {
        $event = AiUsageEvent::query()->create([
            'provider' => 'openai', 'model' => 'm', 'feature' => AiFeature::Translation,
            'status' => 'success', 'estimated_cost' => $usd,
        ]);
        $event->forceFill(['created_at' => Carbon::parse('2026-11-05 10:00:00')])->save();
    }

    private function topup(): void
    {
        AiCreditTopup::query()->create([
            'provider' => 'openai', 'amount' => '10.00', 'currency' => 'EUR',
            'purchased_at' => '2026-11-01', 'expires_at' => '2026-12-31',
        ]);
    }

    public function test_prints_header_and_one_exact_row(): void
    {
        $this->topup();
        $this->usage('4.000000'); // 2.00 EUR

        $this->assertSame(0, Artisan::call('intelligence:ai-balance'));
        $output = Artisan::output();

        $this->assertStringContainsString(self::HEADER, $output);
        $this->assertStringContainsString('| openai    | prepaid | 2.00                   | 2.00              | 10.00               | 8.00            | 0              | 2026-12-31  |', $output);
        $this->assertStringContainsString('| gemini    | none    | 0.00                   | 0.00              | -                   | -               | 0              | -           |', $output);
        $this->assertStringNotContainsString('*', $output);
    }

    public function test_incomplete_rows_are_starred_with_a_footnote(): void
    {
        $this->topup();
        $this->usage(null);

        $this->assertSame(0, Artisan::call('intelligence:ai-balance'));
        $output = Artisan::output();

        $this->assertStringContainsString('| openai*   | prepaid |', $output);
        $this->assertStringContainsString('* Incomplete: some calls have no estimated cost, so the spend is understated.', $output);
    }
}
