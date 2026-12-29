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
