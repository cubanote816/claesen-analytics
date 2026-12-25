<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Services\WorkOrderReportingService;

/**
 * `PATCH /maintenance-work-orders/{workOrder}/planning` (CLA-866, S52). Admins, and project
 * managers for the orders in their client scope. Every field is optional and only the fields
 * sent change; an explicit `assigned_employee_id: null` unassigns.
 */
class UpdateMaintenanceWorkOrderPlanningRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');
        $user = $this->user();

        return $order instanceof FoMaintenanceWorkOrder
            && $user !== null
            && app(WorkOrderReportingService::class)->canPlan($user, $order);
    }

    public function rules(): array
    {
        $order = $this->route('workOrder');
        // A due date is compared with the new schedule, or with the stored one when it is not sent.
        $schedule = $this->has('scheduled_for')
            ? 'scheduled_for'
            : ($order instanceof FoMaintenanceWorkOrder ? $order->scheduled_for?->toDateTimeString() : null);

        return [
            'fo_maintenance_type_id' => ['sometimes', 'required', 'integer', 'exists:fo_maintenance_types,id'],
            'assigned_employee_id' => ['sometimes', 'nullable', 'string', 'exists:employees,id'],
            'scheduled_for' => ['sometimes', 'required', 'date'],
            'due_at' => array_filter(['sometimes', 'nullable', 'date', $schedule ? 'after_or_equal:'.$schedule : null]),
            'priority' => ['sometimes', 'required', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'problem_description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }
}
