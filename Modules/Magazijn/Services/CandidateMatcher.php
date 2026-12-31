<?php

namespace Modules\Magazijn\Services;

use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;

/**
 * MAG-11 S4: "is it one of these?" — ranks the existing articles (the CAFCA mirror) and the pending
 * candidates that look like a reported article. Pure PHP and deterministic; nothing is written except
 * the stored best suggestion of `refresh()`.
 *
 * Strong (>= 0.85): the same EAN (UPC-A and EAN-13 are the same code), the same reference after
 * normalising it (upper case, no spaces, dashes or dots), the same supplier reference.
 * Weak: a similar name — words count 1, numbers and measures (4x16, 400, M8) count 3, and two
 * different sets of numbers are different articles. Same name with another reference prefix and its
 * own EAN is a variant family (Niko 100-/101-): at most a "same family" hint, never a duplicate.
 */
class CandidateMatcher
{
    public const STRONG = 'strong';

    public const WEAK = 'weak';

    public const FAMILY = 'family';

    public const LIMIT = 10;

    /** Below this a name is not worth showing. */
    private const MIN_NAME_CONFIDENCE = 0.4;

    private const FAMILY_CONFIDENCE = 0.2;

    private const STOP_WORDS = ['de', 'het', 'een', 'voor', 'met', 'en', 'van', 'tot', 'the', 'and', 'for', 'of'];

    /**
     * @return list<array{type: string, id: int, label: string, reference: ?string, barcode: ?string, status?: string, confidence: float, strength: string, reason: string}>
     */
    public function suggest(?string $barcode, ?string $description, ?string $reference, ?string $supplierReference, ?int $exceptCandidateId = null): array
    {
        $query = [
            'barcode' => $barcode,
            'description' => $description,
            'reference' => $reference,
            'supplier_reference' => $supplierReference,
        ];

        $found = [];
        foreach ($this->products($query) as $product) {
            $hit = self::compare($query, [
                'barcode' => $product->barcode,
                'name' => $product->name,
                'reference' => $product->reference,
                'supplier_reference' => $product->supplier_reference,
            ]);
            if ($hit !== null) {
                $found[] = ['type' => 'product', 'id' => $product->id, 'label' => $product->name, 'reference' => $product->reference, 'barcode' => $product->barcode] + $hit;
            }
        }
        foreach ($this->candidates($query, $exceptCandidateId) as $candidate) {
            $hit = self::compare($query, [
                'barcode' => $candidate->barcode,
                'name' => $candidate->description,
                'reference' => null,
                // a candidate has no CAFCA reference: its supplier reference is the only code it has
                'supplier_reference' => $candidate->supplier_reference,
            ]);
            if ($hit !== null) {
                $found[] = ['type' => 'candidate', 'id' => $candidate->id, 'label' => $candidate->description, 'reference' => $candidate->supplier_reference, 'barcode' => $candidate->barcode, 'status' => $candidate->status] + $hit;
            }
        }

        usort($found, static fn (array $a, array $b) => [$b['confidence'], $a['type'] === 'product' ? 0 : 1, $a['id']] <=> [$a['confidence'], $b['type'] === 'product' ? 0 : 1, $b['id']]);

        return array_slice($found, 0, self::LIMIT);
    }

    /** Stores the best suggestion of a candidate on the candidate, or clears it. */
    public function refresh(Candidate $candidate): ?array
    {
        $best = $this->suggest($candidate->barcode, $candidate->description, null, $candidate->supplier_reference, $candidate->id)[0] ?? null;

        $candidate->forceFill([
            'suggestion_type' => $best['type'] ?? null,
            'suggestion_id' => $best['id'] ?? null,
            'suggestion_label' => isset($best) ? mb_substr(($best['reference'] !== null && $best['type'] === 'product' ? $best['reference'].' — ' : '').$best['label'], 0, 255) : null,
            'suggestion_reason' => $best['reason'] ?? null,
            'suggestion_confidence' => $best['confidence'] ?? null,
            'suggestions_at' => now(),
        ])->saveQuietly();

        return $best;
    }

    /**
     * One reported article against one existing article.
     *
     * @param  array{barcode: ?string, description: ?string, reference: ?string, supplier_reference: ?string}  $query
     * @param  array{barcode: ?string, name: ?string, reference: ?string, supplier_reference: ?string}  $subject
     * @return array{confidence: float, strength: string, reason: string}|null
     */
    public static function compare(array $query, array $subject): ?array
    {
        $queryCode = Barcode::normalize((string) $query['barcode']);
        $subjectCode = Barcode::normalize((string) $subject['barcode']);
        if ($queryCode !== '' && $subjectCode !== '' && in_array($subjectCode, Barcode::candidates($queryCode), true)) {
            return ['confidence' => 0.99, 'strength' => self::STRONG, 'reason' => 'ean'];
        }

        $queryReference = self::normalizeReference($query['reference']);
        $subjectReference = self::normalizeReference($subject['reference']);
        if ($queryReference !== '' && $queryReference === $subjectReference) {
            return ['confidence' => 0.9, 'strength' => self::STRONG, 'reason' => 'reference'];
        }

        // The supplier reference is compared with every code the other side has
        $querySupplier = self::normalizeReference($query['supplier_reference']);
        $subjectSupplier = self::normalizeReference($subject['supplier_reference']);
        if (($querySupplier !== '' && in_array($querySupplier, array_filter([$subjectSupplier, $subjectReference]), true))
            || ($queryReference !== '' && $queryReference === $subjectSupplier)) {
            return ['confidence' => 0.88, 'strength' => self::STRONG, 'reason' => 'supplier_reference'];
        }

        $similarity = self::similarity((string) $query['description'], (string) $subject['name']);
        if ($similarity < 0.6) {
            return null;
        }

        // Same name, another reference prefix and no shared EAN: a variant of the same family
        if ($queryReference !== '' && $subjectReference !== '' && self::prefix($query['reference']) !== self::prefix($subject['reference'])) {
            return ['confidence' => self::FAMILY_CONFIDENCE, 'strength' => self::FAMILY, 'reason' => 'same_family'];
        }

        $confidence = round(0.7 * $similarity, 2);

        return $confidence < self::MIN_NAME_CONFIDENCE ? null : ['confidence' => $confidence, 'strength' => self::WEAK, 'reason' => 'name'];
    }

    /** "ARM-LED-400   " → "ARMLED400": upper case, letters and digits only. */
    public static function normalizeReference(?string $reference): string
    {
        $normalized = (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtoupper((string) $reference));

        return mb_strlen($normalized) < 2 ? '' : $normalized;
    }

    /** Weighted word-set overlap, 0..1. Numbers and measures weigh 3, words 1; other numbers halve it. */
    public static function similarity(string $a, string $b): float
    {
        $left = self::tokens($a);
        $right = self::tokens($b);
        if ($left === [] || $right === []) {
            return 0.0;
        }

        $weight = static fn (string $token): int => preg_match('/\d/', $token) ? 3 : 1;
        $sum = static fn (array $tokens): int => array_sum(array_map($weight, $tokens));

        $shared = array_intersect($left, $right);
        $union = array_unique([...$left, ...$right]);
        $score = $sum($shared) / $sum($union);

        $numbers = static fn (array $tokens): array => array_values(array_filter($tokens, static fn (string $token) => (bool) preg_match('/\d/', $token)));
        $leftNumbers = $numbers($left);
        $rightNumbers = $numbers($right);
        if ($leftNumbers !== [] && $rightNumbers !== [] && (array_diff($leftNumbers, $rightNumbers) !== [] || array_diff($rightNumbers, $leftNumbers) !== [])) {
            $score *= 0.5;
        }

        return $score;
    }

    /** @return list<string> distinct, lower case; measures such as "4x16" stay one token */
    public static function tokens(string $text): array
    {
        $text = str_replace('×', 'x', mb_strtolower($text));
        $text = (string) preg_replace('/(?<=\d),(?=\d)/', '.', $text);
        preg_match_all('/\d+(?:\.\d+)?(?:x\d+(?:\.\d+)?)+|\d+(?:\.\d+)?|\p{L}+\d*/u', $text, $matches);

        return array_values(array_unique(array_filter($matches[0], static fn (string $token) => ! in_array($token, self::STOP_WORDS, true))));
    }

    /** "100-66601" → "100": the part before the first separator (the whole code when it has none). */
    private static function prefix(?string $reference): string
    {
        $upper = mb_strtoupper(trim((string) $reference));
        $cut = preg_split('/[^\p{L}\p{N}]+/u', $upper, 2)[0] ?? '';

        return $cut === '' ? self::normalizeReference($reference) : $cut;
    }

    /** @return iterable<Product> */
    private function products(array $query): iterable
    {
        [$sql, $bindings] = $this->conditions($query, ['barcode' => 'barcode', 'reference' => 'reference', 'supplier' => 'supplier_reference', 'name' => 'name']);
        if ($sql === '') {
            return [];
        }

        return Product::query()->where('is_active', true)->whereRaw("($sql)", $bindings)
            ->limit(300)->get(['id', 'reference', 'supplier_reference', 'barcode', 'name']);
    }

    /** @return iterable<Candidate> */
    private function candidates(array $query, ?int $except): iterable
    {
        [$sql, $bindings] = $this->conditions($query, ['barcode' => 'barcode', 'reference' => null, 'supplier' => 'supplier_reference', 'name' => 'description']);
        if ($sql === '') {
            return [];
        }

        return Candidate::query()->whereIn('status', [Candidate::PENDING, Candidate::CREATED_IN_CAFCA])
            ->when($except !== null, fn ($q) => $q->where('id', '!=', $except))
            ->whereRaw("($sql)", $bindings)->limit(300)->get(['id', 'supplier_reference', 'barcode', 'description', 'status']);
    }

    /**
     * An OR of the cheap lookups: the EAN variants, the normalised references and the two longest words
     * of the name (the exact score is computed in PHP afterwards).
     *
     * @param  array{barcode: string|null, reference: string|null, supplier: string|null, name: string|null}  $columns
     * @return array{0: string, 1: list<string>}
     */
    private function conditions(array $query, array $columns): array
    {
        $sql = [];
        $bindings = [];
        $normalized = static fn (string $column): string => "REGEXP_REPLACE(UPPER($column), '[^A-Z0-9]', '')";

        $code = Barcode::normalize((string) $query['barcode']);
        if ($code !== '' && $columns['barcode'] !== null) {
            $codes = Barcode::candidates($code);
            $sql[] = "{$columns['barcode']} in (".implode(',', array_fill(0, count($codes), '?')).')';
            array_push($bindings, ...$codes);
        }

        $references = array_values(array_unique(array_filter([
            self::normalizeReference($query['reference']),
            self::normalizeReference($query['supplier_reference']),
        ])));
        foreach ($references as $reference) {
            foreach (array_filter([$columns['reference'], $columns['supplier']]) as $column) {
                $sql[] = $normalized($column).' = ?';
                $bindings[] = $reference;
            }
        }

        $words = array_filter(self::tokens((string) $query['description']), static fn (string $token) => ! preg_match('/\d/', $token) && mb_strlen($token) >= 3);
        usort($words, static fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $words = array_slice($words, 0, 2);
        if ($words !== []) {
            $sql[] = '('.implode(' and ', array_fill(0, count($words), "{$columns['name']} like ?")).')';
            foreach ($words as $word) {
                $bindings[] = '%'.addcslashes($word, '%_\\').'%';
            }
        }

        return [implode(' or ', $sql), $bindings];
    }
}
