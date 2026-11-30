<?php

declare(strict_types=1);

namespace Modules\Knx\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Knx\Models\KnxDocument;
use Modules\Knx\Models\KnxEmployee;
use Modules\Knx\Models\KnxPlanDevice;
use Modules\Knx\Models\KnxPlanDeviceSet;
use Modules\Knx\Support\IdempotentWrite;
use Modules\Knx\Support\KnxTenant;

/**
 * Plan devices written from the field (KNX-68, S3/S4/S5): one device at a time, never the office's
 * whole-set PUT.
 *
 * Every write runs in ONE transaction that first locks the page's set row
 * (`KnxPlanDeviceSet::lockFor`) and bumps its revision, so (a) two field writes on a page are
 * serialised — the `provisionalId` is allocated and inserted under that lock — and (b) an office PUT
 * that read the page before the write gets a 409.
 */
class FieldPlanDeviceService
{
    /**
     * Add a device (born `source = field`, `status = proposed`, no symbol/bbox).
     *
     * Idempotent by `clientId`: a replay returns the ORIGINAL device and writes nothing.
     *
     * @param  array<string, mixed>  $input  validated: clientId, type, nx, ny, label?
     * @return array{device: KnxPlanDevice, created: bool}
     */
    public function add(KnxEmployee $technician, KnxDocument $document, int $page, array $input): array
    {
        $replay = $this->replayFor($document, $page, $input['clientId']);

        if ($replay !== null) {
            return ['device' => $replay, 'created' => false];
        }

        $device = IdempotentWrite::run(
            fn (): array => DB::transaction(function () use ($technician, $document, $page, $input): array {
                $set = KnxPlanDeviceSet::lockFor($document, $page);

                // Re-read under the lock: a concurrent request with the same key that committed
                // while this one waited is a replay, not a second device.
                $replay = $this->replayFor($document, $page, $input['clientId']);
                if ($replay !== null) {
                    return ['device' => $replay, 'created' => false];
                }

                $device = KnxPlanDevice::query()->create([
                    'project_id' => $document->project_id,
                    'document_id' => $document->getKey(),
                    'page' => $page,
                    'document_revision' => $document->revision,
                    'provisional_id' => $this->nextProvisionalId($document, $page),
                    'type' => $input['type'],
                    'nx' => (float) $input['nx'],
                    'ny' => (float) $input['ny'],
                    'bbox' => null,
                    'symbol_id' => null,
                    'label' => $input['label'] ?? null,
                    'status' => 'proposed',
                    'source' => 'field',
                    'client_id' => $input['clientId'],
                    'doubts' => [],
                    'updated_by_employee_id' => $technician->getKey(),
                ]);

                $set->bump();

                return ['device' => $device, 'created' => true];
            }),
            // Lost the race on the unique `client_id`: the winner's row is the answer.
            fn (): ?array => ($winner = $this->replayFor($document, $page, $input['clientId'])) === null
                ? null
                : ['device' => $winner, 'created' => false],
        );

        return $device;
    }

    /**
     * Reject (hide, recoverable) or restore a device the field can see.
     *
     * `rejected` works on any visible device. `proposed` restores a `rejected` one and always lands
     * on `proposed` (never `confirmed`, owner L2); asking for the status the device already has is a
     * no-op that does not bump; `proposed` on a `confirmed` device is a 422. A device the field does
     * not see (office proposal, unknown) is a 404; an office-rejected one is a 404 to `rejected`
     * but restorable (see the note on the query).
     */
    public function setStatus(KnxEmployee $technician, KnxDocument $document, int $page, string $provisionalId, string $status): KnxPlanDevice
    {
        return DB::transaction(function () use ($technician, $document, $page, $provisionalId, $status): KnxPlanDevice {
            $set = KnxPlanDeviceSet::lockFor($document, $page);

            // Rejecting needs a device the field sees. Restoring also reaches any `rejected` device,
            // whatever its source: a `confirmed` office device the field rejected is stored as plain
            // `rejected` (no column tells it apart from an office rejection), and it must stay
            // recoverable from the field (S3). It lands on `proposed`, which the office reviews.
            $device = KnxPlanDevice::query()
                ->where('document_id', $document->getKey())
                ->where('page', $page)
                ->where('provisional_id', $provisionalId)
                ->where(fn ($reachable) => $reachable
                    ->visibleToField()
                    ->when($status === 'proposed', fn ($query) => $query->orWhere('status', 'rejected')))
                ->lockForUpdate()
                ->first();

            if ($device === null) {
                throw (new ModelNotFoundException)->setModel(KnxPlanDevice::class);
            }

            if ($device->status === $status) {
                return $device;
            }

            if ($status === 'proposed' && $device->status !== 'rejected') {
                throw ValidationException::withMessages(['status' => [__('knx::field.plan_device_restore_only_rejected')]]);
            }

            $device->status = $status;
            $device->updated_by_employee_id = $technician->getKey();
            $device->save();

            $set->bump();

            return $device;
        });
    }

    /**
     * The device this `clientId` already produced, if any.
     *
     * The same key for another document, page or organization is a client bug and not idempotency:
     * answering with the stored device would hand out someone else's row, so it is a 422. Both the
     * first read, the read under the lock and the recovery read after a lost race go through here.
     */
    private function replayFor(KnxDocument $document, int $page, string $clientId): ?KnxPlanDevice
    {
        $device = KnxPlanDevice::query()->where('client_id', $clientId)->first();

        if ($device === null) {
            return null;
        }

        if ((int) $device->document_id !== (int) $document->getKey()
            || (int) $device->page !== $page
            || (int) $device->organization_id !== KnxTenant::organizationId()) {
            throw ValidationException::withMessages(['clientId' => [__('knx::field.client_id_reused')]]);
        }

        return $device;
    }

    /**
     * The lowest unused `D<n>` of the page, over EVERY row (any source and status: a rejected device
     * keeps its id, so a restore never collides). Must run under the page's set lock.
     */
    private function nextProvisionalId(KnxDocument $document, int $page): string
    {
        $used = KnxPlanDevice::query()
            ->where('document_id', $document->getKey())
            ->where('page', $page)
            ->pluck('provisional_id')
            ->flip();

        for ($n = 1; ; $n++) {
            if (! $used->has("D{$n}")) {
                return "D{$n}";
            }
        }
    }
}
