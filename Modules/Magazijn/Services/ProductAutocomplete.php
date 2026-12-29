<?php

namespace Modules\Magazijn\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Magazijn\Models\Product;

/**
 * MAG-29 S2/S3: what the app offers while somebody types (products) and the brands it already knows.
 * Reads only the MySQL mirror, never CAFCA, and never writes.
 */
class ProductAutocomplete
{
    public const LIMIT = 8;

    public const MAX_BRANDS = 1000;

    /**
     * Active products matching the term: cafca_id prefix, reference contains, barcode prefix (digits; a UPC-A
     * or its EAN-13 equivalent too) or every word of the term in the name. Exact matches first (reference,
     * cafca_id, barcode), then prefixes (reference, cafca_id, barcode, name), then the rest; then by reference.
     * MAG-31: with a zone, the products of that zone (Zones::zoneSql(), compared like `products?zone=`) come after the
     * exact matches (whatever their zone) and before the others; each group keeps that order.
     *
     * @return Collection<int, Product>
     */
    public function suggest(string $term, string $zone = ''): Collection
    {
        $zone = trim($zone);
        $term = trim($term);
        $like = addcslashes($term, '%_\\');
        $codes = preg_match('/^\d+$/', $term) === 1 ? Barcode::candidates($term) : [];
        $barcodePrefix = static fn (array $codes): array => array_map(static fn (string $code) => addcslashes($code, '%_\\').'%', $codes);
        $barcodeLike = implode(' or ', array_fill(0, count($codes), 'barcode like ?'));
        $barcodeIn = implode(', ', array_fill(0, count($codes), '?'));

        $exact = 'reference = ? or cafca_id = ?'.($codes === [] ? '' : " or barcode in ($barcodeIn)");
        $rank = "case when $exact then 0"
            .' when reference like ? then 1 when cafca_id like ? then 2'
            .($codes === [] ? '' : " when ($barcodeLike) then 3")
            .' when name like ? then 4 else 5 end';
        $bindings = [$term, $term, ...$codes, "$like%", "$like%", ...$barcodePrefix($codes), "$like%"];

        return Product::with(Product::PAYLOAD)->where('is_active', true)
            ->where(function ($q) use ($term, $like, $codes, $barcodePrefix) {
                $q->whereLike('cafca_id', "$like%")->orWhereLike('reference', "%$like%");
                foreach ($barcodePrefix($codes) as $prefix) {
                    $q->orWhereLike('barcode', $prefix);
                }
                $q->orWhere(function ($q) use ($term) {
                    foreach (preg_split('/\s+/u', $term) as $word) {
                        $q->whereLike('name', '%'.addcslashes($word, '%_\\').'%');
                    }
                });
            })
            ->when($zone !== '', fn ($q) => $q->orderByRaw('case when '.$exact.' then 0 when '.Zones::zoneSql().' = ? then 1 else 2 end', [$term, $term, ...$codes, $zone]))
            ->orderByRaw($rank, $bindings)->orderBy('reference')->orderBy('id')
            ->limit(self::LIMIT)->get();
    }

    /**
     * The distinct brands of active products: trimmed, one per brand ignoring case and spaces, spelled the way
     * ProductSuggestions::normalizeBrand keeps it (the most used one, then alphabetical). Most products first, then by name.
     *
     * @return list<string>
     */
    public function brands(): array
    {
        $spellings = Product::query()->where('is_active', true)->whereNotNull('brand')->where('brand', '!=', '')
            ->select('brand', DB::raw('count(*) as uses'))->groupBy('brand')->get();

        $groups = [];
        foreach ($spellings as $row) {
            $brand = trim($row->brand);
            $key = mb_strtolower((string) preg_replace('/\s+/u', '', $brand));
            if ($key === '') {
                continue;
            }
            $groups[$key]['total'] = ($groups[$key]['total'] ?? 0) + (int) $row->uses;
            $groups[$key]['spellings'][$brand] = ($groups[$key]['spellings'][$brand] ?? 0) + (int) $row->uses;
        }

        $brands = [];
        foreach ($groups as $group) {
            $spellings = $group['spellings'];
            uksort($spellings, static fn (string $a, string $b) => [$spellings[$b], $a] <=> [$spellings[$a], $b]);
            $brands[] = ['name' => array_key_first($spellings), 'total' => $group['total']];
        }
        usort($brands, static fn (array $a, array $b) => [$b['total'], $a['name']] <=> [$a['total'], $b['name']]);

        return array_slice(array_column($brands, 'name'), 0, self::MAX_BRANDS);
    }
}
