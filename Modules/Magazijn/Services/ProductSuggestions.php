<?php

namespace Modules\Magazijn\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Magazijn\Exceptions\BarcodeTakenException;
use Modules\Magazijn\Exceptions\SuggestionNotPendingException;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;

/**
 * MAG-21 S4/S5: the one way a barcode or brand suggestion is made (the app API) and the office closes one.
 * Never touches CAFCA or the product's own columns.
 */
class ProductSuggestions
{
    /**
     * Idempotent on the client uuid (the retry of a phone returns what it made; the uuid of somebody else is a
     * 409). A pending suggestion of the same product and field is replaced, not duplicated.
     *
     * @param  array{client_uuid: string, source: string, barcode?: ?string, brand?: ?string}  $data
     * @return array{0: Collection<int, ProductSuggestion>, 1: bool} the suggestions of the request and whether they were made now
     */
    public function suggest(Product $product, Authenticatable $user, array $data): array
    {
        $existing = ProductSuggestion::where('client_uuid', $data['client_uuid'])->orderBy('id')->get();
        if ($existing->isNotEmpty()) {
            abort_if($existing->first()->suggested_by !== $user->getAuthIdentifier(), 409);

            return [$existing, false];
        }

        $values = $this->values($product, $data);

        $rows = DB::transaction(function () use ($product, $user, $data, $values) {
            // The product row is the lock: two phones suggesting for it at once end up with one pending row per field
            Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            $rows = [];
            foreach ($values as $field => $value) {
                $attributes = [
                    'client_uuid' => $data['client_uuid'],
                    'value' => $value,
                    'source' => $data['source'],
                    'suggested_by' => $user->getAuthIdentifier(),
                    'suggested_at' => now(),
                ] + $this->guestColumns($user);

                $pending = ProductSuggestion::pending()->where('product_id', $product->id)->where('field', $field)->first();
                if ($pending === null) {
                    $rows[] = ProductSuggestion::create($attributes + ['product_id' => $product->id, 'field' => $field, 'status' => ProductSuggestion::PENDING]);
                } else {
                    $pending->forceFill($attributes)->save();
                    $rows[] = $pending;
                }
            }

            return $rows;
        });

        return [new Collection($rows), true];
    }

    /** "Ingevoerd in CAFCA": the office typed it in CAFCA by hand. */
    public function markEntered(ProductSuggestion $suggestion, Authenticatable $user): void
    {
        $this->close($suggestion, ProductSuggestion::ENTERED, $user);
    }

    public function reject(ProductSuggestion $suggestion, Authenticatable $user, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new \InvalidArgumentException('A rejection needs a reason of at most 500 characters.');
        }

        $this->close($suggestion, ProductSuggestion::REJECTED, $user, ['reason' => $reason]);
    }

    /**
     * S8: CAFCA itself brought a barcode or brand (the copy of the products): the pending suggestion for that
     * field is done, whatever its value. Reads only the mirror, never CAFCA. One cheap check first, so a copy
     * without pending suggestions costs one query per batch.
     *
     * @param  list<array<string, mixed>>  $rows  the mirror rows just copied (cafca_id, barcode, brand, ...)
     */
    public function closeFilledBySync(array $rows): void
    {
        if (! ProductSuggestion::pending()->exists()) {
            return;
        }

        foreach (ProductSuggestion::FIELDS as $field) {
            $ids = array_column(array_filter($rows, static fn (array $row) => ($row[$field] ?? null) !== null && $row[$field] !== ''), 'cafca_id');
            foreach (array_chunk($ids, 500) as $chunk) {
                ProductSuggestion::pending()->where('field', $field)
                    ->whereIn('product_id', Product::whereIn('cafca_id', $chunk)->select('id'))
                    ->update(['status' => ProductSuggestion::FILLED_BY_SYNC, 'resolved_by' => null, 'resolved_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** The brand as the mirror writes it (case and spaces ignored), else as typed. */
    public function normalizeBrand(string $brand): string
    {
        $brand = trim($brand);
        $key = mb_strtolower((string) preg_replace('/\s+/u', '', $brand));

        $known = Product::query()->whereNotNull('brand')->where('brand', '!=', '')
            ->whereRaw("lower(replace(brand, ' ', '')) = ?", [$key])
            ->select('brand', DB::raw('count(*) as uses'))->groupBy('brand')->orderByDesc('uses')->orderBy('brand')->value('brand');

        return $known === null ? $brand : trim($known);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string> field => value, only the filled ones
     */
    private function values(Product $product, array $data): array
    {
        $values = [];

        $barcode = Barcode::normalize((string) ($data['barcode'] ?? ''));
        if ($barcode !== '') {
            if (! Barcode::isValid($barcode)) {
                throw ValidationException::withMessages(['barcode' => __('magazijn.suggestions.invalid_barcode')]);
            }
            $owner = Product::whereIn('barcode', Barcode::candidates($barcode))->where('id', '!=', $product->id)->orderBy('id')->first();
            if ($owner !== null) {
                throw new BarcodeTakenException($owner);
            }
            $values['barcode'] = $barcode;
        }

        $brand = trim((string) ($data['brand'] ?? ''));
        if ($brand !== '') {
            $values['brand'] = $this->normalizeBrand($brand);
        }

        if ($values === []) {
            throw ValidationException::withMessages(['barcode' => __('magazijn.suggestions.nothing')]);
        }

        return $values;
    }

    /** @return array<string, mixed> */
    private function guestColumns(Authenticatable $user): array
    {
        $guest = app(GuestMode::class)->attribution($user);

        // A replaced row must not keep the guest of the previous suggestion
        return $guest + ['guest_cafca_user_id' => null, 'guest_cafca_login' => null, 'guest_ip' => null, 'guest_user_agent' => null];
    }

    /** @param array<string, mixed> $extra */
    private function close(ProductSuggestion $suggestion, string $status, Authenticatable $user, array $extra = []): void
    {
        DB::transaction(function () use ($suggestion, $status, $user, $extra) {
            $locked = ProductSuggestion::whereKey($suggestion->id)->lockForUpdate()->firstOrFail();
            throw_unless($locked->isPending(), SuggestionNotPendingException::class);

            $locked->forceFill($extra + ['status' => $status, 'resolved_by' => $user->getAuthIdentifier(), 'resolved_at' => now()])->save();
            $suggestion->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
