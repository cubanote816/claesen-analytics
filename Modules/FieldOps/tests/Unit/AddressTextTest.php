<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Unit;

use Modules\FieldOps\Support\AddressText;
use Tests\TestCase;

/**
 * CLA-938 (019 phase 3): the address normaliser the classifier used privately, now shared with the duplicate candidates.
 */
class AddressTextTest extends TestCase
{
    public function test_normalize_lowercases_folds_accents_and_collapses_everything_that_is_not_a_letter_or_digit(): void
    {
        $this->assertSame('rue de l eglise 12 bus 3', AddressText::normalize('  Rue de l\'Église, 12 / Bus-3 '));
        $this->assertSame('straat 1', AddressText::normalize('STRAAT.1'));
        $this->assertSame('bruxelles', AddressText::normalize('Bruxelles'));
    }

    public function test_normalize_of_blank_or_symbol_only_text_is_the_empty_string(): void
    {
        $this->assertSame('', AddressText::normalize(''));
        $this->assertSame('', AddressText::normalize('  -- / .. '));
    }
}
