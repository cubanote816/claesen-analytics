<?php

namespace Modules\Magazijn\Tests;

use Modules\Magazijn\Services\CandidateMatcher;
use Tests\TestCase;

/**
 * MAG-11 S4/S7: the pure comparison of one reported article with one existing article.
 * The cases come from the evidence in S7 (CAFCA Bertels, 5280 active articles).
 */
class CandidateMatcherScoringTest extends TestCase
{
    /** @return array<string, mixed>|null */
    private function compare(array $query, array $subject): ?array
    {
        return CandidateMatcher::compare(
            $query + ['barcode' => null, 'description' => null, 'reference' => null, 'supplier_reference' => null],
            $subject + ['barcode' => null, 'name' => '', 'reference' => null, 'supplier_reference' => null],
        );
    }

    public function test_an_exact_ean_is_a_strong_match(): void
    {
        $hit = $this->compare(['barcode' => '2900000001015'], ['barcode' => '2900000001015', 'name' => 'Iets anders']);

        $this->assertSame('ean', $hit['reason']);
        $this->assertSame('strong', $hit['strength']);
        $this->assertGreaterThanOrEqual(0.95, $hit['confidence']);
    }

    public function test_upc_a_and_ean_13_are_the_same_code_in_both_directions(): void
    {
        $this->assertSame('ean', $this->compare(['barcode' => '123456789012'], ['barcode' => '0123456789012'])['reason']);
        $this->assertSame('ean', $this->compare(['barcode' => '0123456789012'], ['barcode' => '123456789012'])['reason']);
        $this->assertSame('ean', $this->compare(['barcode' => " 2900000001015\r\n"], ['barcode' => '2900000001015'])['reason']);
        $this->assertNull($this->compare(['barcode' => '2900000001015'], ['barcode' => '2900000001022']));
    }

    public function test_the_reference_is_normalised_before_comparing(): void
    {
        foreach ([['ARM-LED-400   ', 'arm led 400'], ['ARM-LED-400', 'ARM.LED.400'], ['aard', 'AARD']] as [$query, $subject]) {
            $hit = $this->compare(['reference' => $query], ['reference' => $subject, 'name' => 'Iets']);
            $this->assertSame('reference', $hit['reason'], "$query vs $subject");
            $this->assertSame('strong', $hit['strength']);
        }

        $this->assertNull($this->compare(['reference' => 'ARM-LED-400'], ['reference' => 'ARM-LED-401', 'name' => 'Iets']));
    }

    public function test_the_supplier_reference_matches_the_supplier_reference_of_the_other_article(): void
    {
        $hit = $this->compare(['supplier_reference' => 'LT 400W-S'], ['supplier_reference' => 'lt-400w-s', 'name' => 'Iets']);

        $this->assertSame('supplier_reference', $hit['reason']);
        $this->assertSame('strong', $hit['strength']);
    }

    public function test_the_supplier_reference_also_matches_our_own_reference(): void
    {
        $hit = $this->compare(['supplier_reference' => 'KAB-EXVB-4X16'], ['reference' => 'kab exvb 4x16', 'name' => 'Iets']);

        $this->assertSame('supplier_reference', $hit['reason']);
    }

    public function test_a_similar_name_is_only_a_weak_match(): void
    {
        $hit = $this->compare(
            ['description' => 'Led armatuur sportveld 400W'],
            ['name' => 'Led-armatuur sportveld 400 W'],
        );

        $this->assertSame('name', $hit['reason']);
        $this->assertSame('weak', $hit['strength']);
        $this->assertLessThan(0.85, $hit['confidence']);
        $this->assertGreaterThanOrEqual(0.4, $hit['confidence']);
    }

    public function test_different_measures_are_not_the_same_article(): void
    {
        $this->assertNull($this->compare(['description' => 'Grondkabel EXVB 4x16 mm²'], ['name' => 'Grondkabel EXVB 4x10 mm²']));
        $this->assertNull($this->compare(['description' => 'Kabelschoen 16 mm², M8'], ['name' => 'Kabelschoen 10 mm², M8']));
        $this->assertNotNull($this->compare(['description' => 'Grondkabel EXVB 4x16 mm²'], ['name' => 'Grondkabel EXVB 4x16 mm']));
    }

    public function test_numbers_weigh_more_than_words(): void
    {
        // Same words, same number vs same words, other number
        $same = $this->compare(['description' => 'Gietmof tot 16 mm²'], ['name' => 'Gietmof 16 mm']);
        $other = $this->compare(['description' => 'Gietmof tot 16 mm²'], ['name' => 'Gietmof 25 mm']);

        $this->assertNotNull($same);
        $this->assertNull($other);
    }

    public function test_a_variant_family_is_not_a_duplicate(): void
    {
        // S7: "CPL WCD PEN+VEILIGH." 13x, 100-66601, 101-66601… each with its own EAN
        $hit = $this->compare(
            ['description' => 'CPL WCD PEN+VEILIGH.', 'reference' => '100-66601', 'barcode' => '5400000000011'],
            ['name' => 'CPL WCD PEN+VEILIGH.', 'reference' => '101-66601', 'barcode' => '5400000000028'],
        );

        $this->assertSame('same_family', $hit['reason']);
        $this->assertSame('family', $hit['strength']);
        $this->assertLessThanOrEqual(0.25, $hit['confidence']);
    }

    public function test_the_same_ean_wins_over_the_family_rule(): void
    {
        $hit = $this->compare(
            ['description' => 'CPL WCD PEN+VEILIGH.', 'reference' => '100-66601', 'barcode' => '5400000000011'],
            ['name' => 'CPL WCD PEN+VEILIGH.', 'reference' => '101-66601', 'barcode' => '5400000000011'],
        );

        $this->assertSame('ean', $hit['reason']);
    }

    public function test_a_different_ean_does_not_hide_an_exact_reference(): void
    {
        $hit = $this->compare(
            ['reference' => 'ARM-LED-400', 'barcode' => '5400000000011'],
            ['reference' => 'ARM-LED-400', 'barcode' => '5400000000028', 'name' => 'Led'],
        );

        $this->assertSame('reference', $hit['reason']);
    }

    public function test_nothing_to_compare_is_no_match(): void
    {
        $this->assertNull($this->compare([], ['name' => 'Led-armatuur', 'barcode' => '2900000001015', 'reference' => 'ARM-LED-400']));
        $this->assertNull($this->compare(['description' => '   '], ['name' => '']));
    }
}
