<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Exceptions\CandidateNotPendingException;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Ramsey\Uuid\Uuid;

/**
 * MAG-11: the one way a candidate and its counts are created (the app API and the initial load).
 * Never touches CAFCA or the stock of a product.
 */
class CandidateRegistry
{
    public function __construct(private readonly CandidateMatcher $matcher) {}

    /**
     * Idempotent on the client uuid: the retry of a phone returns the candidate it already made.
     * A uuid used by somebody else is a 409. A quantity records the first count.
     *
     * @param  array{description: string, barcode?: ?string, brand?: ?string, supplier_reference?: ?string, unit?: ?string, warehouse?: ?string, position?: ?string, quantity?: string|int|float|null, client_uuid: string}  $data
     * @return array{0: Candidate, 1: bool} the candidate and whether it was created now
     */
    public function report(Authenticatable $user, array $data): array
    {
        $existing = Candidate::firstWhere('client_uuid', $data['client_uuid']);
        if ($existing !== null) {
            abort_if($existing->reported_by !== $user->getAuthIdentifier(), 409);

            return [$existing, false];
        }

        $candidate = DB::transaction(function () use ($user, $data) {
            $barcode = isset($data['barcode']) ? Barcode::normalize($data['barcode']) : '';

            $candidate = Candidate::create([
                'client_uuid' => $data['client_uuid'],
                'barcode' => $barcode === '' ? null : $barcode,
                'description' => trim($data['description']),
                'brand' => $this->clean($data['brand'] ?? null),
                'supplier_reference' => $this->clean($data['supplier_reference'] ?? null),
                'unit' => $this->clean($data['unit'] ?? null),
                'warehouse' => $this->clean($data['warehouse'] ?? null),
                'position' => $this->clean($data['position'] ?? null),
                'status' => Candidate::PENDING,
                'reported_by' => $user->getAuthIdentifier(),
                'source' => 'app',
            ] + app(GuestMode::class)->attribution($user));

            if (isset($data['quantity']) && $data['quantity'] !== '') {
                // The first count has a uuid derived from the candidate's, so the retry cannot add a second one
                $this->count($candidate, $user, (string) $data['quantity'], Uuid::uuid5(Uuid::NAMESPACE_URL, 'magazijn:candidate-first-count:'.$data['client_uuid'])->toString());
            }

            return $candidate;
        });

        $this->matcher->refresh($candidate);

        return [$candidate, true];
    }

    /**
     * Idempotent on the client uuid. Only while the candidate is pending.
     *
     * @return array{0: CandidateCount, 1: bool} the count and whether it was created now
     */
    public function count(Candidate $candidate, Authenticatable $user, string $quantity, string $clientUuid, ?string $note = null): array
    {
        return DB::transaction(function () use ($candidate, $user, $quantity, $clientUuid, $note) {
            $locked = Candidate::whereKey($candidate->id)->lockForUpdate()->firstOrFail();

            $repeated = CandidateCount::firstWhere('client_uuid', $clientUuid);
            if ($repeated !== null) {
                abort_if($repeated->candidate_id !== $locked->id || $repeated->user_id !== $user->getAuthIdentifier(), 409);

                return [$repeated, false];
            }

            if (! $locked->isPending()) {
                throw new CandidateNotPendingException;
            }

            return [CandidateCount::create([
                'candidate_id' => $locked->id,
                'user_id' => $user->getAuthIdentifier(),
                'client_uuid' => $clientUuid,
                'quantity' => $quantity,
                'note' => $note,
            ] + app(GuestMode::class)->attribution($user)), true];
        }, attempts: 3);
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
