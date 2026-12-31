<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Exceptions\CandidateNotPendingException;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\CandidateCount;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockLevel;
use Ramsey\Uuid\Uuid;

/**
 * MAG-11 S5: the office closes a candidate — it is an existing article, it was created in CAFCA, or it
 * is rejected. Only a pending candidate can be closed, and every closing records who and when.
 * Nothing here writes to CAFCA.
 */
class CandidateResolver
{
    public const MOVED = 'moved';

    public const PRODUCT_ALREADY_COUNTED = 'product_already_counted';

    public const NO_COUNT = 'no_count';

    /** MAG-32 S6: the latest count of the duplicate was added to the original. */
    public const DUPLICATE_COUNT_MOVED = 'duplicate_count_moved';

    /** MAG-32 S6: the original already has a count (or is no longer pending), so no count moved. */
    public const ORIGINAL_ALREADY_COUNTED = 'original_already_counted';

    public function __construct(private readonly StockCounter $counter) {}

    /**
     * "Is bestaand artikel X". The latest count of the candidate becomes the count of the product through
     * StockCounter (new uuid, the office user), but only when the product was never counted: a count that
     * already exists is never overwritten. The candidate's own history is kept either way.
     *
     * @return self::MOVED|self::PRODUCT_ALREADY_COUNTED|self::NO_COUNT
     */
    public function markExisting(Candidate $candidate, Product $product, Authenticatable $user): string
    {
        if (! $product->is_active) {
            throw new \InvalidArgumentException('The product is not active in CAFCA.');
        }

        return DB::transaction(function () use ($candidate, $product, $user) {
            $locked = $this->lockPending($candidate);
            // MAG-32: a voided count is not a count
            $count = CandidateCount::where('candidate_id', $locked->id)->whereNull('voided_at')->latest('id')->first();

            $outcome = self::NO_COUNT;
            if ($count !== null) {
                $outcome = self::PRODUCT_ALREADY_COUNTED;
                // Lock the product first: StockCounter locks it too, and the check below must see the same state
                Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
                if (! StockLevel::where('product_id', $product->id)->exists()) {
                    $stockCount = $this->counter->record($product, $user, (string) $count->quantity, 0, Uuid::uuid4()->toString());
                    $count->forceFill(['moved_stock_count_id' => $stockCount->id])->save();
                    $outcome = self::MOVED;
                }
            }

            $this->close($locked, Candidate::EXISTING, $user, ['matched_product_id' => $product->id]);

            return $outcome;
        });
    }

    /**
     * MAG-32 S6: "Dubbel van kandidaat…". The pending candidate is closed as a duplicate of another candidate that is
     * `pending` or `created_in_cafca`. Both rows are locked. When the original is pending and has no count that is not
     * voided, and the duplicate has one, that quantity is added to the original (through CandidateRegistry::count, the
     * office user, a new uuid, note "MAG-32: from duplicate #id"); otherwise nothing moves. The duplicate keeps its counts.
     *
     * @return self::DUPLICATE_COUNT_MOVED|self::ORIGINAL_ALREADY_COUNTED|self::NO_COUNT
     *
     * @throws CandidateNotPendingException the duplicate is not pending
     * @throws \InvalidArgumentException the original is the candidate itself or is not pending / created_in_cafca
     */
    public function markDuplicate(Candidate $duplicate, Candidate $original, Authenticatable $user): string
    {
        if ($duplicate->id === $original->id) {
            throw new \InvalidArgumentException('A candidate cannot be a duplicate of itself.');
        }

        return DB::transaction(function () use ($duplicate, $original, $user) {
            // always in id order, so two merges in opposite directions cannot deadlock
            $locked = [];
            foreach (collect([$duplicate->id, $original->id])->sort() as $id) {
                $locked[$id] = Candidate::whereKey($id)->lockForUpdate()->firstOrFail();
            }
            [$lockedDuplicate, $lockedOriginal] = [$locked[$duplicate->id], $locked[$original->id]];

            throw_unless($lockedDuplicate->isPending(), CandidateNotPendingException::class);
            if (! in_array($lockedOriginal->status, [Candidate::PENDING, Candidate::CREATED_IN_CAFCA], true)) {
                throw new \InvalidArgumentException('The original must be pending or created in CAFCA.');
            }

            $latest = $lockedDuplicate->counts()->whereNull('voided_at')->latest('id')->first();
            $outcome = self::NO_COUNT;
            if ($latest !== null) {
                $outcome = self::ORIGINAL_ALREADY_COUNTED;
                if ($lockedOriginal->isPending() && ! $lockedOriginal->counts()->whereNull('voided_at')->exists()) {
                    app(CandidateRegistry::class)->count($lockedOriginal, $user, (string) $latest->quantity, Uuid::uuid4()->toString(), 'MAG-32: from duplicate #'.$lockedDuplicate->id);
                    $outcome = self::DUPLICATE_COUNT_MOVED;
                }
            }

            $this->close($lockedDuplicate, Candidate::DUPLICATE, $user, ['duplicate_of_id' => $lockedOriginal->id]);
            $duplicate->setRawAttributes($lockedDuplicate->getAttributes(), true);

            return $outcome;
        });
    }

    /** "Aangemaakt in CAFCA": the sync will bring the product; the counts stay with the candidate. */
    public function markCreatedInCafca(Candidate $candidate, Authenticatable $user): void
    {
        DB::transaction(fn () => $this->close($this->lockPending($candidate), Candidate::CREATED_IN_CAFCA, $user));
    }

    public function reject(Candidate $candidate, Authenticatable $user, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new \InvalidArgumentException('A rejection needs a reason of at most 500 characters.');
        }

        DB::transaction(fn () => $this->close($this->lockPending($candidate), Candidate::REJECTED, $user, ['reason' => $reason]));
    }

    /**
     * MAG-32 S5: "Telling ongeldig maken" — a count entered twice by mistake. Only a count that is not voided
     * of a pending candidate; sets who/when/why and deletes nothing.
     *
     * @throws CandidateNotPendingException
     * @throws \InvalidArgumentException a voided count, or no reason / more than 500 characters
     */
    public function voidCount(CandidateCount $count, Authenticatable $user, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new \InvalidArgumentException('Voiding a count needs a reason of at most 500 characters.');
        }

        DB::transaction(function () use ($count, $user, $reason) {
            $this->lockPending($count->candidate()->firstOrFail());

            $locked = CandidateCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
            if ($locked->isVoided()) {
                throw new \InvalidArgumentException('The count is already voided.');
            }

            $locked->forceFill(['voided_at' => now(), 'voided_by' => $user->getAuthIdentifier(), 'void_reason' => $reason])->save();
            $count->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function lockPending(Candidate $candidate): Candidate
    {
        $locked = Candidate::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
        throw_unless($locked->isPending(), CandidateNotPendingException::class);

        return $locked;
    }

    /** @param array<string, mixed> $extra */
    private function close(Candidate $candidate, string $status, Authenticatable $user, array $extra = []): void
    {
        $candidate->forceFill($extra + [
            'status' => $status,
            'resolved_by' => $user->getAuthIdentifier(),
            'resolved_at' => now(),
        ])->save();
    }
}
