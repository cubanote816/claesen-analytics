<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * CLA-904 (022 F4): reads a Spatie-translatable text without ever losing it.
 *
 * Order: requested locale -> `nl` -> `en` -> `fr` -> `de` -> null. Same order as the
 * app's `localizedName()` (LightAtlas `siteModel.ts`), so both always show the same
 * name. Other locales stored in the JSON are NOT used, and the JSON key order never
 * matters (not "first non-empty").
 *
 * Why a helper and not Spatie's `fallbackAny`: that flag is global and would
 * change every translatable model in the app. This one only serves the places
 * that show a name (terrain labels in Filament and the API). Callers keep their
 * own last resort for null ("#id", "Terrain #id", empty string).
 */
final class TranslatedName
{
    /** Order of the fixed fallbacks after the requested locale. */
    private const FALLBACK_LOCALES = ['nl', 'en', 'fr', 'de'];

    /**
     * @param  Model|null  $model  a model using Spatie's HasTranslations
     * @param  string|null  $locale  defaults to the application locale
     */
    public static function of(?Model $model, string $attribute, ?string $locale = null): ?string
    {
        if ($model === null) {
            return null;
        }

        /** @var array<string, mixed> $translations */
        $translations = $model->getTranslations($attribute);

        foreach ([$locale ?? app()->getLocale(), ...self::FALLBACK_LOCALES] as $candidate) {
            $text = self::usable($translations[$candidate] ?? null);

            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    private static function usable(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
