<?php

declare(strict_types=1);

namespace Modules\FieldOps\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Notifications\WorkOrderOperationalNotification;
use Modules\FieldOps\Notifications\WorkOrderVisitScheduledNotification;

class WorkOrderNotificationService
{
    public function assignmentChanged(
        FoMaintenanceWorkOrder $order,
        ?string $previousEmployeeId,
        ?string $newEmployeeId,
    ): void {
        if ($previousEmployeeId && $previousEmployeeId !== $newEmployeeId) {
            $this->notifyEmployee($previousEmployeeId, $order, 'reassigned_away', 'worker');
        }

        if ($newEmployeeId && $newEmployeeId !== $previousEmployeeId) {
            $this->notifyEmployee(
                $newEmployeeId,
                $order,
                $previousEmployeeId ? 'reassigned' : 'assigned',
                'worker',
            );
        }
    }

    public function submitted(FoMaintenanceWorkOrder $order): void
    {
        $this->notifyAssigner($order, 'submitted');
    }

    public function returned(FoMaintenanceWorkOrder $order, string $reason): void
    {
        if ($order->assigned_employee_id) {
            $this->notifyEmployee($order->assigned_employee_id, $order, 'returned', 'worker', $reason);
        }
    }

    public function completed(FoMaintenanceWorkOrder $order): void
    {
        $this->notifyAssigner($order, 'completed');
    }

    public function cancelled(FoMaintenanceWorkOrder $order, string $reason): void
    {
        $this->notifyAssigner($order, 'cancelled', $reason);
    }

    /**
     * Sends the visit notice a planner triggered by hand (CLA-866, S55) to the given contacts:
     * `planned`, or `rescheduled` (old and new date) when $previousScheduledFor is set. The
     * caller validates the order and the recipients; the optional message is the planner's own.
     *
     * @param  iterable<User>  $recipients
     */
    public function clientVisitNotice(
        FoMaintenanceWorkOrder $order,
        iterable $recipients,
        ?Carbon $previousScheduledFor = null,
        ?string $message = null,
    ): void {
        $event = $previousScheduledFor
            ? WorkOrderVisitScheduledNotification::RESCHEDULED
            : WorkOrderVisitScheduledNotification::PLANNED;

        foreach ($recipients as $contact) {
            $contact->notify(new WorkOrderVisitScheduledNotification($order, $event, $previousScheduledFor, $message));
        }
    }

    /**
     * Contacts of a client who may be told about its visits: users linked through `fo_client_user`
     * with an active pivot that can view, themselves active and holding the `client` role. The
     * technicians assigned to the client (B2) share that table but are not contacts. One query.
     *
     * @return Collection<int, User>
     */
    public function clientVisitRecipients(int $clientId): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'client'))
            ->whereIn('id', DB::table('fo_client_user')
                ->where('fo_client_id', $clientId)
                ->where('is_active', true)
                ->where('can_view', true)
                ->select('user_id'))
            ->get();
    }

    public function activeUserForEmployee(?string $employeeId): ?User
    {
        if (! $employeeId) {
            return null;
        }

        return $this->activeLinkedUsers()->where('employee_id', $employeeId)->first();
    }

    /**
     * Subquery of the employee ids that have an active application user. This is the
     * assignment rule of activeUserForEmployee() in set form, so the list of assignable
     * employees and the check on assignment can never disagree.
     */
    public function assignableEmployeeIds(): Builder
    {
        return $this->activeLinkedUsers()->select('employee_id');
    }

    /** @return Builder<User> */
    private function activeLinkedUsers(): Builder
    {
        return User::query()->where('is_active', true)->whereNotNull('employee_id');
    }

    private function notifyEmployee(
        string $employeeId,
        FoMaintenanceWorkOrder $order,
        string $event,
        string $audience,
        ?string $reason = null,
    ): void {
        $user = $this->activeUserForEmployee($employeeId);

        if ($user) {
            $this->notify($user, $order, $event, $audience, $reason);
        }
    }

    private function notifyAssigner(FoMaintenanceWorkOrder $order, string $event, ?string $reason = null): void
    {
        $user = $order->assigned_by_user_id
            ? User::query()->whereKey($order->assigned_by_user_id)->where('is_active', true)->first()
            : null;

        if ($user) {
            $this->notify($user, $order, $event, 'backoffice', $reason);
        }
    }

    private function notify(
        User $user,
        FoMaintenanceWorkOrder $order,
        string $event,
        string $audience,
        ?string $reason,
    ): void {
        $notification = (new WorkOrderOperationalNotification($order, $event, $audience, $reason))
            ->locale(in_array($user->language, ['nl', 'en'], true) ? $user->language : 'en');

        $user->notify($notification);
    }
}
