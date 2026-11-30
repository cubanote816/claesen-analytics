<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Models\AiExchangeRate;
use Modules\Intelligence\Models\AiUsageEvent;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-741: shared setup for the "AI Usage & Costs" page tests. Fixed clock (2026-11-27 12:00),
 * 1 EUR = 2 USD, so every amount is readable.
 */
abstract class AiUsageCostsTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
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

    protected function account(string $role, bool $active = true): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);

        return $user;
    }

    protected function actAs(string $role, bool $active = true): User
    {
        $user = $this->account($role, $active);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    protected function usage(
        string $provider,
        ?string $usd,
        string $when = '2026-11-27 09:00:00',
        AiFeature $feature = AiFeature::Translation,
        string $status = 'success',
        ?int $org = null,
        bool $cacheHit = false,
        string $model = 'm-test',
    ): AiUsageEvent {
        $event = AiUsageEvent::query()->create([
            'provider' => $provider, 'model' => $model, 'feature' => $feature, 'module' => $feature->module(),
            'status' => $status, 'estimated_cost' => $usd, 'cache_hit' => $cacheHit, 'organization_id' => $org,
        ]);
        $event->forceFill(['created_at' => Carbon::parse($when)])->save();

        return $event;
    }
}
