<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Models\User;
use Modules\Opportunities\Models\CostAssessment;
use Modules\Opportunities\Models\Opportunity;
use Tests\TestCase;

/**
 * CLA-417 Work Unit 1 — cost assessments are append-only, human-authored,
 * evidenced input. The system never estimates, defaults, or infers a cost:
 * every line either declares an amount or an explicit "not applicable" with
 * a note.
 */
class CostAssessmentTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        return User::factory()->create();
    }

    private function baseAttributes(array $lines): array
    {
        $actor = $this->actor();

        return [
            'opportunity_id' => Opportunity::factory()->create()->id,
            'lines' => $lines,
            'actor_user_id' => $actor->id,
            'actor_user_id_snapshot' => $actor->id,
            'assessed_at' => now(),
        ];
    }

    public function test_a_valid_multi_line_assessment_persists(): void
    {
        $assessment = CostAssessment::create($this->baseAttributes([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '5000.00', 'currency' => 'EUR'],
            ['category' => 'machinery', 'applicability' => 'not_applicable', 'note' => 'No specialized machinery required for this scope.'],
        ]));

        $this->assertSame(1, CostAssessment::count());
        $this->assertCount(2, $assessment->fresh()->lines);
    }

    public function test_duplicate_category_in_the_same_assessment_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'transport', 'applicability' => 'applies', 'amount' => '500.00', 'currency' => 'EUR'],
            ['category' => 'transport', 'applicability' => 'applies', 'amount' => '600.00', 'currency' => 'EUR'],
        ]));
    }

    public function test_an_unknown_category_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'catering', 'applicability' => 'applies', 'amount' => '100.00', 'currency' => 'EUR'],
        ]));
    }

    public function test_applies_without_an_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'lodging', 'applicability' => 'applies', 'currency' => 'EUR'],
        ]));
    }

    public function test_applies_without_a_currency_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'lodging', 'applicability' => 'applies', 'amount' => '200.00'],
        ]));
    }

    public function test_not_applicable_with_an_amount_present_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'financing', 'applicability' => 'not_applicable', 'amount' => '0.00', 'note' => 'No financing needed.'],
        ]));
    }

    public function test_not_applicable_without_a_note_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'per_diem', 'applicability' => 'not_applicable'],
        ]));
    }

    public function test_a_bad_currency_shape_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '100.00', 'currency' => 'eur'],
        ]));
    }

    public function test_a_negative_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CostAssessment::create($this->baseAttributes([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '-1.00', 'currency' => 'EUR'],
        ]));
    }

    public function test_an_assessment_cannot_be_mutated_afterward(): void
    {
        $assessment = CostAssessment::create($this->baseAttributes([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '100.00', 'currency' => 'EUR'],
        ]));

        $this->expectException(LogicException::class);

        $assessment->update(['rationale' => 'changed after the fact']);
    }

    public function test_an_assessment_cannot_be_deleted(): void
    {
        $assessment = CostAssessment::create($this->baseAttributes([
            ['category' => 'execution', 'applicability' => 'applies', 'amount' => '100.00', 'currency' => 'EUR'],
        ]));

        $this->expectException(LogicException::class);

        $assessment->delete();
    }
}
