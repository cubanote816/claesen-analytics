<?php

declare(strict_types=1);

namespace App\Support\Documentation;

/**
 * CLA-795: every module under Modules/ has a user guide or a recorded exemption, and a row in the
 * Modules table of the production inventory. Works on any root so tests can use a fixture tree.
 * ModuleGuideCoverageTest checks the content of the guides that exist; this checks none is missing.
 */
final class ModuleDocumentationCoverage
{
    private const EXEMPTIONS = 'docs/ai/module-guide-exemptions.json';

    private const INVENTORY = 'docs/ai/production-inventory.md';

    /** @return list<string> */
    public static function problems(string $root): array
    {
        $root = rtrim($root, '/');
        $modules = self::modules($root);

        $exemptions = self::exemptions($root);
        if ($exemptions === null) {
            return [self::EXEMPTIONS.' is not a JSON object of exemptions.'];
        }

        $inventory = self::inventoryNames($root);

        $problems = [];
        foreach ($modules as $module) {
            $problems = [...$problems, ...self::guideProblems($root, $module, $exemptions)];

            if (! self::inInventory($module, $inventory)) {
                $problems[] = "{$module}: no row in the Modules table of ".self::INVENTORY.'.';
            }
        }

        $names = array_keys($exemptions);
        sort($names);
        foreach ($names as $name) {
            if (! in_array($name, $modules, true)) {
                $problems[] = "{$name}: exempted but there is no Modules/{$name} directory; remove the exemption.";
            }
        }

        return $problems;
    }

    /** @return list<string> */
    public static function modules(string $root): array
    {
        // scandir, not glob('*'): a dot-prefixed directory is a module directory too (CLA-795).
        $base = rtrim($root, '/').'/Modules';
        $modules = array_values(array_filter(
            is_dir($base) ? (scandir($base) ?: []) : [],
            fn (string $entry): bool => $entry !== '.' && $entry !== '..' && is_dir("{$base}/{$entry}"),
        ));
        sort($modules);

        return $modules;
    }

    /** @return array<string, mixed>|null null when the file is not a JSON object */
    private static function exemptions(string $root): ?array
    {
        $path = "{$root}/".self::EXEMPTIONS;
        if (! is_file($path)) {
            return [];
        }

        $raw = (string) file_get_contents($path);
        // Decode as objects first: `[]` and `{}` both become [] as arrays, but only `{}` is an object.
        if (! json_decode($raw) instanceof \stdClass) {
            return null;
        }

        return (array) json_decode($raw, true);
    }

    private static function hasGuide(string $root, string $module): bool
    {
        return is_file("{$root}/Modules/{$module}/docs/user-guide/en.md")
            && is_file("{$root}/Modules/{$module}/docs/user-guide/nl.md");
    }

    /**
     * @param  array<string, mixed>  $exemptions
     * @return list<string>
     */
    private static function guideProblems(string $root, string $module, array $exemptions): array
    {
        $hasGuide = self::hasGuide($root, $module);
        $exemption = $exemptions[$module] ?? null;

        if ($exemption === null) {
            return $hasGuide ? [] : ["{$module}: no user guide (Modules/{$module}/docs/user-guide/{en,nl}.md) and no exemption in ".self::EXEMPTIONS.'.'];
        }

        if ($hasGuide) {
            return ["{$module}: exempted but it has a user guide; remove the exemption."];
        }

        $exemption = is_array($exemption) ? $exemption : [];
        $problems = [];

        if (trim((string) ($exemption['reason'] ?? '')) === '') {
            $problems[] = "{$module}: the exemption needs a reason.";
        }

        switch ($exemption['type'] ?? null) {
            case 'debt':
                if (! preg_match('/^CLA-\d+$/', (string) ($exemption['ticket'] ?? ''))) {
                    $problems[] = "{$module}: a debt exemption needs its guide ticket (CLA-<number>).";
                }
                break;
            case 'covered':
                $problem = self::coveredProblem($root, $module, (string) ($exemption['covered_by'] ?? ''));
                if ($problem !== null) {
                    $problems[] = $problem;
                }
                break;
            case 'no-screens':
                if (self::hasPhp("{$root}/Modules/{$module}/Filament")) {
                    $problems[] = "{$module}: exempted as no-screens but Modules/{$module}/Filament has PHP classes; write its guide or record the debt with a ticket.";
                }
                break;
            default:
                $problems[] = "{$module}: the exemption type must be debt, covered or no-screens.";
        }

        return $problems;
    }

    private static function coveredProblem(string $root, string $module, string $by): ?string
    {
        if ($by === '' || ! is_dir("{$root}/Modules/{$by}") || ! self::hasGuide($root, $by)) {
            return "{$module}: covered by {$by}, but {$by} has no user guide.";
        }

        $roots = array_map('trim', explode(',', self::frontMatterValue("{$root}/Modules/{$by}/docs/user-guide/en.md", 'filament')));
        if (! in_array("Modules/{$module}/Filament", $roots, true)) {
            return "{$module}: covered by {$by}, but that guide does not list Modules/{$module}/Filament in its filament front matter.";
        }

        return null;
    }

    private static function frontMatterValue(string $file, string $key): string
    {
        $source = (string) file_get_contents($file);
        if (! preg_match('/\A---\R(.*?)\R---/s', $source, $m)) {
            return '';
        }

        foreach (preg_split('/\R/', $m[1]) ?: [] as $line) {
            if (preg_match('/^'.preg_quote($key, '/').'\s*:\s*(.*?)\s*$/', $line, $pair)) {
                return trim($pair[1], "\"'");
            }
        }

        return '';
    }

    private static function hasPhp(string $directory): bool
    {
        if (! is_dir($directory)) {
            return false;
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> normalized first cells of the Modules table */
    private static function inventoryNames(string $root): array
    {
        $path = "{$root}/".self::INVENTORY;
        if (! is_file($path)) {
            return [];
        }

        $names = [];
        $inModules = false;
        foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
            if (str_starts_with($line, '## ')) {
                $inModules = trim(substr($line, 3)) === 'Modules';

                continue;
            }
            if (! $inModules || ! str_starts_with($line, '|')) {
                continue;
            }

            $cell = explode('|', $line)[1] ?? '';
            // `Bertels users (`app/Filament`)` names BertelsUsers; `Intelligence / BI` names Intelligence or BI.
            $cell = (string) preg_replace('/\([^)]*\)|`[^`]*`/', '', $cell);
            foreach (explode('/', $cell) as $alias) {
                $name = self::normalize($alias);
                if ($name !== '' && $name !== 'module') {
                    $names[] = $name;
                }
            }
        }

        return $names;
    }

    /** @param list<string> $inventory */
    private static function inInventory(string $module, array $inventory): bool
    {
        // Exact match only: a prefix would let `Mail` borrow the `Mailing` row.
        return in_array(self::normalize($module), $inventory, true);
    }

    private static function normalize(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($value));
    }
}
