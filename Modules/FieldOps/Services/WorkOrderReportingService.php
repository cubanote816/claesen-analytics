<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\ElectricalBoard;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Luminaire;
use Modules\FieldOps\Models\Structure;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Support\FieldOpsDateTime;
use Modules\FieldOps\Support\MaintainableType;

/**
 * Query building and aggregation for the work-order endpoints (CLA-578, CLA-866).
 *
 * Access scope: one rule, applied by applyAccessScope(), for the list, show,
 * assigned, history, stats and export endpoints, so none of them can expose a
 * row another one would hide:
 *  - admins see every order;
 *  - clients never see work orders;
 *  - a technician sees only the orders assigned to him (S53);
 *  - a project manager with broad FieldOps access sees every order, otherwise the
 *    orders of the clients he may see plus his own assignments;
 *  - every other role (viewer, financial manager, HR manager, ...), with or without
 *    broad access, sees only his own assignments, as before B8.
 * It deliberately does NOT go through FieldOpsTenantService::scopeForUser():
 * that method has no case for work orders, and a missing client assignment
 * must never hide a user's own assigned orders. An empty client list fails
 * closed to the user's own assignments.
 */
class WorkOrderReportingService
{
    public function __construct(private readonly FieldOpsTenantService $tenants) {}

    public const BUCKET_OPEN = 'open';

    public const BUCKET_CLOSED = 'closed';

    public const BUCKET_ALL = 'all';

    /** Default reporting window when the caller gives no explicit range. */
    private const DEFAULT_WINDOW_DAYS = 90;

    private const CLOSED_STATUSES = [
        MaintenanceWorkOrderStatus::COMPLETED->value,
        MaintenanceWorkOrderStatus::CANCELLED->value,
    ];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function query(User $user, array $filters = [], string $bucket = self::BUCKET_ALL): Builder
    {
        $query = FoMaintenanceWorkOrder::query();

        $this->applyAccessScope($query, $user);
        $this->applyBucket($query, $bucket);
        $this->applyFilters($query, $filters, $bucket);

        return $query;
    }

    /**
     * The access rule every work-order endpoint shares. `client_id` is set once from the
     * equipment when the order is created (MaintenanceEquipmentContextService), so the
     * client scope is one indexed `IN` on the orders table: no per-order owner lookup.
     */
    public function applyAccessScope(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return $query;
        }

        if ($this->tenants->isClientUser($user)) {
            return $query->whereRaw('1 = 0');
        }

        $employeeId = $user->employee_id ?: '__unlinked__';

        // Technicians and every role other than project manager: own assignments only.
        if ($user->hasRole('technician') || ! $user->hasRole('project_manager')) {
            return $query->where('assigned_employee_id', $employeeId);
        }

        if ($this->tenants->hasBroadAccess($user)) {
            return $query;
        }

        $clientIds = $this->tenants->allowedClientIds($user)->all();

        return $query->where(function (Builder $scope) use ($employeeId, $clientIds): void {
            $scope->where('assigned_employee_id', $employeeId);

            if ($clientIds !== []) {
                $scope->orWhereIn('client_id', $clientIds);
            }
        });
    }

    /**
     * Whether $order is inside the caller's scope: the same rule as the list, in one query.
     */
    public function canAccess(User $user, FoMaintenanceWorkOrder $order): bool
    {
        return $this->applyAccessScope(FoMaintenanceWorkOrder::query()->whereKey($order->getKey()), $user)->exists();
    }

    /**
     * Planning actions (return, planning): admins, and project managers whose client scope
     * includes the order's client (broad access: any client). Being the assignee is not
     * enough: a project manager assigned to a foreign client's order can see and execute
     * it, never plan or return it. Technicians, viewers and clients never plan.
     */
    public function canPlan(User $user, FoMaintenanceWorkOrder $order): bool
    {
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        if (! $user->hasRole('project_manager') || $user->hasRole('technician')) {
            return false;
        }

        return $this->tenants->hasBroadAccess($user)
            || $this->tenants->allowedClientIds($user)->contains((int) $order->client_id);
    }

    /**
     * Aggregates for the Reports screen. Bounded by an explicit range, or by
     * DEFAULT_WINDOW_DAYS so an unfiltered call can never scan the whole table.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function stats(User $user, array $filters = []): array
    {
        [$from, $to] = $this->resolveRange($filters);

        $filters['from'] = $from->toDateTimeString();
        $filters['to'] = $to->toDateTimeString();

        $closed = $this->query($user, $filters, self::BUCKET_CLOSED)
            ->with('maintenanceType')
            ->get([
                'id', 'fo_maintenance_type_id', 'status', 'assigned_at',
                'created_at', 'completed_at', 'cancelled_at', 'returned_at',
            ]);

        $completed = $closed->where('status', MaintenanceWorkOrderStatus::COMPLETED->value);
        $cancelled = $closed->where('status', MaintenanceWorkOrderStatus::CANCELLED->value);

        // Open work is "as of now", not "within the window": a report that hid
        // an overdue order because it was scheduled before the range would be
        // actively misleading.
        $open = $this->query($user, $this->filtersWithoutRange($filters), self::BUCKET_OPEN)
            ->get(['id', 'status', 'due_at']);

        return [
            'range' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String()],
            'totals' => [
                'completed' => $completed->count(),
                'cancelled' => $cancelled->count(),
                'open' => $open->count(),
                'overdue' => $open->filter(
                    fn (FoMaintenanceWorkOrder $order): bool => $order->due_at !== null && $order->due_at->isPast()
                )->count(),
            ],
            'by_status' => $this->countByStatus($open, $closed),
            'by_type' => $this->countByType($completed),
            'completed_per_week' => $this->completedPerWeek($completed, $from, $to),
            'avg_lead_time_hours' => $this->averageLeadTimeHours($completed),
            'first_time_right_rate' => $this->firstTimeRightRate($completed),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function exportHeadings(): array
    {
        return [
            'work_order_id', 'status', 'maintenance_type', 'client', 'equipment_type',
            'equipment_id', 'serial_number', 'assigned_employee_id', 'assigned_at',
            'scheduled_for', 'due_at', 'started_at', 'submitted_at', 'returned_at',
            'completed_at', 'validated_at', 'cancelled_at', 'problem_description',
            'solution_applied',
        ];
    }

    /**
     * @return array<int, string|int|null>
     */
    public function exportRow(FoMaintenanceWorkOrder $order): array
    {
        return [
            $order->id,
            $order->status instanceof MaintenanceWorkOrderStatus ? $order->status->value : $order->status,
            $order->maintenanceType?->name,
            $order->client?->name,
            $this->equipmentLabel($order),
            $order->maintainable_id,
            $order->maintainable?->serial_number,
            $order->assigned_employee_id,
            $order->assigned_at?->toIso8601String(),
            $order->scheduled_for?->toIso8601String(),
            $order->due_at?->toIso8601String(),
            $order->started_at?->toIso8601String(),
            $order->submitted_at?->toIso8601String(),
            $order->returned_at?->toIso8601String(),
            $order->completed_at?->toIso8601String(),
            $order->validated_at?->toIso8601String(),
            $order->cancelled_at?->toIso8601String(),
            $order->problem_description,
            $order->solution_applied,
        ];
    }

    // ── internals ────────────────────────────────────────────────────────────

    private function applyBucket(Builder $query, string $bucket): void
    {
        match ($bucket) {
            self::BUCKET_OPEN => $query->whereNotIn('status', self::CLOSED_STATUSES),
            self::BUCKET_CLOSED => $query->whereIn('status', self::CLOSED_STATUSES),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters, string $bucket): void
    {
        if (isset($filters['client_id'])) {
            $query->where('client_id', (int) $filters['client_id']);
        }

        if (isset($filters['employee_id'])) {
            // employees.id is a string (legacy ids such as "100" or "FIELD-001").
            $query->where('assigned_employee_id', (string) $filters['employee_id']);
        }

        if (isset($filters['maintainable_type'])) {
            $class = MaintainableType::resolve($filters['maintainable_type']);

            $class === null
                ? $query->whereRaw('1 = 0')
                : $query->where('maintainable_type', $class);
        }

        if (isset($filters['maintenance_type_id'])) {
            $query->where('fo_maintenance_type_id', (int) $filters['maintenance_type_id']);
        }

        if (! empty($filters['status'])) {
            $query->whereIn('status', (array) $filters['status']);
        }

        if (isset($filters['complex_id'])) {
            $this->applyComplexFilter($query, (int) $filters['complex_id']);
        }

        $this->applyDateRange($query, $filters, $bucket);
    }

    /**
     * The date axis depends on the bucket: closed work is reported by when it
     * was closed, open work by when it is scheduled. Mixing the two would make
     * "last 30 days" mean two different things on the same screen.
     *
     * @param  array<string, mixed>  $filters
     */
    private function applyDateRange(Builder $query, array $filters, string $bucket): void
    {
        $from = isset($filters['from']) ? FieldOpsDateTime::parse((string) $filters['from'])->toImmutable()->startOfDay() : null;
        $to = isset($filters['to']) ? FieldOpsDateTime::parse((string) $filters['to'])->toImmutable()->endOfDay() : null;

        if ($from === null && $to === null) {
            return;
        }

        if ($bucket === self::BUCKET_CLOSED) {
            if ($from !== null) {
                $query->whereRaw('COALESCE(completed_at, cancelled_at) >= ?', [$from]);
            }
            if ($to !== null) {
                $query->whereRaw('COALESCE(completed_at, cancelled_at) <= ?', [$to]);
            }

            return;
        }

        if ($from !== null) {
            $query->where('scheduled_for', '>=', $from);
        }
        if ($to !== null) {
            $query->where('scheduled_for', '<=', $to);
        }
    }

    private function applyComplexFilter(Builder $query, int $complexId): void
    {
        $query->whereHasMorph(
            'maintainable',
            MaintainableType::classes(),
            function (Builder $morphQuery, string $type) use ($complexId): void {
                $structureInComplex = function (Builder $structures) use ($complexId): void {
                    $structures->where('fo_structures.complex_id', $complexId)
                        ->orWhere(function (Builder $legacy) use ($complexId): void {
                            $legacy->whereNull('fo_structures.complex_id')
                                ->whereHas('terrains', fn (Builder $terrains) => $terrains->where('fo_terrains.complex_id', $complexId));
                        });
                };

                if ($type === Luminaire::class) {
                    $morphQuery->whereHas('luminaireFrame.structures', $structureInComplex);

                    return;
                }

                if ($type === Structure::class) {
                    $morphQuery->where(function (Builder $builder) use ($structureInComplex): void {
                        $structureInComplex($builder);
                    });

                    return;
                }

                if ($type === Terrain::class) {
                    $morphQuery->where('fo_terrains.complex_id', $complexId);

                    return;
                }

                $morphQuery->where(function (Builder $builder) use ($complexId, $structureInComplex): void {
                    $builder
                        ->whereHas('complexes', fn (Builder $related) => $related->where('fo_complexes.id', $complexId))
                        ->orWhereHas('terrains.complex', fn (Builder $related) => $related->where('fo_complexes.id', $complexId))
                        ->orWhereHas('structures', $structureInComplex);
                });
            }
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveRange(array $filters): array
    {
        $to = isset($filters['to'])
            ? FieldOpsDateTime::parse((string) $filters['to'])->toImmutable()->endOfDay()
            : CarbonImmutable::now()->endOfDay();

        $from = isset($filters['from'])
            ? FieldOpsDateTime::parse((string) $filters['from'])->toImmutable()->startOfDay()
            : $to->subDays(self::DEFAULT_WINDOW_DAYS)->startOfDay();

        return [$from, $to];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function filtersWithoutRange(array $filters): array
    {
        unset($filters['from'], $filters['to']);

        return $filters;
    }

    /**
     * @param  Collection<int, FoMaintenanceWorkOrder>  $open
     * @param  Collection<int, FoMaintenanceWorkOrder>  $closed
     * @return array<string, int>
     */
    private function countByStatus(Collection $open, Collection $closed): array
    {
        $counts = [];

        foreach (MaintenanceWorkOrderStatus::cases() as $status) {
            $counts[$status->value] = 0;
        }

        foreach ($open->concat($closed) as $order) {
            $value = $order->status instanceof MaintenanceWorkOrderStatus
                ? $order->status->value
                : (string) $order->status;

            $counts[$value] = ($counts[$value] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param  Collection<int, FoMaintenanceWorkOrder>  $completed
     * @return array<int, array{maintenance_type_id: int|null, name: string|null, count: int}>
     */
    private function countByType(Collection $completed): array
    {
        return $completed
            ->groupBy('fo_maintenance_type_id')
            ->map(fn (Collection $group, $typeId): array => [
                'maintenance_type_id' => $typeId === '' ? null : (int) $typeId,
                'name' => $group->first()?->maintenanceType?->name,
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * Every week in the range is present, including the empty ones — a chart
     * that silently drops empty weeks misrepresents a quiet period as a gap.
     *
     * @param  Collection<int, FoMaintenanceWorkOrder>  $completed
     * @return array<int, array{week: string, starts_on: string, count: int}>
     */
    private function completedPerWeek(Collection $completed, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $buckets = [];

        for ($cursor = $from->startOfWeek(); $cursor->lessThanOrEqualTo($to); $cursor = $cursor->addWeek()) {
            $buckets[$cursor->format('o-\WW')] = [
                'week' => $cursor->format('o-\WW'),
                'starts_on' => $cursor->toDateString(),
                'count' => 0,
            ];
        }

        foreach ($completed as $order) {
            $closedAt = $order->completed_at;

            if ($closedAt === null) {
                continue;
            }

            $key = CarbonImmutable::parse($closedAt)->format('o-\WW');

            if (isset($buckets[$key])) {
                $buckets[$key]['count']++;
            }
        }

        return array_values($buckets);
    }

    /**
     * Hours from assignment (or creation, when an order was never formally
     * assigned) to completion.
     *
     * @param  Collection<int, FoMaintenanceWorkOrder>  $completed
     */
    private function averageLeadTimeHours(Collection $completed): ?float
    {
        $durations = $completed
            ->filter(fn (FoMaintenanceWorkOrder $order): bool => $order->completed_at !== null)
            ->map(function (FoMaintenanceWorkOrder $order): ?float {
                $start = $order->assigned_at ?? $order->created_at;

                return $start === null ? null : $start->floatDiffInHours($order->completed_at);
            })
            ->filter(fn (?float $hours): bool => $hours !== null);

        return $durations->isEmpty() ? null : round((float) $durations->avg(), 1);
    }

    /**
     * Share of completed work that was never sent back for correction.
     *
     * @param  Collection<int, FoMaintenanceWorkOrder>  $completed
     */
    private function firstTimeRightRate(Collection $completed): ?float
    {
        if ($completed->isEmpty()) {
            return null;
        }

        $clean = $completed->filter(fn (FoMaintenanceWorkOrder $order): bool => $order->returned_at === null)->count();

        return round($clean / $completed->count(), 4);
    }

    private function equipmentLabel(FoMaintenanceWorkOrder $order): string
    {
        return match ($order->maintainable_type) {
            Luminaire::class => 'luminaire',
            ElectricalBoard::class => 'electrical_board',
            Structure::class => 'structure',
            Terrain::class => 'terrain',
            default => (string) $order->maintainable_type,
        };
    }
}
