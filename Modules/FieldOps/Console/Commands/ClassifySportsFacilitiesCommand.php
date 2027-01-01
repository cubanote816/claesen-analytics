<?php

declare(strict_types=1);

namespace Modules\FieldOps\Console\Commands;

use Illuminate\Console\Command;
use Modules\FieldOps\Services\ComplexSportsReviewService;
use Modules\FieldOps\Services\ComplexSportsSignalClassifier;
use Modules\FieldOps\Support\ComplexSportsSignalLinks;
use Modules\FieldOps\Support\SportsSignalGroup;
use Modules\FieldOps\Support\SportsSignalReport;
use Modules\FieldOps\Support\SportsStoreResult;

/**
 * CLA-911 (019 phase 2, PR4) — sports-facility classification, DRY RUN by default.
 *
 * Prints the groups A–G proposed from the ERP mirror and writes nothing. CLA-912 adds `--apply`, which stores ONLY
 * the group (`sports_facility_erp_group`) and, for C/E, the review reason (`sports_facility_review_reason`): it
 * never changes `is_sports_facility` and skips every complex with a manual decision. Reads only local tables.
 */
class ClassifySportsFacilitiesCommand extends Command
{
    protected $signature = 'fieldops:classify-sports-facilities
        {--group=* : Only list these groups in the tables (A–G; repeat or comma-separate). Counts always cover every group}
        {--limit= : Maximum rows per group table}
        {--apply : Store the group and the review reason in fo_complexes (never is_sports_facility; complexes with a manual decision are skipped). Without it nothing is written}';

    protected $description = 'Classify complexes into groups A–G from the ERP mirror (project types, customer types, client groups) and print the result. DRY RUN unless --apply, which stores only the group and the review reason (never is_sports_facility).';

    public function handle(ComplexSportsSignalClassifier $classifier, ComplexSportsReviewService $review): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && $this->option('group') !== []) {
            $this->error('--group only narrows the printed tables, while --apply stores every group. Run --apply without --group.');

            return self::FAILURE;
        }

        $groups = $this->selectedGroups();
        if ($groups === null) {
            return self::FAILURE;
        }

        $limit = $this->limit();
        if ($limit === false) {
            return self::FAILURE;
        }

        $report = $classifier->classify();

        if ($apply) {
            $this->line('APPLY — only the group and the review reason are stored in fo_complexes; is_sports_facility is never changed, complexes with a manual decision are skipped, the ERP is not queried.');
        } else {
            $this->line('DRY RUN — nothing is written: fo_complexes is not changed and the ERP is not queried.');
        }
        $this->newLine();

        $this->printCounts($report);
        $this->printProjects($report);

        foreach ($groups as $group) {
            $this->printGroup($report, $group, $limit);
        }

        $this->printStorage($review->store($report, write: $apply));

        return self::SUCCESS;
    }

    /** @return list<SportsSignalGroup>|null null = invalid input (already reported) */
    private function selectedGroups(): ?array
    {
        $requested = [];
        foreach ((array) $this->option('group') as $value) {
            foreach (explode(',', (string) $value) as $part) {
                $part = strtoupper(trim($part));
                if ($part !== '') {
                    $requested[] = $part;
                }
            }
        }

        if ($requested === []) {
            return SportsSignalGroup::cases();
        }

        $selected = [];
        foreach ($requested as $value) {
            $group = SportsSignalGroup::tryFrom($value);
            if ($group === null) {
                $this->error(sprintf('Unknown group "%s". Valid groups: %s.', $value, implode(', ', SportsSignalGroup::values())));

                return null;
            }
            $selected[$group->value] = $group;
        }
        ksort($selected);

        return array_values($selected);
    }

    /** @return int|null|false null = no limit; false = invalid (already reported) */
    private function limit(): int|null|false
    {
        $value = $this->option('limit');
        if ($value === null || $value === '') {
            return null;
        }
        if (! ctype_digit((string) $value) || (int) $value < 1) {
            $this->error('--limit must be a positive integer.');

            return false;
        }

        return (int) $value;
    }

    private function printCounts(SportsSignalReport $report): void
    {
        $counts = $report->groupCounts();

        $this->info(sprintf('Complexes per group (total %d)', array_sum($counts)));
        $this->table(
            ['Group', 'Meaning', 'Complexes', 'Proposed mark'],
            array_map(
                fn (SportsSignalGroup $group) => [$group->value, $group->label(), $counts[$group->value], $group->proposedMark()],
                SportsSignalGroup::cases(),
            ),
        );

        $this->info('Link method (complexes, by the strongest link of their projects)');
        $this->table(
            ['Link method', 'Complexes'],
            array_map(
                fn (string $method, int $count) => [$method, $count],
                array_keys($report->linkCounts()),
                array_values($report->linkCounts()),
            ),
        );
    }

    private function printProjects(SportsSignalReport $report): void
    {
        $stats = $report->projectStats;

        $this->info('Projects');
        $rows = [['Total in the mirror', $stats['total']]];
        foreach (ComplexSportsSignalLinks::ALL as $method) {
            if ($method !== ComplexSportsSignalLinks::NONE) {
                $rows[] = ["Linked by {$method}", $stats['linked'][$method]];
            }
        }
        $this->table(['Projects', 'Count'], $rows);

        $this->info('Projects without data');
        $this->table(['Projects without data', 'Count'], [
            ['Not linked to any complex (client known)', $stats['unlinked']],
            ['Client is not a FieldOps client', $stats['no_client']],
            ['Project type unclassified (0 or empty)', $stats['type_unclassified']],
            ['Customer type unclassified (0 or empty)', $stats['customer_type_unclassified']],
        ]);
    }

    private function printStorage(SportsStoreResult $result): void
    {
        $this->newLine();
        $this->info($result->applied ? 'Stored (group + review reason only)' : 'What --apply would store (group + review reason only)');
        $this->table(['Complexes', 'Count'], [
            ['Classified', $result->considered],
            ['Skipped (manual decision)', $result->skippedManual],
            ['Unchanged (already stored)', $result->unchanged],
            [$result->applied ? 'Written' : 'Would write', $result->applied ? $result->written : $result->planned],
            ['To review (reason C/E, no manual decision)', $result->toReview],
        ]);

        if (! $result->applied) {
            $this->line('Run again with --apply to store them. is_sports_facility is never changed, and nothing is hidden.');
        }
    }

    private function printGroup(SportsSignalReport $report, SportsSignalGroup $group, ?int $limit): void
    {
        $signals = $report->forGroup($group);

        $this->newLine();
        $this->info(sprintf('Group %s · %s (%d)', $group->value, $group->label(), count($signals)));

        if ($signals === []) {
            $this->line('  (none)');

            return;
        }

        $shown = $limit === null ? $signals : array_slice($signals, 0, $limit);
        $this->table(
            ['Id', 'Complex', 'Client', 'Reason', 'Link'],
            array_map(
                fn ($signal) => [$signal->complexId, $signal->complexName, $signal->clientName ?? '—', $signal->reason, $signal->link],
                $shown,
            ),
        );

        $hidden = count($signals) - count($shown);
        if ($hidden > 0) {
            $this->line(sprintf('  … %d more not shown (raise --limit or narrow with --group).', $hidden));
        }
    }
}
