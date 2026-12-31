<?php

declare(strict_types=1);

namespace Modules\FieldOps\Tests\Unit;

use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Support\TranslatedName;
use Tests\TestCase;

/**
 * CLA-904 (022 F4): a translatable name must never vanish just because the
 * viewer's language has no text. Order: requested locale -> nl -> en -> fr -> de
 * -> null (same as the app's localizedName(); other languages are not used).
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

    public function test_falls_back_to_nl_then_en_then_fr_then_de(): void
    {
        self::assertSame('Veld', TranslatedName::of($this->terrain(['en' => 'Field', 'nl' => 'Veld']), 'name', 'fr'));
        self::assertSame('Field', TranslatedName::of($this->terrain(['en' => 'Field', 'de' => 'Feld']), 'name', 'fr'));
        self::assertSame('Feld', TranslatedName::of($this->terrain(['de' => 'Feld']), 'name', 'fr'));
    }

    public function test_fr_wins_over_de_regardless_of_json_key_order(): void
    {
        // Stored with `de` first: the order is nl -> en -> fr -> de, not insertion order.
        self::assertSame('F', TranslatedName::of($this->terrain(['de' => 'D', 'fr' => 'F']), 'name', 'xx'));
        self::assertSame('F', TranslatedName::of($this->terrain(['fr' => 'F', 'de' => 'D']), 'name', 'xx'));
        // en and nl still beat fr and de.
        self::assertSame('E', TranslatedName::of($this->terrain(['de' => 'D', 'fr' => 'F', 'en' => 'E']), 'name', 'xx'));
        self::assertSame('N', TranslatedName::of($this->terrain(['de' => 'D', 'fr' => 'F', 'en' => 'E', 'nl' => 'N']), 'name', 'xx'));
    }

    public function test_languages_outside_nl_en_fr_de_are_not_used_like_the_app(): void
    {
        // Same as the app's localizedName(): no «first non-empty» for other locales.
        self::assertNull(TranslatedName::of($this->terrain(['es' => 'Campo', 'xx' => 'X']), 'name', 'fr'));
        self::assertSame('Feld', TranslatedName::of($this->terrain(['es' => 'Campo', 'xx' => 'X', 'de' => 'Feld']), 'name', 'fr'));
        // A requested locale outside the four still wins when it has text.
        self::assertSame('Campo', TranslatedName::of($this->terrain(['es' => 'Campo', 'nl' => 'Veld']), 'name', 'es'));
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
