<?php

declare(strict_types=1);

namespace Modules\Prospects\Tests\Feature;

use Tests\TestCase;

/**
 * CLA-620 (OPP-029) — the same guard the Opportunities module got in CLA-618 and
 * CLA-619, because this module is the one that actually had the hole.
 *
 * What the parity check is for, and why the resolution check alone is not
 * enough: `trans()` does not return the key when a translation is missing, it
 * returns the **fallback language's** string. A file twenty keys short passes a
 * "does it resolve?" test. Only comparing key sets proves a language is
 * complete.
 *
 * Where these keys end up matters for how hard this guard is allowed to fail:
 * the campaign email and the public unsubscribe page render in the **prospect's**
 * language (`ExecuteCampaignJob` and `UnsubscribeController` both call
 * `App::setLocale($prospect->language ?? 'nl')`), so a missing key here is not a
 * panel nuisance — it is text a third party reads.
 *
 * Known open gap: **closed by CLA-621 (OPP-030)**. The panel offered `nl/en/fr/de`
 * and this module published only `nl/en/fr`, so a German prospect read the
 * English fallback — while the market is mostly Germany. The module now
 * publishes the panel's four, and the pinned list below is what makes adding or
 * dropping one a deliberate act.
 */
class ModuleTranslationsTest extends TestCase
{
    public function test_the_unsubscribe_keys_that_leave_the_building_resolve(): void
    {
        // These five were missing in English: a prospect with `language = 'en'`
        // received a campaign email whose footer read
        // `prospects::resource.unsubscribe.text`.
        $keys = ['text', 'link', 'success_title', 'success_body', 'confirmation_button'];

        foreach (['nl', 'en', 'fr'] as $locale) {
            foreach ($keys as $key) {
                $full = "prospects::resource.unsubscribe.{$key}";

                $this->assertNotSame(
                    $full,
                    trans($full, [], $locale),
                    "{$full} did not resolve in {$locale} — the email or the unsubscribe page would show a raw key.",
                );
            }
        }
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

    public function test_the_published_languages_are_pinned(): void
    {
        // The four the panel offers, and the four a prospect can be written in.
        // Pinning the set means adding or dropping a language has to be a
        // decision somebody writes down, instead of a silent English fallback.
        $this->assertSame(['de', 'en', 'fr', 'nl'], $this->publishedLocales());
    }

    /**
     * @return array<int, string>
     */
    private function publishedLocales(): array
    {
        $locales = array_map(
            'basename',
            glob(module_path('Prospects', 'lang/*'), GLOB_ONLYDIR) ?: [],
        );

        sort($locales);

        return $locales;
    }

    /**
     * Every key the module ships, fully qualified: the file name is part of the
     * key because that is how Laravel namespaces a translation file, and the
     * module name because that is the namespace the provider registers.
     *
     * @return array<int, string>
     */
    private function shippedKeys(string $locale): array
    {
        $keys = [];

        foreach (glob(module_path('Prospects', "lang/{$locale}/*.php")) ?: [] as $file) {
            $prefix = 'prospects::'.basename($file, '.php');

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
