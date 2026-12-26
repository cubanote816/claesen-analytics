<?php

declare(strict_types=1);

namespace Modules\BertelsCafca\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\BertelsCafca\Models\BertelsMirrorCafcaUser;
use Modules\BertelsCafca\Models\BertelsMirrorEmployee;
use Modules\BertelsCafca\Models\BertelsMirrorProject;
use Modules\BertelsCafca\Models\BertelsMirrorRelation;
use Modules\BertelsCafca\Models\BertelsMirrorSyncRun;
use RuntimeException;

/**
 * CLA-838 — mirrors Electro Bertels' own CAFCA database (read only) into
 * bertels_mirror_*. Mapping follows Modules\Intelligence\Services\SyncMirrorDataService,
 * with three differences: connection `sqlsrv_bertels`, explicit column lists (never
 * `select *`), and only the S3/S5/S6 columns (no category, no contract price, no HR data).
 *
 * COLUMN NAMES — the Claesen sync reads `select *` rows and falls back across alternative
 * names (relation: zip/zipcode, btwnr/vat, contact/contact_name). A column list cannot
 * fall back, so the names below were checked against Electro Bertels' CAFCA schema
 * (INFORMATION_SCHEMA, 2026-12-16): relation has `vat` (no `btwnr`) and no contact column
 * at all, so no contact name is mirrored. `bertels:sync-cafca-mirror --dry-run` re-checks them.
 */
class BertelsCafcaMirrorService
{
    public const CONNECTION = 'sqlsrv_bertels';

    public const STALE_AFTER_HOURS = 2;

    private const CHUNK = 500;

    /** Same unconfirmed mapping as the Claesen relation mirror (see SyncMirrorDataService). */
    private const RELATION_LANGUAGE_CODES = [1 => 'nl', 2 => 'fr', 3 => 'en', 4 => 'de'];

    public function isConfigured(): bool
    {
        return trim((string) config('database.connections.'.self::CONNECTION.'.database')) !== '';
    }

    /**
     * Run a tracked sync. Returns null when another run is in progress (skipped).
     * On failure the run is marked failed, nothing is reconciled, and the error is rethrown.
     *
     * $fullHistory (CLA-859) also mirrors closed projects with their CAFCA `fl_active`;
     * it is a one-off history load, the daily run keeps reading active projects only.
     */
    public function sync(
        string $triggerSource = BertelsMirrorSyncRun::SOURCE_SCHEDULED,
        ?int $triggeredByUserId = null,
        bool $fullHistory = false
    ): ?BertelsMirrorSyncRun {
        $run = $this->startRun($triggerSource, $triggeredByUserId);

        if ($run === null) {
            Log::warning('Bertels CAFCA mirror skipped: another run is already in progress.');

            return null;
        }

        try {
            $syncedAt = $run->started_at;

            $seenProjectIds = $this->syncProjects($syncedAt, $fullHistory);
            if ($seenProjectIds === []) {
                throw new RuntimeException('CAFCA returned 0 active projects; run aborted and nothing was deactivated.');
            }
            $this->syncRelations($syncedAt);
            $this->syncEmployees($syncedAt);
            $cafcaUserIds = $this->syncCafcaUsers($syncedAt);

            // S4 — only reached when every table synced without error.
            $this->deactivateUnseenProjects($seenProjectIds);
            $this->deactivateUnseenCafcaUsers($cafcaUserIds);

            $run->update(['status' => BertelsMirrorSyncRun::STATUS_COMPLETED, 'finished_at' => now()]);
        } catch (\Throwable $e) {
            $run->update([
                'status' => BertelsMirrorSyncRun::STATUS_FAILED,
                'finished_at' => now(),
                'error_message' => substr($e->getMessage(), 0, 1000),
            ]);
            Log::error('Bertels CAFCA mirror failed: '.$e->getMessage());

            throw $e;
        }

        return $run->refresh();
    }

    /**
     * Read and count only. Writes nothing and records no run.
     *
     * @return array{projects: int, relations: int, employees: int, cafca_users: int}
     */
    public function dryRun(bool $fullHistory = false): array
    {
        return [
            'projects' => $this->projectsQuery($fullHistory)->count(),
            'relations' => $this->source('relation')->count(),
            'employees' => $this->source('employee')->count(),
            'cafca_users' => (int) ($this->cafcaUserRows('select count(*) as total from %s')[0]->total ?? 0),
        ];
    }

    /**
     * Atomically start a run, or return null if one is in progress. A run stuck in
     * `running` for more than STALE_AFTER_HOURS is marked failed first (S8).
     */
    public function startRun(string $triggerSource, ?int $triggeredByUserId = null): ?BertelsMirrorSyncRun
    {
        $run = null;

        DB::transaction(function () use (&$run, $triggerSource, $triggeredByUserId) {
            BertelsMirrorSyncRun::where('status', BertelsMirrorSyncRun::STATUS_RUNNING)
                ->where('started_at', '<', now()->subHours(self::STALE_AFTER_HOURS))
                ->lockForUpdate()
                ->get()
                ->each(fn (BertelsMirrorSyncRun $stale) => $stale->update([
                    'status' => BertelsMirrorSyncRun::STATUS_FAILED,
                    'finished_at' => now(),
                    'error_message' => 'Marked failed: stuck in running for more than '
                        .self::STALE_AFTER_HOURS.' hours (stale run).',
                ]));

            $alreadyRunning = BertelsMirrorSyncRun::where('status', BertelsMirrorSyncRun::STATUS_RUNNING)
                ->lockForUpdate()
                ->exists();

            if ($alreadyRunning) {
                return;
            }

            $run = BertelsMirrorSyncRun::create([
                'status' => BertelsMirrorSyncRun::STATUS_RUNNING,
                'trigger_source' => $triggerSource,
                'triggered_by_user_id' => $triggeredByUserId,
                'started_at' => now(),
            ]);
        });

        return $run;
    }

    /** Active projects only, unless the full history is requested. */
    private function projectsQuery(bool $fullHistory): Builder
    {
        $query = $this->source('project');

        return $fullHistory ? $query : $query->where('fl_active', 1);
    }

    /** @return list<string> ids of the active projects seen in CAFCA */
    private function syncProjects(Carbon $syncedAt, bool $fullHistory): array
    {
        $seen = [];

        $this->projectsQuery($fullHistory)
            ->select([
                'id', 'name', 'descr', 'relation_id', 'type', 'state',
                'date_start', 'date_end', 'fl_active', 'ts_modif', 'ts_crea',
            ])
            ->orderBy('id')
            ->chunk(self::CHUNK, function ($projects) use (&$seen, $syncedAt) {
                $relationIds = $projects->pluck('relation_id')->filter()->unique()->values();
                $relations = $relationIds->isEmpty()
                    ? collect()
                    : $this->source('relation')
                        ->whereIn('id', $relationIds)
                        ->select('id', 'zipcode', 'city')
                        ->get()
                        ->keyBy('id');

                foreach ($projects as $project) {
                    $id = trim((string) $project->id);
                    $relation = $relations->get($project->relation_id);
                    if ((bool) $project->fl_active) {
                        $seen[] = $id;
                    }

                    BertelsMirrorProject::updateOrCreate(['id' => $id], [
                        'name' => trim((string) $project->name),
                        'descr' => isset($project->descr) ? trim((string) $project->descr) : null,
                        'relation_id' => $project->relation_id,
                        'type' => $project->type,
                        'state' => $project->state,
                        'zipcode' => trim((string) ($relation?->zipcode ?? '')),
                        'city' => trim((string) ($relation?->city ?? '')),
                        'date_start' => $project->date_start,
                        'date_end' => $project->date_end,
                        'fl_active' => $project->fl_active,
                        'last_modified_at' => $project->ts_modif ?? $project->ts_crea,
                        'synced_at' => $syncedAt,
                    ]);
                }
            });

        return $seen;
    }

    private function syncRelations(Carbon $syncedAt): void
    {
        $this->source('relation')
            ->select([
                'id', 'name', 'zipcode', 'city', 'street', 'country', 'language',
                'vat', 'email', 'tel1', 'tp_customer',
            ])
            ->orderBy('id')
            ->chunk(self::CHUNK, function ($relations) use ($syncedAt) {
                foreach ($relations as $relation) {
                    BertelsMirrorRelation::updateOrCreate(['id' => $relation->id], [
                        'name' => trim((string) ($relation->name ?? '')),
                        'zipcode' => trim((string) ($relation->zipcode ?? '')),
                        'city' => trim((string) ($relation->city ?? '')),
                        'street' => trim((string) ($relation->street ?? '')),
                        'country' => trim((string) ($relation->country ?? 'BE')),
                        'language' => self::RELATION_LANGUAGE_CODES[(int) ($relation->language ?? 0)] ?? 'nl',
                        'vat_number' => trim((string) ($relation->vat ?? '')),
                        'email' => trim((string) ($relation->email ?? '')),
                        'phone' => trim((string) ($relation->tel1 ?? '')),
                        'tp_customer' => (bool) ($relation->tp_customer ?? false),
                        'synced_at' => $syncedAt,
                    ]);
                }
            });
    }

    private function syncEmployees(Carbon $syncedAt): void
    {
        $this->source('employee')
            ->select(['id', 'name', 'functie', 'email', 'fl_active'])
            ->orderBy('id')
            ->chunk(self::CHUNK, function ($employees) use ($syncedAt) {
                foreach ($employees as $employee) {
                    BertelsMirrorEmployee::updateOrCreate(['id' => $employee->id], [
                        'name' => trim((string) ($employee->name ?? '')),
                        'specialty' => trim((string) ($employee->functie ?? 'Technician')),
                        'email' => trim((string) ($employee->email ?? '')),
                        'fl_active' => (bool) $employee->fl_active,
                        'synced_at' => $syncedAt,
                    ]);
                }
            });
    }

    /**
     * KNX-86 S5: CAFCASYSTEM.CAFCA.[user], read through the same connection with an explicit column
     * list (the table also has a password column that must never be asked for).
     *
     * @return list<int> ids seen
     */
    private function syncCafcaUsers(Carbon $syncedAt): array
    {
        $seen = [];

        foreach ($this->cafcaUserRows('select id, name, login, email, fl_active from %s order by id') as $user) {
            $seen[] = (int) $user->id;
            BertelsMirrorCafcaUser::updateOrCreate(['id' => (int) $user->id], [
                'name' => trim((string) ($user->name ?? '')),
                'login' => trim((string) ($user->login ?? '')),
                'email' => ($email = strtolower(trim((string) ($user->email ?? '')))) !== '' ? $email : null,
                'fl_active' => (bool) $user->fl_active,
                'synced_at' => $syncedAt,
            ]);
        }

        return $seen;
    }

    /** Users gone from CAFCASYSTEM are marked inactive, never deleted. An empty read changes nothing. */
    private function deactivateUnseenCafcaUsers(array $seenIds): void
    {
        if ($seenIds === []) {
            return;
        }

        BertelsMirrorCafcaUser::where('fl_active', true)->whereNotIn('id', $seenIds)->update(['fl_active' => false]);
    }

    /** @return array<int, object> */
    private function cafcaUserRows(string $sqlFormat): array
    {
        $table = (string) config('magazijn.cafca_writeback.user_table', 'CAFCASYSTEM.CAFCA.[user]');
        if (! preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+|\.\[[A-Za-z0-9_]+\]|\[[A-Za-z0-9_]+\])*$/', $table)) {
            throw new \InvalidArgumentException('BertelsCafca: the CAFCASYSTEM user table name is not valid.');
        }

        return DB::connection(self::CONNECTION)->select(sprintf($sqlFormat, $table));
    }

    /** @param list<string> $seenIds */
    private function deactivateUnseenProjects(array $seenIds): void
    {
        $seen = array_flip($seenIds);

        BertelsMirrorProject::where('fl_active', true)->pluck('id')
            ->reject(fn (string $id) => isset($seen[$id]))
            ->chunk(self::CHUNK)
            ->each(fn ($ids) => BertelsMirrorProject::whereIn('id', $ids->all())->update(['fl_active' => false]));
    }

    private function source(string $table): Builder
    {
        return DB::connection(self::CONNECTION)->table($table);
    }
}
