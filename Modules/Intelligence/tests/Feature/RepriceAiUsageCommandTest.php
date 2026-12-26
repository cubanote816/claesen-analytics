<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiUsageEvent;
use Tests\TestCase;

/**
 * CLA-730: intelligence:ai-usage-reprice fills or recomputes estimated_cost.
 */
final class RepriceAiUsageCommandTest extends TestCase
{
    use RefreshDatabase;

    private function row(string $model, ?string $cost, string $createdAt): AiUsageEvent
    {
        $event = AiUsageEvent::query()->create([
            'provider' => 'gemini',
            'model' => $model,
            'feature' => AiFeature::Translation,
            'module' => 'intelligence',
            'input_tokens' => 1_000_000,
            'output_tokens' => 0,
            'status' => 'success',
            'estimated_cost' => $cost,
        ]);
        $event->forceFill(['created_at' => Carbon::parse($createdAt)])->save();

        return $event->refresh();
    }

    public function test_by_default_only_rows_without_a_cost_are_filled(): void
    {
        $empty = $this->row('gemini-2.5-flash', null, '2026-11-01');
        $fixed = $this->row('gemini-2.5-flash', '9.000000', '2026-11-01');
        $noPrice = $this->row('no-such-model', null, '2026-11-01');

        $this->artisan('intelligence:ai-usage-reprice')
            ->expectsOutput('1 rows priced, 1 rows without a price')
            ->assertExitCode(0);

        $this->assertSame('0.300000', $empty->refresh()->estimated_cost);
        $this->assertSame('9.000000', $fixed->refresh()->estimated_cost);
        $this->assertNull($noPrice->refresh()->estimated_cost);
    }

    public function test_all_recomputes_every_row(): void
    {
        $fixed = $this->row('gemini-2.5-flash', '9.000000', '2026-11-01');

        $this->artisan('intelligence:ai-usage-reprice', ['--all' => true])
            ->expectsOutput('1 rows priced, 0 rows without a price')
            ->assertExitCode(0);

        $this->assertSame('0.300000', $fixed->refresh()->estimated_cost);
    }

    public function test_prices_are_looked_up_at_each_rows_created_at(): void
    {
        $promo = $this->row('gemini-3.6-flash', null, '2026-12-01');
        $standard = $this->row('gemini-3.6-flash', null, '2027-02-01');

        $this->artisan('intelligence:ai-usage-reprice')->assertExitCode(0);

        $this->assertSame('0.825000', $promo->refresh()->estimated_cost);
        $this->assertSame('1.650000', $standard->refresh()->estimated_cost);
    }

    public function test_from_limits_the_rows_by_created_at(): void
    {
        $old = $this->row('gemini-2.5-flash', null, '2026-10-01');
        $new = $this->row('gemini-2.5-flash', null, '2026-11-10');

        $this->artisan('intelligence:ai-usage-reprice', ['--from' => '2026-11-01'])
            ->expectsOutput('1 rows priced, 0 rows without a price')
            ->assertExitCode(0);

        $this->assertNull($old->refresh()->estimated_cost);
        $this->assertSame('0.300000', $new->refresh()->estimated_cost);
    }
}
