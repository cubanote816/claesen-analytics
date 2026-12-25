<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Services\WorkOrderReportingService;

/**
 * `POST /maintenance-work-orders/{workOrder}/notify-client` (CLA-866, S55, L61). Admins, and
 * project managers for the orders in their client scope (same rule as planning: being the
 * assignee is not enough). The optional message is the sender's own text for the client.
 */
class NotifyClientMaintenanceWorkOrderRequest extends FormRequest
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
        return [
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
