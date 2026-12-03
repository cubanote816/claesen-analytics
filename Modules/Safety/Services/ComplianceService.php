<?php

declare(strict_types=1);

namespace Modules\Safety\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Performance\Models\Mirror\MirrorRelation;
use Modules\Safety\Models\Inspection;

class ComplianceService
{
    /**
     * Returns enriched inspection coverage records for all active projects.
     *
     * Returns every active project with its last inspection date and how many
     * days have passed. Projects inspected within the threshold are excluded.
     *
     * Sorting: projects with the most days since last inspection come first.
     * Projects never inspected (null date) go at the end — their urgency is
     * unknown so they are grouped separately rather than promoted to top.
     *
     * @param  int|null  $days  Override the compliance_days config threshold.
     * @return Collection<int, array{project_id:string, project_name:string, client_name:string|null, project_code:null, last_inspection_date:string|null, days_since_inspection:int|null}>
     */
    public function getNonCompliantProjects(?int $days = null): Collection
    {
        $days ??= (int) config('safety.compliance_days');

        try {
            $activeProjects = MirrorProject::where('fl_active', true)->get();
        } catch (\Throwable) {
            return collect();
        }

        if ($activeProjects->isEmpty()) {
            return collect();
        }

        // Batch-load latest inspection date per project (1 query, not N)
        $latestDates = Inspection::whereIn('project_id', $activeProjects->pluck('id'))
            ->selectRaw('project_id, MAX(completed_at) as latest_at')
            ->groupBy('project_id')
            ->pluck('latest_at', 'project_id');

        $cutoff = now()->subDays($days);

        // CLA-688: `project.name` is the client in CAFCA; the project name is `descr`.
        $clients = MirrorRelation::whereIn('id', $activeProjects->pluck('relation_id')->filter()->unique()->values())
            ->pluck('name', 'id');

        return $activeProjects
            ->map(function (MirrorProject $project) use ($latestDates, $cutoff, $clients): ?array {
                $rawDate    = $latestDates->get($project->id);
                $lastCarbon = $rawDate ? Carbon::parse($rawDate) : null;

                if ($lastCarbon && $lastCarbon->greaterThan($cutoff)) {
                    return null; // compliant — skip
                }

                return [
                    'project_id'            => $project->id,
                    'project_name'          => $project->display_name,
                    'client_name'           => $project->relation_id ? $clients->get($project->relation_id) : null,
                    'project_code'          => null,
                    'last_inspection_date'  => $lastCarbon?->toDateString(),
                    'days_since_inspection' => $lastCarbon ? (int) $lastCarbon->diffInDays(now()) : null,
                ];
            })
            ->filter()
            ->sortByDesc(fn (array $p) => $p['days_since_inspection'] ?? -1)
            ->values();
    }

    /**
     * Kept for CheckSafetyComplianceCommand — delegates to getNonCompliantProjects().
     */
    public function getMissingInspections(?int $days = null): Collection
    {
        // CLA-742: getNonCompliantProjects() has no userId parameter; passing one threw
        // "Unknown named parameter" and the daily alert was never sent.
        return $this->getNonCompliantProjects(days: $days);
    }
}
