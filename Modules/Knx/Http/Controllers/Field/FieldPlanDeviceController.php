<?php

declare(strict_types=1);

namespace Modules\Knx\Http\Controllers\Field;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Knx\Http\Resources\FieldPlanDeviceResource;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxEmployee;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Services\FieldPlanDeviceService;
use Modules\Knx\Services\FieldProjectService;

/**
 * KNX-68 (S3, S4, S5) — the field adds, rejects and restores plan devices one at a time:
 *
 *   POST  /field/projects/{code}/plans/{documentId}/devices?page=N                   201 / 200 replay
 *   PATCH /field/projects/{code}/plans/{documentId}/devices/{provisionalId}?page=N   200
 *
 * Scope first, exactly like the other field writes: the technician must be planned on the project
 * today (403; unknown project 404), and the document is resolved INSIDE the project (404).
 */
class FieldPlanDeviceController extends Controller
{
    public function __construct(
        private readonly FieldProjectService $projects,
        private readonly FieldPlanDeviceService $devices,
    ) {}

    public function store(Request $request, string $code, string $documentId): JsonResponse
    {
        $technician = $this->technician($request);
        $document = $this->document($technician, $code, $documentId);

        $input = $request->validate([
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'clientId' => ['required', 'string', 'max:64'],
            'type' => ['required', 'string', Rule::in(KnxPlanDevice::TYPES)],
            'nx' => ['required', 'numeric', 'between:0,1'],
            'ny' => ['required', 'numeric', 'between:0,1'],
            'label' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->devices->add($technician, $document, (int) ($input['page'] ?? 1), $input);

        return response()->json(
            FieldPlanDeviceResource::make($result['device'])->resolve($request),
            $result['created'] ? 201 : 200,
        );
    }

    public function update(Request $request, string $code, string $documentId, string $provisionalId): array
    {
        $technician = $this->technician($request);
        $document = $this->document($technician, $code, $documentId);

        $input = $request->validate([
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::in(['rejected', 'proposed'])],
        ]);

        $device = $this->devices->setStatus($technician, $document, (int) ($input['page'] ?? 1), $provisionalId, $input['status']);

        return FieldPlanDeviceResource::make($device)->resolve($request);
    }

    private function technician(Request $request): KnxEmployee
    {
        /** @var KnxEmployee $technician */
        $technician = $request->attributes->get('knx_employee');

        return $technician;
    }

    private function document(KnxEmployee $technician, string $code, string $documentId): KnxDocument
    {
        $project = $this->projects->resolveAuthorized($technician, $code);

        return KnxDocument::query()
            ->where('project_id', $project->getKey())
            ->findOrFail($documentId);
    }
}
