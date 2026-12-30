<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Unit;

use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Support\TranslatedName;
use Tests\TestCase;

/**
 * CLA-904 (022 F4): a translatable name must never vanish just because the
 * viewer's language has no text. Order: requested locale -> nl -> en -> first
 * non-empty translation -> null.
 */
class TranslatedNameTest extends TestCase
{
    private function terrain(array $name): Terrain
    {
        return (new Terrain)->setTranslations('name', $name);
    }

    public function test_requested_locale_wins(): void
    {
        $terrain = $this->terrain(['en' => 'Field', 'nl' => 'Veld', 'fr' => 'Terrain']);

        self::assertSame('Terrain', TranslatedName::of($terrain, 'name', 'fr'));
    }

    public function test_defaults_to_the_app_locale(): void
    {
        app()->setLocale('en');

        self::assertSame('Field', TranslatedName::of($this->terrain(['en' => 'Field', 'nl' => 'Veld']), 'name'));
    }

    public function test_falls_back_to_nl_then_en_then_any_other_language(): void
    {
        self::assertSame('Veld', TranslatedName::of($this->terrain(['en' => 'Field', 'nl' => 'Veld']), 'name', 'fr'));
        self::assertSame('Field', TranslatedName::of($this->terrain(['en' => 'Field', 'de' => 'Feld']), 'name', 'fr'));
        self::assertSame('Feld', TranslatedName::of($this->terrain(['de' => 'Feld']), 'name', 'fr'));
    }

    public function test_blank_translations_are_skipped_and_nothing_yields_null(): void
    {
        self::assertSame('Field', TranslatedName::of($this->terrain(['fr' => '  ', 'nl' => '', 'en' => 'Field']), 'name', 'fr'));
        self::assertNull(TranslatedName::of($this->terrain(['fr' => '', 'nl' => null]), 'name', 'fr'));
        self::assertNull(TranslatedName::of($this->terrain([]), 'name', 'fr'));
    }

    public function test_null_model_yields_null(): void
    {
        self::assertNull(TranslatedName::of(null, 'name', 'fr'));
    }
}
