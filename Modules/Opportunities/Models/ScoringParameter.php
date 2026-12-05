<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CostCategory;
use Modules\Opportunities\Enums\ScoringParameterKey;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * Append-only, versioned scoring parameters (minimum margin, axis weights,
 * technical rubric, ...). The current value of a key is its latest row.
 * Every value is validated per key so a malformed parameter can never reach
 * the evaluator. Weights and rubric points are a declared management
 * hypothesis, not a statistically derived fact — see design.md.
 */
class ScoringParameter extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_scoring_parameters';

    protected $fillable = [
        'key',
        'value',
        'origin',
        'note',
        'actor_user_id',
        'actor_user_id_snapshot',
        'effective_from',
    ];

    protected function casts(): array
    {
        return [
            'key' => ScoringParameterKey::class,
            'value' => 'array',
            'effective_from' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $parameter): void {
            if ($parameter->origin !== 'seed' && $parameter->actor_user_id_snapshot === null) {
                throw new InvalidArgumentException(
                    'A non-seed ScoringParameter must record the acting user in actor_user_id_snapshot.'
                );
            }

            self::assertValueShape($parameter->key, $parameter->value);
        });
    }

    private static function assertValueShape(ScoringParameterKey $key, mixed $value): void
    {
        match ($key) {
            ScoringParameterKey::MinMargin => self::assertMinMargin($value),
            ScoringParameterKey::AxisWeights => self::assertAxisWeights($value),
            ScoringParameterKey::TechnicalFitRubric => self::assertNonNegativeIntMap($value, 'technical_fit_rubric'),
            ScoringParameterKey::RequiredCostCategories => self::assertRequiredCostCategories($value),
            ScoringParameterKey::MinPreparationDays => self::assertNonNegativeInteger($value, 'min_preparation_days'),
            ScoringParameterKey::MinEvidenceCoverage => self::assertUnitInterval($value, 'min_evidence_coverage'),
        };
    }

    private static function assertMinMargin(mixed $value): void
    {
        if (! is_array($value) || ! isset($value['amount'], $value['currency'])) {
            throw new InvalidArgumentException('min_margin must be {"amount": ..., "currency": ...}.');
        }

        if (! is_numeric($value['amount']) || (float) $value['amount'] < 0) {
            throw new InvalidArgumentException('min_margin.amount must be a non-negative numeric value.');
        }

        if (! is_string($value['currency']) || preg_match('/^[A-Z]{3}$/', $value['currency']) !== 1) {
            throw new InvalidArgumentException('min_margin.currency must be a 3-letter uppercase currency code.');
        }
    }

    private static function assertAxisWeights(mixed $value): void
    {
        $expectedKeys = ['technical_fit', 'economic_attractiveness', 'temporal_viability'];

        if (! is_array($value) || array_diff($expectedKeys, array_keys($value)) !== []) {
            throw new InvalidArgumentException('axis_weights must declare technical_fit, economic_attractiveness, and temporal_viability.');
        }

        $sum = 0;
        foreach ($expectedKeys as $axis) {
            if (! is_int($value[$axis]) || $value[$axis] < 0) {
                throw new InvalidArgumentException("axis_weights.{$axis} must be a non-negative integer.");
            }
            $sum += $value[$axis];
        }

        if ($sum !== 100) {
            throw new InvalidArgumentException("axis_weights must sum to exactly 100, got {$sum}.");
        }
    }

    private static function assertNonNegativeIntMap(mixed $value, string $label): void
    {
        if (! is_array($value) || $value === []) {
            throw new InvalidArgumentException("{$label} must be a non-empty map of non-negative integers.");
        }

        foreach ($value as $component => $points) {
            if (! is_int($points) || $points < 0) {
                throw new InvalidArgumentException("{$label}.{$component} must be a non-negative integer.");
            }
        }
    }

    private static function assertRequiredCostCategories(mixed $value): void
    {
        if (! is_array($value) || $value === [] || array_is_list($value) === false) {
            throw new InvalidArgumentException('required_cost_categories must be a non-empty list of cost category codes.');
        }

        if (count($value) !== count(array_unique($value))) {
            throw new InvalidArgumentException('required_cost_categories must not contain duplicate categories.');
        }

        $allowed = array_map(static fn (CostCategory $case): string => $case->value, CostCategory::cases());

        foreach ($value as $category) {
            if (! is_string($category) || ! in_array($category, $allowed, true)) {
                throw new InvalidArgumentException("required_cost_categories contains an unknown category: {$category}.");
            }
        }
    }

    private static function assertNonNegativeInteger(mixed $value, string $label): void
    {
        if (! is_int($value) || $value < 0) {
            throw new InvalidArgumentException("{$label} must be a non-negative integer.");
        }
    }

    private static function assertUnitInterval(mixed $value, string $label): void
    {
        if (! is_int($value) && ! is_float($value)) {
            throw new InvalidArgumentException("{$label} must be a number between 0 and 1.");
        }

        if ($value < 0 || $value > 1) {
            throw new InvalidArgumentException("{$label} must be between 0 and 1, got {$value}.");
        }
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
