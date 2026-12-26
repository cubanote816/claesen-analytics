<?php

declare(strict_types=1);

namespace Modules\Knx\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Knx\Http\Controllers\Concerns\ResolvesPlanDocument;
use Modules\Knx\Http\Resources\PlanDeviceResource;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxEmployee;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Models\KnxPlanDeviceSet;

/**
 * The KNX devices of one page of a plan revision (KNX-48, plano IA v2).
 *
 * Addressed like the markers and the clean profile: by project code and document id, with
 * the document resolved INSIDE the project and organization (anything else is a 404).
 * `PUT` updates the page's whole set in one transaction (a failing request changes nothing); it never
 * deletes a device (KNX-73): an office device the body omits becomes `rejected`.
 */
class PlanDeviceController extends Controller
{
    use ResolvesPlanDocument;

    public function show(Request $request, string $code, string $documentId): array
    {
        $validated = $request->validate(['page' => ['sometimes', 'nullable', 'integer', 'min:1']]);
        $document = $this->planDocument($code, $documentId);

        $page = (int) ($validated['page'] ?? 1);

        // The revision is read BEFORE the devices: a write in between makes the revision stale
        // (a later PUT gets a 409), never newer than the list it travels with.
        $revision = KnxPlanDeviceSet::revisionOf($document, $page);

        return ['devicesRevision' => $revision, 'devices' => $this->devices($document, $page)];
    }

    public function update(Request $request, string $code, string $documentId): JsonResponse|array
    {
        $document = $this->planDocument($code, $documentId);

        // KNX-68 — whole-set replace and the `field` rows of the page:
        //  - A `field` device is born in the field (never here). The PUT may resend one, matched by
        //    `provisionalId` on this document+page: it is updated in place (status, type, position,
        //    label) and KEEPS `source = field`, its `client_id` and its row; whatever `source` the
        //    body carries is ignored for it, and it never needs `symbolId`/`bbox` (always null).
        //  - A `field` row the PUT omits is KEPT: the office may not drop a field edit it has not seen
        //    (B4 adds the `baseRevision` guard on top of this; hiding is `status: rejected`).
        //  - `source: field` for any other device is a 422 (a PUT can never create or turn one into
        //    `field`); `ai`/`template`/`manual` rows are updated in place by `provisionalId` (KNX-73).
        //  - KNX-73: the PUT never deletes. An existing non-field device the body omits becomes
        //    `rejected` (hidden, recoverable) with the marker rule of a resent `rejected` one; resending
        //    the `provisionalId` of a rejected device revives it with the status sent.
        //  - A device reusing the `provisionalId` of a field row IS that resend (never a second row).
        //  - KNX-68 S5: `baseRevision` (optional) is the `devicesRevision` the client read. Inside the
        //    transaction the page's set row is locked; a different current revision is a 409 with the
        //    current set and NOTHING written. Every accepted PUT bumps the revision (also without
        //    `baseRevision`); a 422 happens before the transaction and never bumps it.
        //  - KNX-68 L18: `rejected_in_field` (read-only, never taken from the body) marks a device the
        //    field rejected. A resent device (same `provisionalId`) keeps it only while its status is
        //    still `rejected`; any other status clears it. A device the office creates never has it.
        //  - KNX-68 L32: `restored_in_field` (read-only too) marks a device the field restored; it keeps
        //    the device in the field model. A resent device keeps it only while still `proposed`.
        //  - `devices` must be a JSON ARRAY in the raw body. Laravel decodes JSON associatively, so
        //    `{}` would arrive as `[]` (and clear the page) and `{"0": {...}}` as a list; the raw
        //    body is checked first, so any JSON object there is a 422 on `devices` and writes nothing.
        //    (Non-JSON bodies are not a supported way to call this endpoint; they keep the rules below.)
        if ($request->isJson()) {
            $raw = json_decode($request->getContent());
            if (is_object($raw) && property_exists($raw, 'devices') && ! is_array($raw->devices)) {
                throw ValidationException::withMessages([
                    'devices' => __('validation.array', ['attribute' => 'devices']),
                ]);
            }
        }

        $page = (int) $request->input('page');
        $fieldIds = $page >= 1
            ? KnxPlanDevice::query()
                ->where('document_id', $document->getKey())
                ->where('page', $page)
                ->where('source', 'field')
                ->pluck('provisional_id')
                ->all()
            : [];
        $input = $request->input('devices');
        $input = is_array($input) ? $input : [];

        $rules = [
            'page' => ['required', 'integer', 'min:1'],
            'baseRevision' => ['sometimes', 'nullable', 'string', 'max:64'],
            'devices' => ['present', 'array', 'list', 'max:1000'],
            'devices.*.provisionalId' => ['required', 'string', 'regex:/^D\d{1,6}$/', 'distinct'],
            'devices.*.type' => ['required', 'string', Rule::in(KnxPlanDevice::TYPES)],
            'devices.*.nx' => ['required', 'numeric', 'between:0,1'],
            'devices.*.ny' => ['required', 'numeric', 'between:0,1'],
            'devices.*.bbox' => ['nullable', 'array:x,y,w,h'],
            'devices.*.bbox.x' => ['required_with:devices.*.bbox', 'numeric', 'between:0,1'],
            'devices.*.bbox.y' => ['required_with:devices.*.bbox', 'numeric', 'between:0,1'],
            'devices.*.bbox.w' => ['required_with:devices.*.bbox', 'numeric', 'between:0,1'],
            'devices.*.bbox.h' => ['required_with:devices.*.bbox', 'numeric', 'between:0,1'],
            'devices.*.rotationDeg' => ['nullable', 'numeric', 'between:-360,360'],
            'devices.*.symbolId' => ['nullable', 'string', 'regex:/^s\d{1,9}$/'],
            'devices.*.label' => ['nullable', 'string', 'max:255'],
            'devices.*.status' => ['required', 'string', Rule::in(KnxPlanDevice::STATUSES)],
            'devices.*.source' => ['sometimes', 'string', Rule::in(KnxPlanDevice::SOURCES)],
            'devices.*.doubts' => ['sometimes', 'array', 'max:20'],
            'devices.*.doubts.*' => ['string', 'max:200'],
            // A proposal of THIS document, never of another one.
            'devices.*.analysisId' => ['nullable', 'integer', Rule::exists('knx_plan_analyses', 'id')->where('document_id', $document->getKey())],
        ];
        foreach ($input as $index => $device) {
            if (! is_array($device) || ! is_int($index)) {
                continue;
            }
            $provisionalId = $device['provisionalId'] ?? null;
            $resendsField = is_string($provisionalId) && in_array($provisionalId, $fieldIds, true);
            $source = $device['source'] ?? 'ai'; // an explicit null is a 422 (no nullable rule)
            if ($source === 'ai' || $source === 'template') {
                // `ai`/`template` carry the PDF symbol; a resent field row has none.
                if (! $resendsField) {
                    $rules["devices.{$index}.symbolId"] = ['required', 'string', 'regex:/^s\d{1,9}$/'];
                    $rules["devices.{$index}.bbox"] = ['required', 'array:x,y,w,h'];
                }
            }
        }

        $validated = $request->validate($rules);

        $errors = [];
        foreach ($validated['devices'] as $index => $device) {
            $provisionalId = $device['provisionalId'];
            $isFieldRow = in_array($provisionalId, $fieldIds, true);
            if (($device['source'] ?? null) === 'field' && ! $isFieldRow) {
                $errors["devices.{$index}.source"] = __('knx::planning.plan_device_field_source');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var KnxEmployee $employee */
        $employee = $request->attributes->get('knx_employee');

        $baseRevision = $validated['baseRevision'] ?? null;

        $conflict = DB::transaction(function () use ($document, $employee, $page, $validated, $fieldIds, $baseRevision): ?array {
            $set = KnxPlanDeviceSet::lockFor($document, $page);
            if ($baseRevision !== null && $baseRevision !== $set->token()) {
                return ['devicesRevision' => $set->token(), 'devices' => $this->devices($document, $page)];
            }

            // KNX-68 (L26): classify against the field rows that exist UNDER the page lock. A field
            // POST may have committed a row between the pre-lock read (used only for validation, and
            // field rows are never removed by the office, so that list can only grow) and this lock;
            // a resent id that is now a field row is updated in place (L8), never inserted twice.
            $fieldIds = KnxPlanDevice::query()
                ->where('document_id', $document->getKey())
                ->where('page', $page)
                ->where('source', 'field')
                ->pluck('provisional_id')
                ->all();

            // The page's existing rows, read under the lock and keyed by `provisionalId` (the unique
            // key with document and page). Their markers (L18, L32) are read from the same rows.
            $existing = KnxPlanDevice::query()
                ->where('document_id', $document->getKey())
                ->where('page', $page)
                ->get()
                ->keyBy('provisional_id');

            $sent = [];
            foreach ($validated['devices'] as $device) {
                $provisionalId = $device['provisionalId'];
                $sent[$provisionalId] = true;
                $row = $existing->get($provisionalId);
                $isFieldRow = in_array($provisionalId, $fieldIds, true);
                $source = $device['source'] ?? 'ai';
                $hasSymbol = ! $isFieldRow && in_array($source, ['ai', 'template'], true);
                $attributes = [
                    'document_revision' => $document->revision,
                    'type' => $device['type'],
                    'nx' => (float) $device['nx'],
                    'ny' => (float) $device['ny'],
                    'bbox' => $hasSymbol ? array_map('floatval', [
                        'x' => $device['bbox']['x'], 'y' => $device['bbox']['y'],
                        'w' => $device['bbox']['w'], 'h' => $device['bbox']['h'],
                    ]) : null,
                    'rotation_deg' => isset($device['rotationDeg']) ? (float) $device['rotationDeg'] : null,
                    'symbol_id' => $hasSymbol ? $device['symbolId'] : null,
                    'label' => $device['label'] ?? null,
                    'status' => $device['status'],
                    'rejected_in_field' => $device['status'] === 'rejected' && $row?->rejected_in_field === true,
                    // L32: kept while the office resends it still `proposed`; cleared once the office decides.
                    'restored_in_field' => $device['status'] === 'proposed' && $row?->restored_in_field === true,
                    'doubts' => array_values($device['doubts'] ?? []),
                    'analysis_id' => isset($device['analysisId']) ? (int) $device['analysisId'] : null,
                    'updated_by_employee_id' => $employee->getKey(),
                ];

                if ($isFieldRow) {
                    // `source` and `client_id` are deliberately not part of the update.
                    $row?->update($attributes);

                    continue;
                }

                if ($row !== null) {
                    // KNX-73: a resent office row is updated in place (its id survives); resending the
                    // `provisionalId` of a rejected row revives it with the status the body carries.
                    $row->update($attributes + ['source' => $source]);

                    continue;
                }

                KnxPlanDevice::query()->create($attributes + [
                    'project_id' => $document->project_id,
                    'document_id' => $document->getKey(),
                    'page' => $page,
                    'provisional_id' => $provisionalId,
                    'source' => $source,
                ]);
            }

            // KNX-73: an office (non-field) row the body omits is never deleted: it becomes `rejected`
            // (hidden, recoverable), exactly like one resent as `rejected` (S2): `rejected_in_field`
            // is kept, `restored_in_field` is lost. A row already in that state is left untouched.
            foreach ($existing as $provisionalId => $row) {
                if (isset($sent[$provisionalId]) || $row->source === 'field') {
                    continue;
                }
                if ($row->status === 'rejected' && ! $row->restored_in_field) {
                    continue;
                }
                $row->update([
                    'status' => 'rejected',
                    'restored_in_field' => false,
                    'updated_by_employee_id' => $employee->getKey(),
                ]);
            }

            $set->bump();

            return null;
        });

        if ($conflict !== null) {
            return response()->json(['message' => __('knx::planning.plan_device_revision_conflict')] + $conflict, 409);
        }

        return ['devicesRevision' => KnxPlanDeviceSet::revisionOf($document, $page), 'devices' => $this->devices($document, $page)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function devices(KnxDocument $document, int $page): array
    {
        return KnxPlanDevice::query()
            ->where('document_id', $document->getKey())
            ->where('page', $page)
            ->orderBy('id')
            ->get()
            ->map(fn (KnxPlanDevice $device): array => PlanDeviceResource::make($device)->resolve())
            ->all();
    }
}
