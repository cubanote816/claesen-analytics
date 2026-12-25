<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\FieldOps\Models\FoMaintenanceWorkOrder;
use Modules\FieldOps\Services\WorkOrderReportingService;

class ReturnMaintenanceWorkOrderRequest extends FormRequest
{
    /**
     * Admins, and project managers for the orders in their client scope (CLA-866).
     */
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
            'return_reason' => ['required', 'string', 'max:4000'],
        ];
    }
}
