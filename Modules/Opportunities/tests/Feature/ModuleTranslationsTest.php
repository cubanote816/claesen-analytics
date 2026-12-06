<?php

declare(strict_types=1);

namespace Modules\Opportunities\Tests\Feature;

use Tests\TestCase;

/**
 * CLA-618 (OPP-027) — the module's translation namespace must actually be
 * registered.
 *
 * `OpportunitiesServiceProvider` called `loadMigrationsFrom` and
 * `loadViewsFrom` and never `loadTranslationsFrom`, so the whole
 * `opportunities::` namespace was missing while every sibling module had it.
 * All 78 keys the Filament surface uses rendered as raw keys, and the
 * translations file itself was complete and correct the whole time.
 *
 * This defect had **no symptom in the suite**: pages rendered, tables filled,
 * and only the labels were wrong — which no test looked at. So this walks the
 * shipped files instead of trusting a hand-picked key: a key added tomorrow and
 * forgotten in one language is now caught too.
 *
 * CLA-619 (OPP-028) — two holes in the first version of this test, both closed
 * here:
 *
 * 1. **The fallback locale hides a missing translation.** `trans()` does not
 *    return the key when a translation is missing; it returns the fallback
 *    language's string, which is not the key, so the resolution check passed on
 *    a file that was 20 keys short. Only comparing the key sets catches that —
 *    and it also means the language that WAS short could never be `en`, the
 *    fallback itself: it falls back onto itself and does return the key.
 * 2. **Publishing fewer languages than the panel offers was nobody's decision.**
 *    It was a hole that stayed invisible because nothing compared the two.
 */
class ModuleTranslationsTest extends TestCase
{
    /**
     * The languages the panel offers. The module publishes all of them, and
     * this test is what makes adding a fifth panel language a deliberate act
     * instead of a silent English fallback.
     *
     * @var array<int, string>
     */
    private const PANEL_LOCALES = ['de', 'en', 'fr', 'nl'];

    public function test_the_namespace_resolves_the_keys_the_panel_uses(): void
    {
        // The three resources in the sidebar, one key each.
        $this->assertSame('Kansen', trans('opportunities::resource.opportunities.navigation', [], 'nl'));
        $this->assertSame('Opportunities', trans('opportunities::resource.opportunities.navigation', [], 'en'));
        $this->assertSame('Opportunités', trans('opportunities::resource.opportunities.navigation', [], 'fr'));
        $this->assertSame('Chancen', trans('opportunities::resource.opportunities.navigation', [], 'de'));

        $this->assertSame('Bedrijfsregels', trans('opportunities::resource.commercial_preferences.navigation', [], 'nl'));

        // The BETA tooltip added by CLA-618.
        $this->assertNotSame(
            'opportunities::resource.beta_tooltip',
            trans('opportunities::resource.beta_tooltip', [], 'nl'),
        );
    }

    public function test_every_shipped_key_resolves_in_every_published_language(): void
    {
        foreach ($this->publishedLocales() as $locale) {
            $keys = $this->shippedKeys($locale);

            $this->assertNotEmpty($keys, "No translation keys found for {$locale}.");

            foreach ($keys as $key) {
                $this->assertNotSame(
                    $key,
                    trans($key, [], $locale),
                    "{$key} did not resolve in {$locale} — the namespace is not registered.",
                );
            }
        }
    }

    public function test_every_published_language_defines_the_same_keys(): void
    {
        $reference = $this->shippedKeys('nl');

        $this->assertNotEmpty($reference, 'The reference language defines no keys.');

        foreach ($this->publishedLocales() as $locale) {
            if ($locale === 'nl') {
                continue;
            }

            $shipped = $this->shippedKeys($locale);

            $missing = array_values(array_diff($reference, $shipped));
            $extra = array_values(array_diff($shipped, $reference));

            $this->assertSame([], $missing, "{$locale} is missing: ".implode(', ', $missing));
            $this->assertSame([], $extra, "{$locale} has keys nl does not: ".implode(', ', $extra));
        }
    }

    public function test_it_publishes_every_language_the_panel_offers(): void
    {
        $this->assertSame(self::PANEL_LOCALES, $this->publishedLocales());
    }

    /**
     * @return array<int, string>
     */
    private function publishedLocales(): array
    {
        $locales = array_map(
            'basename',
            glob(module_path('Opportunities', 'lang/*'), GLOB_ONLYDIR) ?: [],
        );

        sort($locales);

        return $locales;
    }

    /**
     * Every key the module ships, fully qualified.
     *
     * The file name is part of the key because that is how Laravel namespaces a
     * translation file, and the module name because that is the namespace the
     * provider registers. Getting either wrong makes this test lie.
     *
     * @return array<int, string>
     */
    private function shippedKeys(string $locale): array
    {
        $keys = [];

        foreach (glob(module_path('Opportunities', "lang/{$locale}/*.php")) ?: [] as $file) {
            $prefix = 'opportunities::'.basename($file, '.php');

            $keys = array_merge($keys, $this->flatten(include $file, $prefix));
        }

        sort($keys);

        return $keys;
    }

    /**
     * @return array<int, string>
     */
    private function flatten(mixed $values, string $prefix = ''): array
    {
        if (! is_array($values)) {
            return $values === '' ? [] : [$prefix];
        }

        $keys = [];

        foreach ($values as $key => $value) {
            $keys = array_merge(
                $keys,
                $this->flatten($value, $prefix === '' ? (string) $key : "{$prefix}.{$key}"),
            );
        }

        return $keys;
    }
}
