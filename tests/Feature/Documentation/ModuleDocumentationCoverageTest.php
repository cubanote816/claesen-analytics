<?php

declare(strict_types=1);

namespace Tests\Feature\Documentation;

use App\Support\Documentation\ModuleDocumentationCoverage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * CLA-795: every module under Modules/, current or future, ships a user guide or carries a
 * recorded exemption (docs/ai/module-guide-exemptions.json), and has a row in the production
 * inventory. ModuleGuideCoverageTest checks the content of the guides that exist; this test
 * checks that no module is missing one. See docs/ai/module-documentation.md.
 */
class ModuleDocumentationCoverageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/module-docs-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->root.'/Modules', 0755, true);
        File::makeDirectory($this->root.'/docs/ai', 0755, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    private function module(string $name, bool $guide = false, bool $screens = false, ?string $guideFilament = null): void
    {
        File::makeDirectory("{$this->root}/Modules/{$name}", 0755, true);
        if ($screens) {
            File::makeDirectory("{$this->root}/Modules/{$name}/Filament/Resources", 0755, true);
            File::put("{$this->root}/Modules/{$name}/Filament/Resources/ThingResource.php", "<?php\n");
        }
        if ($guide) {
            File::makeDirectory("{$this->root}/Modules/{$name}/docs/user-guide", 0755, true);
            foreach (['en', 'nl'] as $locale) {
                $filament = $guideFilament !== null && $locale === 'en' ? "filament: {$guideFilament}\n" : '';
                File::put(
                    "{$this->root}/Modules/{$name}/docs/user-guide/{$locale}.md",
                    "---\nmodule: {$name}\ntitle: {$name}\nnavigation_label: {$name}\nlocale: {$locale}\nsummary: Test.\n{$filament}---\n## Overview {#overview}\n\nText.\n",
                );
            }
        }
    }

    /** @param array<string, array<string, string>> $exemptions */
    private function exemptions(array $exemptions): void
    {
        // (object): an empty set must be written as `{}`; json_encode([]) gives the list `[]`.
        File::put("{$this->root}/docs/ai/module-guide-exemptions.json", json_encode((object) $exemptions, JSON_PRETTY_PRINT));
    }

    /** @param list<string> $rows first cell of each row of the Modules table */
    private function inventory(array $rows): void
    {
        $table = implode("\n", array_map(fn (string $row): string => "| {$row} | x | admin | Live | e | g | — |", $rows));
        File::put(
            "{$this->root}/docs/ai/production-inventory.md",
            "# Production inventory\n\n## Modules\n\n| Module | Surfaces | Panel | Status | Evidence | Guide | Guide ticket |\n| --- | --- | --- | --- | --- | --- | --- |\n{$table}\n\n## Flags that switch features off\n\n| Flag | Default | Effect |\n| --- | --- | --- |\n| `Ghost` | `false` | x |\n",
        );
    }

    /** @return list<string> */
    private function problems(): array
    {
        return ModuleDocumentationCoverage::problems($this->root);
    }

    public function test_the_repository_passes_the_guard(): void
    {
        $this->assertSame([], ModuleDocumentationCoverage::problems(base_path()));
    }

    public function test_a_module_without_a_guide_or_an_exemption_fails(): void
    {
        $this->module('Alpha', guide: true);
        $this->module('Brandnew', screens: true);
        $this->exemptions([]);
        $this->inventory(['Alpha', 'Brandnew']);

        $this->assertSame([
            'Brandnew: no user guide (Modules/Brandnew/docs/user-guide/{en,nl}.md) and no exemption in docs/ai/module-guide-exemptions.json.',
        ], $this->problems());
    }

    public function test_a_missing_exemptions_file_counts_as_no_exemptions(): void
    {
        $this->module('Alpha', guide: true);
        $this->module('Bare');
        $this->inventory(['Alpha', 'Bare']);

        $this->assertSame([
            'Bare: no user guide (Modules/Bare/docs/user-guide/{en,nl}.md) and no exemption in docs/ai/module-guide-exemptions.json.',
        ], $this->problems());
    }

    public function test_every_valid_exemption_type_passes(): void
    {
        $this->module('Alpha', guide: true, screens: true, guideFilament: 'Modules/Gamma/Filament');
        $this->module('Debt', screens: true);
        $this->module('Gamma', screens: true);
        $this->module('Ingest');
        $this->exemptions([
            'Debt' => ['type' => 'debt', 'ticket' => 'CLA-725', 'reason' => 'Guide after the refactor.'],
            'Gamma' => ['type' => 'covered', 'covered_by' => 'Alpha', 'reason' => 'Shown inside the Alpha screens.'],
            'Ingest' => ['type' => 'no-screens', 'reason' => 'API only.'],
        ]);
        $this->inventory(['Alpha', 'Debt', 'Gamma', 'Ingest']);

        $this->assertSame([], $this->problems());
    }

    public function test_exemptions_that_no_longer_apply_fail(): void
    {
        $this->module('Alpha', guide: true);
        $this->module('Quiet');
        $this->exemptions([
            'Alpha' => ['type' => 'debt', 'ticket' => 'CLA-1', 'reason' => 'Old debt.'],
            'Gone' => ['type' => 'no-screens', 'reason' => 'Removed module.'],
            'Quiet' => ['type' => 'no-screens', 'reason' => 'API only.'],
        ]);
        $this->inventory(['Alpha', 'Quiet']);

        $this->assertSame([
            'Alpha: exempted but it has a user guide; remove the exemption.',
            'Gone: exempted but there is no Modules/Gone directory; remove the exemption.',
        ], $this->problems());
    }

    public function test_an_exemption_needs_a_reason_a_known_type_and_a_ticket_for_debt(): void
    {
        foreach (['Ann', 'Bob', 'Cid', 'Dee'] as $name) {
            $this->module($name);
        }
        $this->exemptions([
            'Ann' => ['type' => 'no-screens', 'reason' => '  '],
            'Bob' => ['type' => 'later', 'reason' => 'Not now.'],
            'Cid' => ['type' => 'debt', 'reason' => 'Soon.'],
            'Dee' => ['type' => 'debt', 'ticket' => 'soon', 'reason' => 'Soon.'],
        ]);
        $this->inventory(['Ann', 'Bob', 'Cid', 'Dee']);

        $this->assertSame([
            'Ann: the exemption needs a reason.',
            'Bob: the exemption type must be debt, covered or no-screens.',
            'Cid: a debt exemption needs its guide ticket (CLA-<number>).',
            'Dee: a debt exemption needs its guide ticket (CLA-<number>).',
        ], $this->problems());
    }

    public function test_a_covered_module_must_really_be_covered(): void
    {
        $this->module('Alpha', guide: true);
        $this->module('Beta', screens: true);
        $this->module('Gamma', screens: true);
        $this->module('Delta', screens: true);
        $this->exemptions([
            'Beta' => ['type' => 'covered', 'covered_by' => 'Alpha', 'reason' => 'Inside Alpha.'],
            'Gamma' => ['type' => 'covered', 'covered_by' => 'Delta', 'reason' => 'Inside Delta.'],
            'Delta' => ['type' => 'debt', 'ticket' => 'CLA-9', 'reason' => 'Later.'],
        ]);
        $this->inventory(['Alpha', 'Beta', 'Gamma', 'Delta']);

        $this->assertSame([
            'Beta: covered by Alpha, but that guide does not list Modules/Beta/Filament in its filament front matter.',
            'Gamma: covered by Delta, but Delta has no user guide.',
        ], $this->problems());
    }

    public function test_a_no_screens_module_that_gains_screens_fails(): void
    {
        $this->module('Ingest', screens: true);
        $this->exemptions(['Ingest' => ['type' => 'no-screens', 'reason' => 'API only.']]);
        $this->inventory(['Ingest']);

        $this->assertSame([
            'Ingest: exempted as no-screens but Modules/Ingest/Filament has PHP classes; write its guide or record the debt with a ticket.',
        ], $this->problems());
    }

    public function test_every_module_needs_a_row_in_the_inventory_modules_table(): void
    {
        $this->module('BertelsUsers', guide: true);
        $this->module('Intelligence', guide: true);
        $this->module('Ghost', guide: true);
        $this->exemptions([]);
        // Names are matched without case, spaces or punctuation; a name outside the Modules table does not count.
        $this->inventory(['Bertels users (`app/Filament`)', 'Intelligence / BI']);

        $this->assertSame([
            'Ghost: no row in the Modules table of docs/ai/production-inventory.md.',
        ], $this->problems());
    }

    public function test_inventory_rows_do_not_match_module_name_prefixes(): void
    {
        $this->module('Mail', guide: true);
        $this->module('Intel', guide: true);
        $this->exemptions([]);
        $this->inventory(['Mailing', 'Intelligence / BI']);

        $this->assertSame([
            'Intel: no row in the Modules table of docs/ai/production-inventory.md.',
            'Mail: no row in the Modules table of docs/ai/production-inventory.md.',
        ], $this->problems());
    }

    public function test_dot_prefixed_module_directories_are_checked_too(): void
    {
        $this->module('.Hidden', screens: true);
        $this->exemptions([]);
        $this->inventory(['.Hidden']);

        $this->assertSame([
            '.Hidden: no user guide (Modules/.Hidden/docs/user-guide/{en,nl}.md) and no exemption in docs/ai/module-guide-exemptions.json.',
        ], $this->problems());
    }

    public function test_a_guide_in_one_language_only_is_not_a_guide(): void
    {
        $this->module('Alpha', guide: true);
        File::delete("{$this->root}/Modules/Alpha/docs/user-guide/nl.md");
        $this->exemptions([]);
        $this->inventory(['Alpha']);

        $this->assertSame([
            'Alpha: no user guide (Modules/Alpha/docs/user-guide/{en,nl}.md) and no exemption in docs/ai/module-guide-exemptions.json.',
        ], $this->problems());
    }

    public function test_an_exemptions_file_that_is_a_json_list_fails(): void
    {
        $this->module('Alpha', guide: true);
        File::put("{$this->root}/docs/ai/module-guide-exemptions.json", '[]');
        $this->inventory(['Alpha']);

        $this->assertSame([
            'docs/ai/module-guide-exemptions.json is not a JSON object of exemptions.',
        ], $this->problems());
    }

    public function test_an_unreadable_exemptions_file_fails(): void
    {
        $this->module('Alpha', guide: true);
        File::put("{$this->root}/docs/ai/module-guide-exemptions.json", '{not json');
        $this->inventory(['Alpha']);

        $this->assertSame([
            'docs/ai/module-guide-exemptions.json is not a JSON object of exemptions.',
        ], $this->problems());
    }

    public function test_the_command_passes_on_the_repository(): void
    {
        $count = count(glob(base_path('Modules/*'), GLOB_ONLYDIR) ?: []);

        $this->artisan('docs:check-modules')
            ->expectsOutput("All {$count} modules have a user guide or a recorded exemption.")
            ->assertExitCode(0);
    }

    public function test_the_command_lists_every_problem_and_fails(): void
    {
        $this->module('Alpha', guide: true);
        $this->module('Brandnew');
        $this->exemptions([]);
        $this->inventory(['Alpha']);

        $this->artisan('docs:check-modules', ['--root' => $this->root])
            ->expectsOutput('Brandnew: no user guide (Modules/Brandnew/docs/user-guide/{en,nl}.md) and no exemption in docs/ai/module-guide-exemptions.json.')
            ->expectsOutput('Brandnew: no row in the Modules table of docs/ai/production-inventory.md.')
            ->expectsOutput('2 problems. See docs/ai/module-documentation.md, "Every module has a guide".')
            ->assertExitCode(1);
    }
}
