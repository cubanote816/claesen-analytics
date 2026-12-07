<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Models\User;
use Modules\Opportunities\Database\Seeders\OpportunityScoringParameterSeeder;
use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\ScoringParameter;
use Modules\Opportunities\Scoring\ScoringParameters;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 1 — scoring parameters are append-only, versioned, and
 * audited. Values are validated per key. Seeding is idempotent and never
 * registered anywhere automatic.
 */
class ScoringParameterTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_the_module_seeds_nothing(): void
    {
        $this->assertSame(0, ScoringParameter::count());
    }

    public function test_seeding_populates_all_six_keys_with_seed_origin(): void
    {
        (new OpportunityScoringParameterSeeder)->run();

        foreach (ScoringParameterKey::cases() as $key) {
            $row = ScoringParameter::where('key', $key)->first();

            $this->assertNotNull($row, "Missing seeded key: {$key->value}");
            $this->assertSame('seed', $row->origin);
            $this->assertNull($row->actor_user_id_snapshot);
        }
    }

    public function test_seeding_is_idempotent(): void
    {
        (new OpportunityScoringParameterSeeder)->run();
        $firstCount = ScoringParameter::count();

        (new OpportunityScoringParameterSeeder)->run();
        $secondCount = ScoringParameter::count();

        $this->assertSame($firstCount, $secondCount);
        $this->assertSame(6, $secondCount);
    }

    public function test_seeding_gives_the_temporal_axis_no_weight(): void
    {
        // CLA-747: the deadline is a tie-break and a flag, not a score penalty.
        (new OpportunityScoringParameterSeeder)->run();

        // assertEquals, not assertSame: MySQL JSON reorders object keys.
        $this->assertEquals(
            ['technical_fit' => 60, 'economic_attractiveness' => 40, 'temporal_viability' => 0],
            (new ScoringParameters)->current(ScoringParameterKey::AxisWeights)->value,
        );
    }

    public function test_the_weights_migration_appends_the_new_row_to_a_seeded_environment_once(): void
    {
        ScoringParameter::create([
            'key' => ScoringParameterKey::AxisWeights,
            'value' => ['technical_fit' => 50, 'economic_attractiveness' => 30, 'temporal_viability' => 20],
            'origin' => 'seed',
            'effective_from' => now()->subDay(),
        ]);

        $migration = require $this->weightsMigrationPath();
        $migration->up();
        $migration->up();

        $rows = ScoringParameter::where('key', ScoringParameterKey::AxisWeights)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals(['technical_fit' => 50, 'economic_attractiveness' => 30, 'temporal_viability' => 20], $rows[0]->value);
        $this->assertEquals(
            ['technical_fit' => 60, 'economic_attractiveness' => 40, 'temporal_viability' => 0],
            (new ScoringParameters)->current(ScoringParameterKey::AxisWeights)->value,
        );
    }

    public function test_the_weights_migration_seeds_nothing_in_an_unseeded_environment(): void
    {
        $migration = require $this->weightsMigrationPath();
        $migration->up();

        $this->assertSame(0, ScoringParameter::count());
    }

    private function weightsMigrationPath(): string
    {
        $matches = glob(base_path('Modules/Opportunities/database/migrations/*_append_axis_weights_without_temporal.php'));
        $this->assertCount(1, $matches, 'Expected exactly one weights migration.');

        return $matches[0];
    }

    public function test_axis_weights_not_summing_to_100_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeParameter(ScoringParameterKey::AxisWeights, [
            'technical_fit' => 50,
            'economic_attractiveness' => 30,
            'temporal_viability' => 30,
        ]);
    }

    public function test_negative_min_margin_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeParameter(ScoringParameterKey::MinMargin, [
            'amount' => '-1.00',
            'currency' => 'EUR',
        ]);
    }

    public function test_min_margin_with_bad_currency_shape_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeParameter(ScoringParameterKey::MinMargin, [
            'amount' => '10000.00',
            'currency' => 'eur',
        ]);
    }

    public function test_required_cost_categories_with_an_unknown_category_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeParameter(ScoringParameterKey::RequiredCostCategories, [
            'execution', 'not_a_real_category',
        ]);
    }

    public function test_min_evidence_coverage_outside_zero_one_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeParameter(ScoringParameterKey::MinEvidenceCoverage, 1.5);
    }

    public function test_min_preparation_days_must_be_a_non_negative_integer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeParameter(ScoringParameterKey::MinPreparationDays, -3);
    }

    public function test_a_backoffice_row_without_an_actor_snapshot_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ScoringParameter::create([
            'key' => ScoringParameterKey::MinPreparationDays,
            'value' => 21,
            'origin' => 'backoffice',
            'effective_from' => now(),
        ]);
    }

    public function test_a_backoffice_row_with_an_actor_snapshot_is_accepted(): void
    {
        $user = User::factory()->create();

        $row = ScoringParameter::create([
            'key' => ScoringParameterKey::MinPreparationDays,
            'value' => 21,
            'origin' => 'backoffice',
            'actor_user_id' => $user->id,
            'actor_user_id_snapshot' => $user->id,
            'effective_from' => now(),
        ]);

        $this->assertSame(21, $row->fresh()->value);
    }

    public function test_current_returns_the_latest_row_for_a_key(): void
    {
        (new OpportunityScoringParameterSeeder)->run();
        $user = User::factory()->create();

        $newer = ScoringParameter::create([
            'key' => ScoringParameterKey::MinPreparationDays,
            'value' => 30,
            'origin' => 'backoffice',
            'actor_user_id' => $user->id,
            'actor_user_id_snapshot' => $user->id,
            'effective_from' => now()->addMinute(),
        ]);

        $current = (new ScoringParameters)->current(ScoringParameterKey::MinPreparationDays);

        $this->assertSame($newer->id, $current->id);
        $this->assertSame(30, $current->value);
    }

    public function test_snapshot_returns_one_row_id_per_key(): void
    {
        (new OpportunityScoringParameterSeeder)->run();

        $snapshot = (new ScoringParameters)->snapshot();

        $this->assertCount(6, $snapshot);
        foreach (ScoringParameterKey::cases() as $key) {
            $this->assertArrayHasKey($key->value, $snapshot);
        }
    }

    public function test_a_seeded_row_cannot_be_mutated_afterward(): void
    {
        (new OpportunityScoringParameterSeeder)->run();
        $row = ScoringParameter::where('key', ScoringParameterKey::MinMargin)->first();

        $this->expectException(LogicException::class);

        $row->update(['note' => 'changed after the fact']);
    }

    public function test_a_seeded_row_cannot_be_deleted(): void
    {
        (new OpportunityScoringParameterSeeder)->run();
        $row = ScoringParameter::where('key', ScoringParameterKey::MinMargin)->first();

        $this->expectException(LogicException::class);

        $row->delete();
    }

    private function makeParameter(ScoringParameterKey $key, mixed $value): ScoringParameter
    {
        return ScoringParameter::create([
            'key' => $key,
            'value' => $value,
            'origin' => 'seed',
            'effective_from' => now(),
        ]);
    }
}
