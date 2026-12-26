<?php

declare(strict_types=1);

namespace Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Modules\Core\Models\User;
use Modules\Opportunities\Enums\CostCategory;
use Modules\Opportunities\Models\Concerns\GuardsAppendOnlyRecords;

/**
 * Append-only, human-authored cost evidence for one opportunity. The system
 * never estimates, defaults, or infers a cost: every line either declares an
 * amount with evidence or an explicit "not applicable" with a note — never a
 * silent zero.
 */
class CostAssessment extends Model
{
    use GuardsAppendOnlyRecords;

    public const UPDATED_AT = null;

    protected $table = 'opportunities_cost_assessments';

    protected $fillable = [
        'opportunity_id',
        'lines',
        'rationale',
        'evidence_locator',
        'actor_user_id',
        'actor_user_id_snapshot',
        'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'assessed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $assessment): void {
            self::assertLines($assessment->lines);
        });
    }

    private static function assertLines(mixed $lines): void
    {
        if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
            throw new InvalidArgumentException('A CostAssessment must declare at least one line.');
        }

        $allowedCategories = array_map(static fn (CostCategory $case): string => $case->value, CostCategory::cases());
        $seenCategories = [];

        foreach ($lines as $line) {
            if (! is_array($line) || ! isset($line['category'], $line['applicability'])) {
                throw new InvalidArgumentException('Every cost line must declare category and applicability.');
            }

            $category = $line['category'];

            if (! is_string($category) || ! in_array($category, $allowedCategories, true)) {
                throw new InvalidArgumentException("Unknown cost category: {$category}.");
            }

            if (in_array($category, $seenCategories, true)) {
                throw new InvalidArgumentException("Duplicate cost category in the same assessment: {$category}.");
            }
            $seenCategories[] = $category;

            self::assertLineShape($line);
        }
    }

    private static function assertLineShape(array $line): void
    {
        $applicability = $line['applicability'];

        if ($applicability === 'applies') {
            if (! isset($line['amount']) || ! is_numeric($line['amount']) || (float) $line['amount'] < 0) {
                throw new InvalidArgumentException("Cost line for {$line['category']} must declare a non-negative amount.");
            }

            if (! isset($line['currency']) || ! is_string($line['currency']) || preg_match('/^[A-Z]{3}$/', $line['currency']) !== 1) {
                throw new InvalidArgumentException("Cost line for {$line['category']} must declare a 3-letter uppercase currency.");
            }

            return;
        }

        if ($applicability === 'not_applicable') {
            if (isset($line['amount']) || isset($line['currency'])) {
                throw new InvalidArgumentException("A not_applicable cost line for {$line['category']} must not declare an amount or currency.");
            }

            if (! isset($line['note']) || ! is_string($line['note']) || trim($line['note']) === '') {
                throw new InvalidArgumentException("A not_applicable cost line for {$line['category']} must explain why in note.");
            }

            return;
        }

        throw new InvalidArgumentException("Cost line applicability must be 'applies' or 'not_applicable', got '{$applicability}'.");
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
