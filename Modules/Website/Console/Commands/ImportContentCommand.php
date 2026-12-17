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
 *
 * CLA-854 --refresh: also brings rows that exist up to date, but only those a person never edited,
 * i.e. whose stored NL still equals the PREVIOUS export (--previous). Those get the new NL/FR/EN/DE
 * and their translations go back to `machine` (Translation review). A row whose NL differs from
 * both exports is listed and left alone; a row the new file does not carry is never deleted.
 */
class ImportContentCommand extends Command
{
    protected $signature = 'website:import-content {file : JSON export of the website copy} {--site=claesen : Site key the file is for} {--dry-run : Validate and print the summary without writing} {--refresh : Also overwrite existing rows whose NL still equals the previous export} {--previous= : Previous export for --refresh (default: <file>.previous.json next to the file, e.g. claesen.json -> claesen.previous.json)}';

    protected $description = 'Import website copy (NL source, FR/EN/DE pending review) without overwriting existing entries';

    /** The export calls the Claesen site "claesen"; its row key is Site::CLAESEN_KEY. */
    private const SITE_ALIASES = ['claesen' => Site::CLAESEN_KEY];

    /** Only a locale with a state in one of these is a draft nobody owns; no state = typed by a person or relocated source. */
    private const REFRESHABLE_STATES = [TranslationState::STATUS_MACHINE, TranslationState::STATUS_STALE, TranslationState::STATUS_MISSING, TranslationState::STATUS_FAILED];

    public function handle(TranslationStateService $states): int
    {
        $file = (string) $this->argument('file');
        $siteKey = (string) $this->option('site');
        $data = $this->readExport($file, $siteKey);
        if ($data === null) {
            return self::FAILURE;
        }

        $refresh = (bool) $this->option('refresh');
        if (! $refresh && $this->option('previous') !== null) {
            $this->error('--previous only makes sense with --refresh; nothing was written.');

            return self::FAILURE;
        }
        $previous = null;
        if ($refresh) {
            $previousFile = (string) ($this->option('previous') ?? preg_replace('/\.json$/', '', $file).'.previous.json');
            $previousData = $this->readExport($previousFile, $siteKey);
            if ($previousData === null) {
                return self::FAILURE;
            }
            // The texts per address and locale; the previous export predates the current schema,
            // so it is not validated against it.
            $previous = $this->flatten($previousData['pages'])[0];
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
        if ($refresh) {
            return $this->refresh($entries, $previous, $site, $dryRun, $states);
        }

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

                $this->createEntry($site, $e, $states);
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
     * @return array<string, mixed>|null the decoded export, or null after printing why it is unusable
     */
    private function readExport(string $file, string $siteKey): ?array
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($data) || ! is_array($data['pages'] ?? null)) {
            $this->error("Cannot read a content export from {$file}.");

            return null;
        }

        if (($data['site'] ?? null) !== $siteKey) {
            $this->error(sprintf('File site "%s" does not match --site "%s".', $data['site'] ?? '', $siteKey));

            return null;
        }

        return $data;
    }

    /**
     * CLA-854: bring existing rows up to date without touching what people edited. All or nothing:
     * the writes share one transaction. Rows are matched by address. A row counts as untouched only
     * if its address is in the previous export and its stored NL still equals it.
     *
     * @param  list<array{page: string, section: string, key: string, item: int, values: array<string, string>}>  $entries
     * @param  array<string, array<string, string>>  $previous  address => locale => text of the previous export
     */
    private function refresh(array $entries, array $previous, Site $site, bool $dryRun, TranslationStateService $states): int
    {
        $counts = ['unchanged' => 0, 'refreshed' => 0, 'translations_refreshed' => 0, 'edited' => 0, 'created' => 0];
        $edited = [];
        $stored = collect();
        $write = function () use ($entries, $previous, $site, $dryRun, $states, &$stored, &$counts, &$edited): void {
            $stored = ContentEntry::query()->where('site_id', $site->getKey())->get()
                ->keyBy(fn (ContentEntry $row): string => "{$row->page}|{$row->section}|{$row->key}|{$row->item_index}");

            foreach ($entries as $e) {
                $address = "{$e['page']}|{$e['section']}|{$e['key']}|{$e['item']}";
                $row = $stored->get($address);

                if ($row === null) {
                    $counts['created']++;
                    $dryRun || $this->createEntry($site, $e, $states);

                    continue;
                }

                $current = $row->getTranslation('value', ContentEntry::SOURCE_LOCALE, false);
                $nl = $e['values']['nl'] ?? null;
                if ($nl === null) { // an optional field exported without NL has nothing to compare: leave it
                    $counts['unchanged']++;
                } elseif ($current === $nl) {
                    $counts['unchanged']++;
                    $counts['translations_refreshed'] += $this->refreshTranslations($row, $e, $previous[$address] ?? [], $dryRun, $states);
                } elseif (isset($previous[$address]['nl']) && $current === $previous[$address]['nl']) {
                    $counts['refreshed']++;
                    $dryRun || $this->overwriteEntry($row, $e, $states);
                } else {
                    $counts['edited']++;
                    $edited[] = $e['item'] === 0 ? "{$e['page']}.{$e['section']}.{$e['key']}" : sprintf('%s.%s.%s[%d]', $e['page'], $e['section'], $e['key'], $e['item']);
                }
            }
        };

        $dryRun ? $write() : DB::transaction(fn () => ContentEntry::withoutAiTranslation($write));

        $inExport = array_flip(array_map(fn (array $e): string => "{$e['page']}|{$e['section']}|{$e['key']}|{$e['item']}", $entries));
        $this->info(sprintf(
            'Refresh: unchanged %d, refreshed %d, translations_refreshed %d, edited %d, created %d, not_in_export %d',
            $counts['unchanged'], $counts['refreshed'], $counts['translations_refreshed'], $counts['edited'], $counts['created'], $stored->keys()->filter(fn (string $a): bool => ! isset($inExport[$a]))->count(),
        ));
        if ($edited !== []) {
            $this->line('Edited by people, left untouched:');
            foreach ($edited as $address) {
                $this->line("  {$address}");
            }
        }
        if ($dryRun) {
            $this->line('Dry run: nothing was written.');
        }

        return self::SUCCESS;
    }

    /** @param  array{page: string, section: string, key: string, item: int, values: array<string, string>}  $e */
    private function createEntry(Site $site, array $e, TranslationStateService $states): void
    {
        $entry = ContentEntry::query()->create([
            'site_id' => $site->getKey(), 'page' => $e['page'], 'section' => $e['section'],
            'key' => $e['key'], 'item_index' => $e['item'], 'value' => $e['values'],
            'translation_mode' => ContentEntry::TRANSLATION_MODE_REVIEW,
        ]);

        $this->recordMachineStates($entry, $e['values'], $states);
    }

    /** @param  array{page: string, section: string, key: string, item: int, values: array<string, string>}  $e */
    private function overwriteEntry(ContentEntry $row, array $e, TranslationStateService $states): void
    {
        // The new export replaces every translation: a locale it omits disappears, with its state.
        // (setTranslations merges into the stored JSON, so forget it first.)
        $row->forgetTranslations('value');
        $row->setTranslations('value', $e['values']);
        $row->translation_mode = ContentEntry::TRANSLATION_MODE_REVIEW;
        $row->save();
        TranslationState::query()->where([
            'translatable_type' => $row->getMorphClass(), 'translatable_id' => $row->getKey(), 'attribute' => 'value',
        ])->delete();

        $this->recordMachineStates($row, $e['values'], $states);
    }

    /**
     * NL is unchanged: a locale whose stored text still equals the previous export's and whose
     * state exists as machine/stale/missing/failed takes the new export's text as a machine draft.
     * Stateless, needs_review, approved or human-changed locales are never touched.
     *
     * @param  array{page: string, section: string, key: string, item: int, values: array<string, string>}  $e
     * @param  array<string, string>  $previous  locale => text of the previous export
     * @return int locales refreshed
     */
    private function refreshTranslations(ContentEntry $row, array $e, array $previous, bool $dryRun, TranslationStateService $states): int
    {
        $values = $row->getTranslations('value');
        $refreshed = [];
        foreach ($e['values'] as $locale => $text) {
            if ($locale === ContentEntry::SOURCE_LOCALE || ! isset($previous[$locale])) {
                continue;
            }
            if (($values[$locale] ?? null) === $previous[$locale] && $text !== $previous[$locale]
                && in_array($states->stateFor($row, 'value', $locale)?->status, self::REFRESHABLE_STATES, true)) {
                $values[$locale] = $text;
                $refreshed[] = $locale;
            }
        }

        if ($refreshed !== [] && ! $dryRun) {
            $row->update(['value' => $values, 'translation_mode' => ContentEntry::TRANSLATION_MODE_REVIEW]);
            foreach ($refreshed as $locale) {
                $states->recordState($row, 'value', $locale, TranslationState::STATUS_MACHINE, ContentEntry::SOURCE_LOCALE, hash('sha256', $e['values']['nl']));
            }
        }

        return count($refreshed);
    }

    /** @param  array<string, string>  $values */
    private function recordMachineStates(ContentEntry $entry, array $values, TranslationStateService $states): void
    {
        foreach (array_keys($values) as $locale) {
            if ($locale !== ContentEntry::SOURCE_LOCALE) {
                $states->recordState($entry, 'value', $locale, TranslationState::STATUS_MACHINE, ContentEntry::SOURCE_LOCALE, isset($values['nl']) ? hash('sha256', $values['nl']) : null);
            }
        }
    }

    /**
     * The export as {address => {locale => text}}, plus the structural violations met on the way
     * (unknown page, locale, section or repeater; a repeater over its maximum).
     *
     * @param  array<string, mixed>  $pages
     * @return array{0: array<string, array<string, mixed>>, 1: list<string>}
     */
    private function flatten(array $pages): array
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

        return [$found, $violations];
    }

    /**
     * Flatten the export into one entry per address and validate it against ContentSchema.
     *
     * @param  array<string, mixed>  $pages
     * @return array{0: list<array{page: string, section: string, key: string, item: int, values: array<string, string>}>, 1: list<string>}
     */
    private function collect(array $pages): array
    {
        [$found, $violations] = $this->flatten($pages);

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
