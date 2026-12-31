<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Cafca\Models\Employee;
use Modules\Core\Models\User;
use Modules\FieldOps\Enums\MaintenanceWorkOrderEventType;
use Modules\FieldOps\Enums\MaintenanceWorkOrderStatus;
use Modules\FieldOps\Models\FoMaintenancePlan;
use Modules\FieldOps\Models\FoMaintenanceType;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Models\Terrain;
use Modules\FieldOps\Notifications\ClientRequestNotification;
use Modules\FieldOps\Support\FieldOpsDateTime;
use Modules\FieldOps\Support\MaintainableType;

class MaintenanceWorkOrderService
{
    public function __construct(
        private readonly MaintenanceEquipmentContextService $context,
        private readonly WorkOrderNotificationService $notifications,
    ) {}

    public function create(array $data, ?int $userId): FoMaintenanceWorkOrder
    {
        // CLA-896: a zoned date is converted to the application timezone before it is stored.
        $data = FieldOpsDateTime::normalize($data, ['scheduled_for', 'due_at']);

        // Filament's Select stores the chosen employee id as an options() array
        // key, and PHP unconditionally coerces numeric-looking string array keys
        // (e.g. legacy employee id "100") to int — so $data may carry an int here
        // even though employees.id is a string column. Normalize at the boundary.
        $assignedEmployeeId = isset($data['assigned_employee_id']) ? (string) $data['assigned_employee_id'] : null;
        $this->assertAssignableEmployee($assignedEmployeeId);

        $order = DB::transaction(function () use ($data, $userId, $assignedEmployeeId): FoMaintenanceWorkOrder {
            $context = $this->context->resolve($data['maintainable_type'], (int) $data['maintainable_id']);
            MaintainableType::assertAcceptsNewWork($context['equipment']);
            $recurrenceUnit = $data['recurrence_unit'] ?? null;
            $recurrenceInterval = (int) ($data['recurrence_interval'] ?? 1);
            unset($data['recurrence_unit'], $data['recurrence_interval']);

            $data = array_merge($data, [
                'created_by_user_id' => $userId,
                'client_id' => $context['client_id'],
                'luminaire_position_id' => $context['luminaire_position_id'],
                'assigned_employee_id' => $assignedEmployeeId,
                'assigned_by_user_id' => $assignedEmployeeId ? $userId : null,
                'assigned_at' => $assignedEmployeeId ? now() : null,
                'status' => $assignedEmployeeId
                    ? MaintenanceWorkOrderStatus::ASSIGNED
                    : MaintenanceWorkOrderStatus::PLANNED,
                'source' => $data['source'] ?? 'backoffice',
            ]);

            $order = FoMaintenanceWorkOrder::query()->create($data);
            $this->recordEvent(
                $order,
                MaintenanceWorkOrderEventType::CREATED,
                $userId,
                null,
                MaintenanceWorkOrderStatus::PLANNED,
                null,
                $assignedEmployeeId,
            );

            if ($assignedEmployeeId) {
                $this->recordEvent(
                    $order,
                    MaintenanceWorkOrderEventType::ASSIGNED,
                    $userId,
                    MaintenanceWorkOrderStatus::PLANNED,
                    MaintenanceWorkOrderStatus::ASSIGNED,
                    null,
                    $assignedEmployeeId,
                );
            }

            if ($recurrenceUnit) {
                $nextDue = $this->advance(Carbon::parse($order->scheduled_for), $recurrenceUnit, $recurrenceInterval);
                $plan = FoMaintenancePlan::query()->create([
                    'created_by_user_id' => $userId,
                    'fo_maintenance_type_id' => $order->fo_maintenance_type_id,
                    'maintainable_type' => $order->maintainable_type,
                    'maintainable_id' => $order->maintainable_id,
                    'luminaire_position_id' => $order->luminaire_position_id,
                    'client_id' => $order->client_id,
                    'assigned_employee_id' => $order->assigned_employee_id,
                    'recurrence_unit' => $recurrenceUnit,
                    'recurrence_interval' => $recurrenceInterval,
                    'next_due_at' => $nextDue,
                    'instructions' => $order->instructions,
                    'is_active' => true,
                ]);
                $order->update(['maintenance_plan_id' => $plan->id]);
            }

            return $order->fresh(['assignedBy']);
        });

        if ($assignedEmployeeId) {
            $this->notifications->assignmentChanged($order, null, $assignedEmployeeId);
        }

        return $order;
    }

    public function updatePlanning(FoMaintenanceWorkOrder $order, array $data, int $userId): FoMaintenanceWorkOrder
    {
        // CLA-896: see create().
        $data = FieldOpsDateTime::normalize($data, ['scheduled_for', 'due_at']);

        // See create() above: normalize the Select-derived employee id back to
        // string before it reaches strictly-typed code or gets compared/persisted.
        // Only the fields sent change (CLA-866): an omitted assigned_employee_id keeps the
        // current assignee, an explicit null unassigns. Filament always sends the key.
        $assigneeSent = array_key_exists('assigned_employee_id', $data);
        $requestedEmployeeId = isset($data['assigned_employee_id']) ? (string) $data['assigned_employee_id'] : null;
        if ($assigneeSent) {
            $this->assertAssignableEmployee($requestedEmployeeId);
        }

        [$updated, $previousEmployeeId, $newEmployeeId] = DB::transaction(function () use ($order, $data, $userId, $assigneeSent, $requestedEmployeeId): array {
            $locked = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($locked->status, [MaintenanceWorkOrderStatus::PLANNED, MaintenanceWorkOrderStatus::ASSIGNED], true)) {
                throw ValidationException::withMessages([
                    'status' => __('fieldops::resource.work_orders.validation.cannot_edit'),
                ]);
            }

            $previousEmployeeId = $locked->assigned_employee_id;
            $newEmployeeId = $assigneeSent ? $requestedEmployeeId : $previousEmployeeId;
            $previousStatus = $locked->status;
            $assignmentChanged = $previousEmployeeId !== $newEmployeeId;
            $nextStatus = $newEmployeeId
                ? MaintenanceWorkOrderStatus::ASSIGNED
                : MaintenanceWorkOrderStatus::PLANNED;
            $changes = Arr::only($data, [
                'fo_maintenance_type_id', 'assigned_employee_id', 'scheduled_for', 'due_at',
                'priority', 'problem_description', 'instructions',
            ]);
            $changes['assigned_employee_id'] = $newEmployeeId;
            $changes['status'] = $nextStatus;

            if ($assignmentChanged) {
                $changes['assigned_by_user_id'] = $newEmployeeId ? $userId : null;
                $changes['assigned_at'] = $newEmployeeId ? now() : null;
            }

            $locked->update($changes);

            if ($assignmentChanged) {
                $event = match (true) {
                    $previousEmployeeId === null => MaintenanceWorkOrderEventType::ASSIGNED,
                    $newEmployeeId === null => MaintenanceWorkOrderEventType::UNASSIGNED,
                    default => MaintenanceWorkOrderEventType::REASSIGNED,
                };
                $this->recordEvent(
                    $locked,
                    $event,
                    $userId,
                    $previousStatus,
                    $nextStatus,
                    $previousEmployeeId,
                    $newEmployeeId,
                );
            }

            return [$locked->fresh(['assignedBy']), $previousEmployeeId, $newEmployeeId];
        });

        if ($previousEmployeeId !== $newEmployeeId) {
            $this->notifications->assignmentChanged($updated, $previousEmployeeId, $newEmployeeId);
        }

        return $updated;
    }

    /**
     * Lets the backoffice correct/complete the field report (root_cause, solution_applied,
     * completion_notes, completion_details) while the order is awaiting_validation — before
     * validating/closing it. Deliberately separate from updatePlanning(): different fields,
     * different allowed status, and editing here never touches assignment/scheduling.
     */
    public function updateReview(FoMaintenanceWorkOrder $order, array $data, int $userId): FoMaintenanceWorkOrder
    {
        return DB::transaction(function () use ($order, $data, $userId): FoMaintenanceWorkOrder {
            $locked = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== MaintenanceWorkOrderStatus::AWAITING_VALIDATION) {
                throw ValidationException::withMessages([
                    'status' => __('fieldops::resource.work_orders.validation.cannot_review'),
                ]);
            }

            $locked->update(Arr::only($data, [
                'root_cause', 'solution_applied', 'completion_notes', 'completion_details',
            ]));

            $this->recordEvent($locked, MaintenanceWorkOrderEventType::REVIEWED, $userId, $locked->status, $locked->status);

            return $locked->fresh();
        });
    }

    /**
     * Creates the order of every active plan whose visit falls inside its lead window (CLA-875):
     * `next_due_at <= now + min(lead_days, one cycle of the plan)`, where the cycle is the shorter of the gap
     * forward to the following cycle and back to the previous one. A future `next_due_at` becomes the
     * order's `scheduled_for` (so the visit can be announced); a missed one yields a single catch-up
     * order dated now, and the plan jumps to its first future cycle. Returns the number of plans
     * generated, or that would be generated on a dry run.
     */
    public function generateDueOrders(bool $dryRun = false): int
    {
        $now = now();
        $leadDays = $this->maintenanceLeadDays();

        $plans = FoMaintenancePlan::query()
            ->where('is_active', true)
            // The widest possible window; the per-plan cycle cap is applied below.
            ->where('next_due_at', '<=', $now->copy()->addDays($leadDays))
            // Archived terrains receive no new work; the plan stays untouched and is picked up again if restored.
            ->where(function (Builder $query): void {
                $query->where('maintainable_type', '!=', Terrain::class)
                    ->orWhereIn('maintainable_id', Terrain::query()->notArchived()->select('id'));
            })
            ->orderBy('next_due_at')
            ->get()
            ->filter(fn (FoMaintenancePlan $plan): bool => $this->isInsideLeadWindow($plan, $now, $leadDays))
            ->values();

        if ($dryRun) {
            return $plans->count();
        }

        $createdOrders = [];

        foreach ($plans as $plan) {
            $created = DB::transaction(function () use ($plan, $now, $leadDays): ?FoMaintenanceWorkOrder {
                $locked = FoMaintenancePlan::query()->lockForUpdate()->findOrFail($plan->id);
                if (! $locked->is_active || ! $this->isInsideLeadWindow($locked, $now, $leadDays)) {
                    return null;
                }

                $assignedEmployeeId = $this->notifications->activeUserForEmployee($locked->assigned_employee_id)
                    ? $locked->assigned_employee_id
                    : null;
                $order = FoMaintenanceWorkOrder::query()->create([
                    'created_by_user_id' => $locked->created_by_user_id,
                    'maintenance_plan_id' => $locked->id,
                    'fo_maintenance_type_id' => $locked->fo_maintenance_type_id,
                    'maintainable_type' => $locked->maintainable_type,
                    'maintainable_id' => $locked->maintainable_id,
                    'luminaire_position_id' => $locked->luminaire_position_id,
                    'client_id' => $locked->client_id,
                    'assigned_employee_id' => $assignedEmployeeId,
                    'assigned_by_user_id' => $assignedEmployeeId ? $locked->created_by_user_id : null,
                    'assigned_at' => $assignedEmployeeId ? now() : null,
                    'status' => $assignedEmployeeId ? MaintenanceWorkOrderStatus::ASSIGNED : MaintenanceWorkOrderStatus::PLANNED,
                    'priority' => 'medium',
                    'source' => 'maintenance_plan',
                    // A future cycle keeps its visit date; a missed one is dated now (one catch-up order).
                    'scheduled_for' => $locked->next_due_at->gt($now) ? $locked->next_due_at : $now->copy(),
                    'instructions' => $locked->instructions,
                ]);

                $locked->update([
                    'next_due_at' => $this->firstFutureCycle($locked->next_due_at, $locked->recurrence_unit, $locked->recurrence_interval, $now),
                ]);

                $this->recordEvent(
                    $order,
                    MaintenanceWorkOrderEventType::CREATED,
                    $locked->created_by_user_id,
                    null,
                    MaintenanceWorkOrderStatus::PLANNED,
                    null,
                    $assignedEmployeeId,
                    ['maintenance_plan_id' => $locked->id],
                );

                if ($assignedEmployeeId) {
                    $this->recordEvent(
                        $order,
                        MaintenanceWorkOrderEventType::ASSIGNED,
                        $locked->created_by_user_id,
                        MaintenanceWorkOrderStatus::PLANNED,
                        MaintenanceWorkOrderStatus::ASSIGNED,
                        null,
                        $assignedEmployeeId,
                    );
                }

                return $order->fresh(['assignedBy']);
            });

            if ($created) {
                $createdOrders[] = $created;
            }
        }

        foreach ($createdOrders as $createdOrder) {
            if ($createdOrder->assigned_employee_id) {
                $this->notifications->assignmentChanged($createdOrder, null, $createdOrder->assigned_employee_id);
            }
        }

        return count($createdOrders);
    }

    public function start(FoMaintenanceWorkOrder $order, int $userId): FoMaintenanceWorkOrder
    {
        return DB::transaction(function () use ($order, $userId): FoMaintenanceWorkOrder {
            $order = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, [MaintenanceWorkOrderStatus::PLANNED, MaintenanceWorkOrderStatus::ASSIGNED], true)) {
                throw ValidationException::withMessages(['status' => __('fieldops::resource.work_orders.validation.cannot_start')]);
            }

            $fromStatus = $order->status;
            $order->update([
                'status' => MaintenanceWorkOrderStatus::IN_PROGRESS,
                'started_at' => now(),
                'started_by_user_id' => $userId,
            ]);
            $this->recordEvent($order, MaintenanceWorkOrderEventType::STARTED, $userId, $fromStatus, MaintenanceWorkOrderStatus::IN_PROGRESS);
            app(MaintenanceRequestService::class)->markInProgress($order);

            return $order->fresh();
        });
    }

    public function submit(FoMaintenanceWorkOrder $order, array $data, int $userId): FoMaintenanceWorkOrder
    {
        $order = DB::transaction(function () use ($order, $data, $userId): FoMaintenanceWorkOrder {
            $order = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status !== MaintenanceWorkOrderStatus::IN_PROGRESS) {
                throw ValidationException::withMessages(['status' => __('fieldops::resource.work_orders.validation.cannot_submit')]);
            }

            $completedAt = FieldOpsDateTime::parse($data['completed_at'] ?? now());
            if ($order->started_at && $completedAt->lt($order->started_at)) {
                throw ValidationException::withMessages(['completed_at' => __('fieldops::resource.work_orders.validation.completion_before_start')]);
            }

            $order->update(array_merge($data, [
                'status' => MaintenanceWorkOrderStatus::AWAITING_VALIDATION,
                'submitted_at' => now(),
                'completed_at' => $completedAt,
                'completed_by_user_id' => $userId,
            ]));
            $this->recordEvent($order, MaintenanceWorkOrderEventType::SUBMITTED, $userId, MaintenanceWorkOrderStatus::IN_PROGRESS, MaintenanceWorkOrderStatus::AWAITING_VALIDATION);

            return $order->fresh(['assignedBy']);
        });

        $this->notifications->submitted($order);

        return $order;
    }

    public function returnForCorrection(FoMaintenanceWorkOrder $order, int $userId, string $reason): FoMaintenanceWorkOrder
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['return_reason' => __('fieldops::resource.work_orders.validation.return_reason')]);
        }

        $order = DB::transaction(function () use ($order, $userId, $reason): FoMaintenanceWorkOrder {
            $order = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status !== MaintenanceWorkOrderStatus::AWAITING_VALIDATION) {
                throw ValidationException::withMessages(['status' => __('fieldops::resource.work_orders.validation.cannot_return')]);
            }

            $order->update([
                'status' => MaintenanceWorkOrderStatus::IN_PROGRESS,
                'returned_at' => now(),
                'returned_by_user_id' => $userId,
                'return_reason' => $reason,
            ]);
            $this->recordEvent(
                $order,
                MaintenanceWorkOrderEventType::RETURNED,
                $userId,
                MaintenanceWorkOrderStatus::AWAITING_VALIDATION,
                MaintenanceWorkOrderStatus::IN_PROGRESS,
                data: ['reason' => $reason],
            );

            return $order->fresh(['assignedBy']);
        });

        $this->notifications->returned($order, $reason);

        return $order;
    }

    public function close(FoMaintenanceWorkOrder $order, int $userId, ?string $overrideReason = null): FoMaintenanceWorkOrder
    {
        $closed = DB::transaction(fn () => $this->closeCore($order, $userId, $overrideReason));

        $this->notifications->completed($closed);
        if ($closed->serviceRequest?->reporter) {
            $closed->serviceRequest->reporter->notify(new ClientRequestNotification($closed->serviceRequest, 'resolved'));
        }

        return $closed;
    }

    /**
     * Creates a work order self-assigned to the requester's own employee record and closes it in
     * the same transaction — no separate start/submit/validate actors. Used by the "execute now"
     * endpoint (a project_manager/admin who fixes something on the spot and registers it
     * immediately, as opposed to assigning it to a technician for later execution via create()).
     *
     * Logs the full CREATED→ASSIGNED→STARTED→SUBMITTED→OVERRIDDEN event chain at the same instant
     * so the audit trail reads the same shape as a normal order's history, just compressed in
     * time — no new event type needed. No notifications fire: the executor is the assigner, the
     * assignee, and the closer all at once, so "assignment changed"/"completed" would just notify
     * themselves about their own action.
     */
    public function createAndClose(array $data, int $userId, string $employeeId): FoMaintenanceWorkOrder
    {
        return DB::transaction(function () use ($data, $userId, $employeeId): FoMaintenanceWorkOrder {
            $context = $this->context->resolve($data['maintainable_type'], (int) $data['maintainable_id']);
            MaintainableType::assertAcceptsNewWork($context['equipment']);
            $now = now();

            $order = FoMaintenanceWorkOrder::query()->create([
                'created_by_user_id' => $userId,
                'client_id' => $context['client_id'],
                'luminaire_position_id' => $context['luminaire_position_id'],
                'maintainable_type' => $data['maintainable_type'],
                'maintainable_id' => $data['maintainable_id'],
                'fo_maintenance_type_id' => $data['fo_maintenance_type_id'],
                'assigned_employee_id' => $employeeId,
                'assigned_by_user_id' => $userId,
                'assigned_at' => $now,
                'status' => MaintenanceWorkOrderStatus::IN_PROGRESS,
                'priority' => $data['priority'],
                'scheduled_for' => $now,
                'problem_description' => $data['problem_description'] ?? null,
                'root_cause' => $data['root_cause'] ?? null,
                'solution_applied' => $data['solution_applied'],
                'completion_notes' => $data['completion_notes'] ?? null,
                'completion_details' => $data['completion_details'] ?? null,
                'started_at' => $now,
                'started_by_user_id' => $userId,
                'submitted_at' => $now,
                'completed_at' => $now,
                'completed_by_user_id' => $userId,
                'source' => 'field_self_execution',
            ]);

            $this->recordEvent($order, MaintenanceWorkOrderEventType::CREATED, $userId, null, MaintenanceWorkOrderStatus::PLANNED, null, $employeeId);
            $this->recordEvent($order, MaintenanceWorkOrderEventType::ASSIGNED, $userId, MaintenanceWorkOrderStatus::PLANNED, MaintenanceWorkOrderStatus::ASSIGNED, null, $employeeId);
            $this->recordEvent($order, MaintenanceWorkOrderEventType::STARTED, $userId, MaintenanceWorkOrderStatus::ASSIGNED, MaintenanceWorkOrderStatus::IN_PROGRESS);
            // Logged for a complete audit narrative even though the order's live status never
            // actually sits in AWAITING_VALIDATION — it goes IN_PROGRESS straight to COMPLETED via
            // closeCore()'s override branch below, since there's no separate reviewer here.
            $this->recordEvent($order, MaintenanceWorkOrderEventType::SUBMITTED, $userId, MaintenanceWorkOrderStatus::IN_PROGRESS, MaintenanceWorkOrderStatus::AWAITING_VALIDATION);

            // Intentionally left at IN_PROGRESS (not AWAITING_VALIDATION) so closeCore() takes its
            // override branch — creator and closer being the same person, with no separate
            // submission/validation actors, is exactly what "override" means here.
            return $this->closeCore(
                $order->fresh(),
                $userId,
                __('fieldops::resource.work_orders.self_execution_reason'),
            );
        });
    }

    private function closeCore(FoMaintenanceWorkOrder $order, int $userId, ?string $overrideReason): FoMaintenanceWorkOrder
    {
        $order = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);
        $override = $order->status !== MaintenanceWorkOrderStatus::AWAITING_VALIDATION;

        if ($order->status === MaintenanceWorkOrderStatus::COMPLETED || $order->maintenance_record_id) {
            throw ValidationException::withMessages(['status' => __('fieldops::resource.work_orders.validation.already_closed')]);
        }
        if ($order->status === MaintenanceWorkOrderStatus::CANCELLED) {
            throw ValidationException::withMessages(['status' => __('fieldops::resource.work_orders.validation.cancelled')]);
        }
        if ($override && blank($overrideReason)) {
            throw ValidationException::withMessages(['override_reason' => __('fieldops::resource.work_orders.validation.override_reason')]);
        }

        $fromStatus = $order->status;
        $completedAt = $order->completed_at ?? now();
        $type = FoMaintenanceType::query()->findOrFail($order->fo_maintenance_type_id);
        $details = $order->completion_details ?? [];
        if ($override) {
            $details['backoffice_override'] = true;
            $details['override_reason'] = $overrideReason;
        }
        $record = $order->maintainable->maintenanceRecords()->create([
            'created_by_user_id' => $userId,
            'fo_maintenance_type_id' => $order->fo_maintenance_type_id,
            'luminaire_position_id' => $order->luminaire_position_id,
            'employee_id' => $order->assigned_employee_id,
            'client_id' => $order->client_id,
            'maintenance_at' => $completedAt,
            'details' => $details ?: null,
            'notes' => $order->completion_notes,
            'problem_description' => $order->problem_description,
            'root_cause' => $order->root_cause,
            'solution_applied' => $order->solution_applied,
            'is_emergency' => $type->code === FoMaintenanceType::CODE_EMERGENCY,
            'problem_reported_at' => $order->problem_description ? $order->created_at : null,
            'problem_solved_at' => $order->problem_description ? $completedAt : null,
            'downtime_hours' => $order->problem_description ? $order->created_at->diffInMinutes($completedAt, true) / 60 : null,
            'priority' => $order->priority,
        ]);

        $order->update([
            'status' => MaintenanceWorkOrderStatus::COMPLETED,
            'completed_at' => $completedAt,
            'validated_at' => now(),
            'validated_by_user_id' => $userId,
            'override_reason' => $override ? $overrideReason : null,
            'maintenance_record_id' => $record->id,
        ]);
        app(MaintenanceRequestService::class)->resolveFromWorkOrder(
            $order,
            $order->solution_applied ?: $order->completion_notes ?: 'The maintenance work has been completed.',
        );
        $this->recordEvent(
            $order,
            $override ? MaintenanceWorkOrderEventType::OVERRIDDEN : MaintenanceWorkOrderEventType::VALIDATED,
            $userId,
            $fromStatus,
            MaintenanceWorkOrderStatus::COMPLETED,
            data: $override ? ['reason' => $overrideReason] : null,
        );

        return $order->fresh(['maintenanceRecord', 'assignedBy', 'serviceRequest.reporter']);
    }

    /**
     * Cancels the order (CLA-902, 022 F1). $reason is the INTERNAL reason: it stays on the order
     * (`cancellation_reason`, event data) and, when the order comes from a client request, as an
     * internal message of that request; it is never shown to the client. $clientMessage is the
     * optional text for the client: it is the only thing the request's `public_response`, its
     * public status message and the client notification carry. When it is blank the client
     * receives a neutral text in their language (see MaintenanceRequestService::rejectFromWorkOrder()).
     * An order without a request has no client: $clientMessage is then ignored.
     */
    public function cancel(FoMaintenanceWorkOrder $order, int $userId, string $reason, ?string $clientMessage = null): FoMaintenanceWorkOrder
    {
        $order = DB::transaction(function () use ($order, $userId, $reason, $clientMessage): FoMaintenanceWorkOrder {
            $order = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($order->status, [MaintenanceWorkOrderStatus::COMPLETED, MaintenanceWorkOrderStatus::CANCELLED], true)) {
                throw ValidationException::withMessages(['status' => __('fieldops::resource.work_orders.validation.cannot_cancel')]);
            }

            $fromStatus = $order->status;
            $order->update([
                'status' => MaintenanceWorkOrderStatus::CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $userId,
                'cancellation_reason' => $reason,
            ]);
            app(MaintenanceRequestService::class)->rejectFromWorkOrder($order, $clientMessage, $reason, $userId);
            $this->recordEvent(
                $order,
                MaintenanceWorkOrderEventType::CANCELLED,
                $userId,
                $fromStatus,
                MaintenanceWorkOrderStatus::CANCELLED,
                data: ['reason' => $reason],
            );

            return $order->fresh(['assignedBy', 'serviceRequest.reporter']);
        });

        $this->notifications->cancelled($order, $reason);
        if ($order->serviceRequest?->reporter) {
            $order->serviceRequest->reporter->notify(new ClientRequestNotification($order->serviceRequest, 'updated'));
        }

        return $order;
    }

    /**
     * Whether the visit of $order can be announced to the client right now: an open order
     * (planned, assigned or in progress) whose `scheduled_for` is strictly after now (L57).
     * Who may announce it is decided by WorkOrderReportingService::canPlan().
     */
    public function canAnnounceVisit(FoMaintenanceWorkOrder $order): bool
    {
        return $this->visitNoticeProblem($order) === null;
    }

    /**
     * The manual client visit notice (CLA-866, S55, L61). The system never sends it on its own:
     * an admin or project manager triggers it, optionally with a message of their own. Sends
     * `planned` the first time and `rescheduled` (old and new date) when the previous notice of
     * this order was for another `scheduled_for`; sending again for the same date sends
     * `planned` again, as a reminder. Records a `client_notified` event with the sender.
     * Nothing is sent or recorded when the order or the client does not qualify (422).
     * The actor must pass WorkOrderReportingService::canPlan (admin, or project manager with the
     * order's client in scope), else AuthorizationException (403) before anything else happens.
     *
     * @return array{sent_at: Carbon, scheduled_for: Carbon, recipients_count: int}
     */
    public function notifyClient(FoMaintenanceWorkOrder $order, User $actor, ?string $message = null): array
    {
        // Defense in depth: the FormRequest and Filament's visible() check this too, but the
        // service never relies on its callers. Refused before any validation, send or event.
        if (! app(WorkOrderReportingService::class)->canPlan($actor, $order)) {
            throw new AuthorizationException;
        }

        $message = filled($message) ? trim((string) $message) : null;
        $userId = $actor->getKey();

        return DB::transaction(function () use ($order, $userId, $message): array {
            $locked = FoMaintenanceWorkOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($problem = $this->visitNoticeProblem($locked)) {
                throw ValidationException::withMessages($problem);
            }

            $recipients = $locked->client_id
                ? $this->notifications->clientVisitRecipients((int) $locked->client_id)
                : new Collection;
            if ($recipients->isEmpty()) {
                throw ValidationException::withMessages([
                    'client' => __('fieldops::resource.work_orders.validation.notice_no_contacts'),
                ]);
            }

            $previous = $this->lastNoticedDate($locked);
            $previous = $previous && ! $previous->equalTo($locked->scheduled_for) ? $previous : null;
            $this->notifications->clientVisitNotice($locked, $recipients, $previous, $message);

            $sentAt = now();
            // Events already keep free text (return and cancellation reasons), so the message
            // is kept too: it records exactly what the client was told.
            $this->recordEvent(
                $locked,
                MaintenanceWorkOrderEventType::CLIENT_NOTIFIED,
                $userId,
                $locked->status,
                $locked->status,
                data: [
                    'scheduled_for' => $locked->scheduled_for->toIso8601String(),
                    'recipients_count' => $recipients->count(),
                    'has_message' => $message !== null,
                    'message' => $message,
                ],
            );

            return [
                'sent_at' => $sentAt,
                'scheduled_for' => $locked->scheduled_for,
                'recipients_count' => $recipients->count(),
            ];
        });
    }

    /** @return array<string, string>|null the validation errors (field => message), null when the visit can be announced */
    private function visitNoticeProblem(FoMaintenanceWorkOrder $order): ?array
    {
        if (! in_array($order->status, [
            MaintenanceWorkOrderStatus::PLANNED,
            MaintenanceWorkOrderStatus::ASSIGNED,
            MaintenanceWorkOrderStatus::IN_PROGRESS,
        ], true)) {
            return ['status' => __('fieldops::resource.work_orders.validation.notice_status')];
        }

        if ($order->scheduled_for === null || ! $order->scheduled_for->greaterThan(now())) {
            return ['scheduled_for' => __('fieldops::resource.work_orders.validation.notice_date_past')];
        }

        return null;
    }

    /** The `scheduled_for` of the latest notice sent for $order, if any. */
    private function lastNoticedDate(FoMaintenanceWorkOrder $order): ?Carbon
    {
        $last = $order->events()
            ->where('event_type', MaintenanceWorkOrderEventType::CLIENT_NOTIFIED->value)
            ->reorder('id', 'desc')
            ->first();

        return filled($last?->data['scheduled_for'] ?? null) ? Carbon::parse($last->data['scheduled_for']) : null;
    }

    /**
     * Employees offered for assignment: active employees (same `fl_active` filter as the
     * Filament work-order form) with an active application user (the rule of
     * assertAssignableEmployee(), built from the same notification-service query).
     * Assigning by id stays governed by assertAssignableEmployee() alone.
     *
     * @return Collection<int, Employee>
     */
    public function assignableEmployees(): Collection
    {
        return Employee::query()
            ->where('fl_active', true)
            ->whereIn('id', $this->notifications->assignableEmployeeIds())
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function assertAssignableEmployee(?string $employeeId): void
    {
        if ($employeeId && ! $this->notifications->activeUserForEmployee($employeeId)) {
            throw ValidationException::withMessages([
                'assigned_employee_id' => __('fieldops::resource.work_orders.validation.assignee_requires_user'),
            ]);
        }
    }

    private function recordEvent(
        FoMaintenanceWorkOrder $order,
        MaintenanceWorkOrderEventType $event,
        ?int $actorUserId,
        MaintenanceWorkOrderStatus|string|null $fromStatus = null,
        MaintenanceWorkOrderStatus|string|null $toStatus = null,
        ?string $fromEmployeeId = null,
        ?string $toEmployeeId = null,
        ?array $data = null,
    ): void {
        $order->events()->create([
            'event_type' => $event,
            'actor_user_id' => $actorUserId,
            'from_status' => $fromStatus instanceof MaintenanceWorkOrderStatus ? $fromStatus->value : $fromStatus,
            'to_status' => $toStatus instanceof MaintenanceWorkOrderStatus ? $toStatus->value : $toStatus,
            'from_assigned_employee_id' => $fromEmployeeId,
            'to_assigned_employee_id' => $toEmployeeId,
            'data' => $data,
            'occurred_at' => now(),
        ]);
    }

    /** Global lead window in days (`fieldops.maintenance_plans.lead_days`), never negative. */
    private function maintenanceLeadDays(): int
    {
        return max(0, (int) config('fieldops.maintenance_plans.lead_days', 14));
    }

    /**
     * A plan is generated when `next_due_at <= now + min(lead_days, forward gap, backward gap)`: the gap
     * forward is the distance to the following cycle, the gap backward the distance from the previous one
     * (`next_due_at` stepped back one interval). Capping with both guarantees that when the order of
     * cycle N is created, the order of cycle N-1 is no longer in the future, whatever the length of the
     * cycles (a 23-hour day at the spring DST change, a 28-day February with a wide lead window).
     */
    private function isInsideLeadWindow(FoMaintenancePlan $plan, Carbon $now, int $leadDays): bool
    {
        $due = $plan->next_due_at;
        $forwardSeconds = $this->advance($due, $plan->recurrence_unit, $plan->recurrence_interval)->getTimestamp() - $due->getTimestamp();
        $backwardSeconds = $due->getTimestamp() - $this->retreat($due, $plan->recurrence_unit, $plan->recurrence_interval)->getTimestamp();
        $windowEnd = min(
            $now->copy()->addDays($leadDays)->getTimestamp(),
            $now->getTimestamp() + min($forwardSeconds, $backwardSeconds),
        );

        return $due->getTimestamp() <= $windowEnd;
    }

    /**
     * The first cycle after `$due` that is strictly after `$now`. Only a catch-up (a `$due` that is not
     * in the future) skips cycles; those steps are computed from `$due`, so skipping never drifts the day
     * of the month (Jan 31 → Feb 28 → Mar 31). The normal path is a single `advance()` and keeps the day it
     * reached (Jan 31 → Feb 28 → Mar 28).
     */
    private function firstFutureCycle(Carbon $due, string $unit, int $interval, Carbon $now): Carbon
    {
        $next = $this->advance($due, $unit, $interval);

        for ($step = 2; $next->lte($now) && $interval > 0; $step++) {
            $next = $this->advance($due, $unit, $interval * $step);
        }

        return $next;
    }

    /** The inverse of advance(): the date one interval earlier. */
    private function retreat(Carbon $date, string $unit, int $interval): Carbon
    {
        return match ($unit) {
            'days' => $date->copy()->subDays($interval),
            'weeks' => $date->copy()->subWeeks($interval),
            'months' => $date->copy()->subMonthsNoOverflow($interval),
            'years' => $date->copy()->subYearsNoOverflow($interval),
            default => throw ValidationException::withMessages(['recurrence_unit' => __('fieldops::resource.work_orders.validation.invalid_recurrence')]),
        };
    }

    private function advance(Carbon $date, string $unit, int $interval): Carbon
    {
        return match ($unit) {
            'days' => $date->copy()->addDays($interval),
            'weeks' => $date->copy()->addWeeks($interval),
            'months' => $date->copy()->addMonthsNoOverflow($interval),
            'years' => $date->copy()->addYearsNoOverflow($interval),
            default => throw ValidationException::withMessages(['recurrence_unit' => __('fieldops::resource.work_orders.validation.invalid_recurrence')]),
        };
    }
}
