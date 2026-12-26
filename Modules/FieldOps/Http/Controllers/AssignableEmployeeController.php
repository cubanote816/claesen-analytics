<?php

declare(strict_types=1);

namespace Modules\FieldOps\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\FieldOps\Http\Resources\AssignableEmployeeResource;
use Modules\FieldOps\Services\FieldOpsTenantService;
use Modules\FieldOps\Services\MaintenanceWorkOrderService;

/**
 * `GET /assignable-employees` (CLA-866, S54): the employees a planner can assign work to,
 * i.e. exactly those MaintenanceWorkOrderService::assertAssignableEmployee() accepts.
 */
class AssignableEmployeeController extends Controller
{
    public function __construct(
        private readonly FieldOpsTenantService $tenants,
        private readonly MaintenanceWorkOrderService $workOrders,
    ) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->tenants->isBackofficePlanner($request->user()), 403);

        return response()->json([
            'success' => true,
            'data' => AssignableEmployeeResource::collection($this->workOrders->assignableEmployees()),
        ]);
    }
}
