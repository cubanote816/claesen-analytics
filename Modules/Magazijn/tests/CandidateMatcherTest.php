<?php

namespace Modules\Magazijn\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Services\CandidateMatcher;
use Modules\Magazijn\Services\ProductMirror;
use Tests\TestCase;

/** MAG-11 S4: suggestions from the mirror and from the pending candidates. */
class CandidateMatcherTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        FakeCafca::use();
        $this->user = User::factory()->create(['is_active' => true, 'organization_id' => BertelsAccess::organization()->id]);
        app(ProductMirror::class)->sync();
    }

    private function candidate(array $attributes = []): Candidate
    {
        return Candidate::create($attributes + ['description' => 'Iets', 'status' => 'pending', 'reported_by' => $this->user->id, 'source' => 'app']);
    }

    private function suggest(array $args = [], ?int $except = null): array
    {
        return app(CandidateMatcher::class)->suggest($args['barcode'] ?? null, $args['description'] ?? null, $args['reference'] ?? null, $args['supplier_reference'] ?? null, $except);
    }

    public function test_the_mirror_keeps_the_supplier_reference_of_cafca(): void
    {
        $this->assertSame('LT-400W-S', Product::firstWhere('reference', 'ARM-LED-400')->supplier_reference);
        $this->assertNull(Product::firstWhere('reference', 'MOF-GIET-16')->supplier_reference);
    }

    public function test_it_finds_a_product_by_ean_and_by_its_upc_variant(): void
    {
        $found = $this->suggest(['barcode' => '2900000001015']);
        $this->assertCount(1, $found);
        $this->assertSame('product', $found[0]['type']);
        $this->assertSame(Product::firstWhere('reference', 'ARM-LED-400')->id, $found[0]['id']);
        $this->assertSame('ean', $found[0]['reason']);

        Product::firstWhere('reference', 'MOF-GIET-16')->update(['barcode' => '0123456789012']);
        $this->assertSame('ean', $this->suggest(['barcode' => '123456789012'])[0]['reason']);
    }

    public function test_it_finds_a_product_by_normalised_reference_and_by_supplier_reference(): void
    {
        $byReference = $this->suggest(['reference' => 'arm led 400']);
        $this->assertSame('reference', $byReference[0]['reason']);
        $this->assertSame('ARM-LED-400', Product::find($byReference[0]['id'])->reference);

        $bySupplier = $this->suggest(['supplier_reference' => 'lt 400w s']);
        $this->assertSame('supplier_reference', $bySupplier[0]['reason']);
        $this->assertSame('ARM-LED-400', Product::find($bySupplier[0]['id'])->reference);
    }

    public function test_it_finds_products_by_a_similar_name_but_not_other_measures(): void
    {
        $found = $this->suggest(['description' => 'Grondkabel EXVB 4x16 mm']);
        $this->assertSame('name', $found[0]['reason']);
        $this->assertSame('weak', $found[0]['strength']);
        $this->assertSame('KAB-EXVB-4X16', Product::find($found[0]['id'])->reference);

        $this->assertSame([], $this->suggest(['description' => 'Grondkabel EXVB 4x10 mm']));
    }

    public function test_it_ignores_inactive_products(): void
    {
        $this->assertSame([], $this->suggest(['barcode' => '111']));
    }

    public function test_it_suggests_pending_candidates_only(): void
    {
        $pending = $this->candidate(['barcode' => '5400000000099', 'description' => 'Nieuw ding']);
        $this->candidate(['barcode' => '5400000000099', 'status' => 'rejected', 'reason' => 'x']);
        $this->candidate(['barcode' => '5400000000099', 'status' => 'existing']);

        $found = $this->suggest(['barcode' => '5400000000099']);

        $this->assertCount(1, $found);
        $this->assertSame('candidate', $found[0]['type']);
        $this->assertSame($pending->id, $found[0]['id']);
        $this->assertSame('ean', $found[0]['reason']);
        $this->assertSame([], $this->suggest(['barcode' => '5400000000099'], $pending->id));
    }

    public function test_a_candidate_matches_by_its_supplier_reference_and_name(): void
    {
        $candidate = $this->candidate(['description' => 'Spot buiten 20W zwart', 'supplier_reference' => 'SP-20-B']);

        $this->assertSame('supplier_reference', $this->suggest(['supplier_reference' => 'sp 20 b'])[0]['reason']);
        $this->assertSame($candidate->id, $this->suggest(['description' => 'Spot buiten 20W zwart'])[0]['id']);
    }

    public function test_strong_matches_come_before_weak_ones_and_a_thing_is_listed_once(): void
    {
        // The product matches by EAN and by name: one entry, the strongest reason
        $found = $this->suggest(['barcode' => '2900000001015', 'description' => 'Led-armatuur sportveld 400 W']);

        $this->assertCount(1, $found);
        $this->assertSame('ean', $found[0]['reason']);

        $this->candidate(['description' => 'Led armatuur sportveld 400W']);
        $found = $this->suggest(['barcode' => '2900000001015', 'description' => 'Led-armatuur sportveld 400 W']);
        $this->assertSame(['product', 'candidate'], array_column($found, 'type'));
        $this->assertGreaterThan($found[1]['confidence'], $found[0]['confidence']);
    }

    public function test_refresh_stores_the_best_suggestion_on_the_candidate(): void
    {
        $candidate = $this->candidate(['barcode' => '2900000001015', 'description' => 'Led armatuur']);

        app(CandidateMatcher::class)->refresh($candidate);

        $candidate->refresh();
        $this->assertSame('product', $candidate->suggestion_type);
        $this->assertSame('ean', $candidate->suggestion_reason);
        $this->assertGreaterThanOrEqual(0.95, (float) $candidate->suggestion_confidence);
        $this->assertNotNull($candidate->suggestions_at);

        $candidate->update(['barcode' => '5400000000123', 'description' => 'Heel iets anders']);
        app(CandidateMatcher::class)->refresh($candidate);
        $this->assertNull($candidate->fresh()->suggestion_type);
        $this->assertNull($candidate->fresh()->suggestion_confidence);
    }
}
