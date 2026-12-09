<?php

declare(strict_types=1);

namespace Modules\Website\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Core\Models\Site;
use Modules\Intelligence\Models\TranslationState;
use Modules\Intelligence\Services\TranslationStateService;
use Modules\Website\Content\ContentSchema;
use Modules\Website\Models\ContentEntry;

/**
 * CLA-798 T5: import website copy exported by the website repo (content-export/*.json).
 *
 * The whole file is validated against ContentSchema first; any violation aborts with nothing
 * written. Then, per address, a row that already exists is left untouched (never overwrite a
 * human edit); a missing one is created with NL as source, `review` mode, and FR/EN/DE stored
 * with a `machine` TranslationState (an unapproved draft: Translation review lists it and the
 * API does not serve that locale until a person approves it, so the website keeps its local copy). No AI translation job is queued for these rows.
 */
class ImportContentCommand extends Command
{
    protected $signature = 'website:import-content {file : JSON export of the website copy} {--site=claesen : Site key the file is for} {--dry-run : Validate and print the summary without writing}';

    protected $description = 'Import website copy (NL source, FR/EN/DE pending review) without overwriting existing entries';

    /** The export calls the Claesen site "claesen"; its row key is Site::CLAESEN_KEY. */
    private const SITE_ALIASES = ['claesen' => Site::CLAESEN_KEY];

    public function handle(TranslationStateService $states): int
    {
        $file = (string) $this->argument('file');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($data) || ! is_array($data['pages'] ?? null)) {
            $this->error("Cannot read a content export from {$file}.");

            return self::FAILURE;
        }

        $siteKey = (string) $this->option('site');
        if (($data['site'] ?? null) !== $siteKey) {
            $this->error(sprintf('File site "%s" does not match --site "%s".', $data['site'] ?? '', $siteKey));

            return self::FAILURE;
        }

        $site = Site::query()->where('key', self::SITE_ALIASES[$siteKey] ?? $siteKey)->first();
        if ($site === null) {
            $this->error("Unknown site \"{$siteKey}\".");

            return self::FAILURE;
        }

        [$entries, $violations] = $this->collect($data['pages']);
        if ($violations !== []) {
            foreach ($violations as $violation) {
                $this->line($violation);
            }
            $this->error(count($violations).' violation(s); nothing was written.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $counts = [];
        $write = function () use ($entries, $site, $dryRun, $states, &$counts): void {
            foreach ($entries as $e) {
                $exists = ContentEntry::query()->where([
                    'site_id' => $site->getKey(), 'page' => $e['page'], 'section' => $e['section'],
                    'key' => $e['key'], 'item_index' => $e['item'],
                ])->exists();
                $counts[$e['page']][$exists ? 'skipped' : 'created'] = ($counts[$e['page']][$exists ? 'skipped' : 'created'] ?? 0) + 1;

                if ($exists || $dryRun) {
                    continue;
                }

                $entry = ContentEntry::query()->create([
                    'site_id' => $site->getKey(), 'page' => $e['page'], 'section' => $e['section'],
                    'key' => $e['key'], 'item_index' => $e['item'], 'value' => $e['values'],
                    'translation_mode' => ContentEntry::TRANSLATION_MODE_REVIEW,
                ]);

                foreach (array_keys($e['values']) as $locale) {
                    if ($locale !== ContentEntry::SOURCE_LOCALE) {
                        $states->recordState($entry, 'value', $locale, TranslationState::STATUS_MACHINE, ContentEntry::SOURCE_LOCALE, hash('sha256', $e['values']['nl']));
                    }
                }
            }
        };

        $dryRun ? $write() : DB::transaction(fn () => ContentEntry::withoutAiTranslation($write));

        $created = $skipped = 0;
        foreach ($counts as $page => $c) {
            $this->line(sprintf('%s: created %d, skipped %d', $page, $c['created'] ?? 0, $c['skipped'] ?? 0));
            $created += $c['created'] ?? 0;
            $skipped += $c['skipped'] ?? 0;
        }
        $this->info("Total: created {$created}, skipped {$skipped} (existing)");
        if ($dryRun) {
            $this->line('Dry run: nothing was written.');
        }

        return self::SUCCESS;
    }

    /**
     * Flatten the export into one entry per address and validate it against ContentSchema.
     *
     * @param  array<string, mixed>  $pages
     * @return array{0: list<array{page: string, section: string, key: string, item: int, values: array<string, string>}>, 1: list<string>}
     */
    private function collect(array $pages): array
    {
        $found = [];
        $violations = [];

        foreach ($pages as $page => $locales) {
            if (! in_array($page, ContentSchema::pages(), true)) {
                $violations[] = "{$page}: unknown page";

                continue;
            }

            foreach ((array) $locales as $locale => $sections) {
                if (! in_array($locale, ContentEntry::LOCALES, true)) {
                    $violations[] = "{$page}: unknown locale {$locale}";

                    continue;
                }

                foreach ((array) $sections as $sectionKey => $fields) {
                    $section = ContentSchema::section($page, $sectionKey);
                    if ($section === null) {
                        $violations[] = "{$page}.{$sectionKey}: unknown section";

                        continue;
                    }

                    foreach ((array) $fields as $name => $value) {
                        if (is_array($value)) {
                            $repeater = $section->repeaters[$name] ?? null;
                            if ($repeater === null) {
                                $violations[] = "{$page}.{$sectionKey}.{$name}: unknown repeater";

                                continue;
                            }
                            if (count($value) > $repeater->max) {
                                $violations[] = sprintf('%s.%s.%s[%d]: more than %d items', $page, $sectionKey, $name, $repeater->max + 1, $repeater->max);
                            }
                            foreach (array_slice(array_values($value), 0, $repeater->max) as $i => $item) {
                                foreach ((array) $item as $field => $text) {
                                    $found["{$page}|{$sectionKey}|{$name}.{$field}|".($i + 1)][$locale] = $text;
                                }
                            }
                        } else {
                            $found["{$page}|{$sectionKey}|{$name}|0"][$locale] = $value;
                        }
                    }
                }
            }
        }

        $entries = [];
        foreach ($found as $address => $values) {
            [$page, $section, $key, $item] = explode('|', $address);
            $label = $item === '0' ? "{$page}.{$section}.{$key}" : sprintf('%s.%s.%s[%d]', $page, $section, $key, $item);
            $field = ContentSchema::field($page, $section, $key);

            if ($field === null) {
                $violations[] = "{$label}: unknown field";

                continue;
            }
            if (! ContentSchema::isValidAddress($page, $section, $key, (int) $item)) {
                continue; // already reported as an over-max repeater
            }

            foreach ($values as $locale => $text) {
                if (! $field->translatable && $locale !== ContentEntry::SOURCE_LOCALE) {
                    $violations[] = "{$label}: not translatable, only allowed in nl";
                    unset($values[$locale]);
                }
            }
            $violations = [...$violations, ...$this->invalid($label, $field->rules('v'), $values)];

            $entries[] = ['page' => $page, 'section' => $section, 'key' => $key, 'item' => (int) $item, 'values' => $values];
        }

        return [$entries, array_values(array_unique([...$violations, ...$this->missing($pages, $found)]))];
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private function invalid(string $label, array $rules, array $values): array
    {
        $validator = Validator::make(['v' => $values], $rules);
        $out = [];
        $validator->fails();

        foreach ($validator->failed() as $attribute => $failures) {
            if (str_ends_with($attribute, '.nl') && isset($failures['Required'])) {
                $out[] = "{$label}: required nl value is missing";
            }
            foreach ($failures as $rule => $params) {
                $out[] = match ($rule) {
                    'Required' => null,
                    'Max' => "{$label}: exceeds the maximum length of {$params[0]}",
                    'NotRegex' => "{$label}: must not contain < or >",
                    default => "{$label}: invalid value ({$rule})",
                };
            }
        }

        return array_values(array_filter($out));
    }

    /**
     * Required NL fields of every imported page that the file does not carry at all.
     *
     * @param  array<string, mixed>  $pages
     * @param  array<string, array<string, mixed>>  $found
     * @return list<string>
     */
    private function missing(array $pages, array $found): array
    {
        $out = [];

        foreach (array_keys($pages) as $page) {
            foreach (ContentSchema::sections((string) $page) as $section) {
                foreach ($section->fields as $field) {
                    if ($field->required && ! isset($found["{$page}|{$section->key}|{$field->key}|0"]['nl'])) {
                        $out[] = "{$page}.{$section->key}.{$field->key}: required nl value is missing";
                    }
                }
                foreach ($section->repeaters as $repeater) {
                    foreach (array_keys($found) as $address) {
                        [$p, $s, $key, $item] = explode('|', $address);
                        if ($p !== $page || $s !== $section->key || ! str_starts_with($key, "{$repeater->key}.")) {
                            continue;
                        }
                        foreach ($repeater->fields as $field) {
                            if ($field->required && ! isset($found["{$p}|{$s}|{$repeater->key}.{$field->key}|{$item}"]['nl'])) {
                                $out[] = "{$p}.{$s}.{$repeater->key}.{$field->key}[{$item}]: required nl value is missing";
                            }
                        }
                    }
                }
            }
        }

        return $out;
    }
}
