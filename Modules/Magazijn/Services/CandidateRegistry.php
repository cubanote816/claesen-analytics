<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\UniqueConstraintViolationException;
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
    /** MAG-32 S3: the same reporter reporting the same article again within this window gets the first report back. */
    public const REPEAT_WINDOW_MINUTES = 10;

    public function __construct(private readonly CandidateMatcher $matcher) {}

    /**
     * Idempotent on the client uuid: the retry of a phone returns the candidate it already made.
     * A uuid used by somebody else is a 409. A quantity records the first count.
     *
     * MAG-32 S3: after the uuid check, and unless `force` is true, the same reporter repeating a recent report
     * (same barcode, supplier reference or description, see `recentRepeat`) gets that candidate back and nothing is created.
     *
     * @param  array{description: string, barcode?: ?string, brand?: ?string, supplier_reference?: ?string, unit?: ?string, warehouse?: ?string, position?: ?string, quantity?: string|int|float|null, client_uuid: string, force?: bool}  $data
     * @return array{0: Candidate, 1: bool, 2: bool} the candidate, whether it was created now and whether it is the answer to a repeated report
     */
    public function report(Authenticatable $user, array $data): array
    {
        $retry = $this->retry($user, $data['client_uuid']);
        if ($retry !== null) {
            return [$retry, false, false];
        }

        if (! ($data['force'] ?? false) && ($repeat = $this->recentRepeat($user, $data)) !== null) {
            return [$repeat, false, true];
        }

        try {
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
        } catch (UniqueConstraintViolationException $e) {
            // MAG-32 S4: a concurrent request with the same uuid won the race; answer like the retry
            $retry = $this->retry($user, $data['client_uuid']);
            if ($retry === null) {
                throw $e;
            }

            return [$retry, false, false];
        }

        $this->matcher->refresh($candidate);

        return [$candidate, true, false];
    }

    /** The candidate this uuid already made (409 when it is somebody else's), or null. */
    private function retry(Authenticatable $user, string $clientUuid): ?Candidate
    {
        $existing = Candidate::firstWhere('client_uuid', $clientUuid);
        if ($existing === null) {
            return null;
        }
        abort_if($existing->reported_by !== $user->getAuthIdentifier(), 409);

        return $existing;
    }

    /**
     * MAG-32 S3: the most recent pending / created_in_cafca candidate of the same reporter (a guest: the same chosen
     * CAFCA user) from the last REPEAT_WINDOW_MINUTES that has the same normalised barcode, supplier reference
     * or description. Empty values never match.
     */
    private function recentRepeat(Authenticatable $user, array $data): ?Candidate
    {
        $barcode = Barcode::normalize((string) ($data['barcode'] ?? ''));
        $reference = CandidateMatcher::normalizeReference($data['supplier_reference'] ?? null);
        $description = self::normalizeDescription($data['description']);
        $guest = app(GuestMode::class)->attribution($user)['guest_cafca_user_id'] ?? null;

        return Candidate::query()
            ->where('reported_by', $user->getAuthIdentifier())
            ->when($guest === null, fn ($q) => $q->whereNull('guest_cafca_user_id'), fn ($q) => $q->where('guest_cafca_user_id', $guest))
            ->whereIn('status', [Candidate::PENDING, Candidate::CREATED_IN_CAFCA])
            ->where('created_at', '>=', now()->subMinutes(self::REPEAT_WINDOW_MINUTES))
            ->orderByDesc('id')
            ->get()
            ->first(fn (Candidate $candidate) => ($barcode !== '' && Barcode::normalize((string) $candidate->barcode) === $barcode)
                || ($reference !== '' && CandidateMatcher::normalizeReference($candidate->supplier_reference) === $reference)
                || ($description !== '' && self::normalizeDescription($candidate->description) === $description));
    }

    /** Trim, lower case, collapse whitespace. */
    public static function normalizeDescription(?string $description): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $description))));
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
