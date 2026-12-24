<?php

namespace Modules\Magazijn\Services;

use Illuminate\Http\UploadedFile;
use Modules\Magazijn\Ai\ProductPhotoReader;
use Modules\Magazijn\Exceptions\ProductPhotoReadException;
use Modules\Magazijn\Models\Product;

/**
 * MAG-15 S4/S5: "Invullen met AI". Turns 1–3 photos of a product box into the five fields of "Nieuw product
 * melden". The provider is behind ProductPhotoReader (S3); this class owns the question and, above all, the
 * rules the answer must obey — nothing the model says is trusted:
 *  - a field that is not readable is null; blank text is null;
 *  - the barcode counts only with a valid EAN-8 / UPC-A / EAN-13 check digit;
 *  - the brand is written like the CAFCA mirror writes it (case and spaces ignored) when it matches;
 *  - the unit is one of the units of the mirror, else null;
 *  - the description is Dutch, CAFCA style: first read with generic examples of the mirror, then — when the
 *    brand is recognised and the mirror has articles of it — written again (text only, no photos) with up
 *    to EXAMPLES descriptions of that brand. That second step is best effort: if it fails, the first reading stays.
 * Nothing is stored here; the photos are only forwarded.
 */
class ProductPhotoAnalyzer
{
    public const FIELDS = ['description', 'brand', 'supplier_reference', 'unit', 'barcode'];

    /** Real descriptions of the mirror shown to the model as the style to follow. */
    public const EXAMPLES = 10;

    private const MAX_BRANDS = 200;

    private const MAX_UNITS = 30;

    private const MAX_LENGTH = ['description' => 255, 'brand' => 100, 'supplier_reference' => 100, 'unit' => 20, 'barcode' => 64];

    /** Spellings of the unit on a box → the unit of CAFCA, when the mirror has it. */
    private const UNIT_SYNONYMS = [
        'stuk' => 'st', 'stuks' => 'st', 'stk' => 'st', 'pcs' => 'st', 'pc' => 'st', 'piece' => 'st', 'pieces' => 'st',
        'meter' => 'm', 'mtr' => 'm',
    ];

    private const SYSTEM = <<<'TEXT'
You read photos of the box or label of one product for the warehouse of an electrical wholesaler in Belgium.
Report only what is printed on the photos. Never guess and never invent: a field you cannot read with certainty is null.
The article description is written in Dutch, short, in the style of the examples you get (type of product, key specification, size or power, colour).
TEXT;

    public function __construct(private readonly ProductPhotoReader $reader) {}

    public static function enabled(): bool
    {
        return (bool) config('magazijn.ai.enabled');
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return array{fields: array<string, ?string>, provider: string, model: string}
     *
     * @throws ProductPhotoReadException
     */
    public function analyze(array $photos): array
    {
        $brands = $this->brands();
        $units = $this->units();

        $first = $this->reader->read(
            $this->images($photos),
            self::SYSTEM,
            $this->firstPrompt($brands, $units, $this->genericExamples()),
            $this->schema(self::FIELDS),
        );

        $fields = $this->clean($first->data, $brands, $units);

        if ($fields['description'] !== null && $fields['brand'] !== null) {
            $fields['description'] = $this->rewrittenInBrandStyle($fields) ?? $fields['description'];
        }

        return ['fields' => $fields, 'provider' => $first->provider, 'model' => $first->model];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $brands
     * @param  list<string>  $units
     * @return array<string, ?string>
     */
    private function clean(array $data, array $brands, array $units): array
    {
        $fields = [];
        foreach (self::FIELDS as $field) {
            $fields[$field] = self::text($data[$field] ?? null, self::MAX_LENGTH[$field]);
        }

        if ($fields['barcode'] !== null) {
            $code = Barcode::normalize($fields['barcode']);
            $fields['barcode'] = Barcode::isValid($code) ? $code : null;
        }

        if ($fields['brand'] !== null) {
            $fields['brand'] = $this->matching($fields['brand'], $brands) ?? $fields['brand'];
        }

        if ($fields['unit'] !== null) {
            $unit = mb_strtolower($fields['unit']);
            $fields['unit'] = $this->matching($unit, $units) ?? $this->matching(self::UNIT_SYNONYMS[$unit] ?? '', $units);
        }

        return $fields;
    }

    /** The same brand, written like the mirror does: compared without case and without any space. */
    private function matching(string $value, array $known): ?string
    {
        $key = self::key($value);
        if ($key === '') {
            return null;
        }
        foreach ($known as $candidate) {
            if (self::key($candidate) === $key) {
                return $candidate;
            }
        }

        return null;
    }

    private static function key(string $value): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $value));
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** @param  array<string, ?string>  $fields */
    private function rewrittenInBrandStyle(array $fields): ?string
    {
        $examples = Product::query()->where('is_active', true)->where('brand', $fields['brand'])
            ->whereNotNull('name')->where('name', '!=', '')->orderBy('id')->limit(self::EXAMPLES)->pluck('name')->all();
        if ($examples === []) {
            return null;
        }

        $prompt = "Real article descriptions of the brand {$fields['brand']} in our catalogue (follow their style, wording and level of detail):\n"
            .$this->list($examples)
            ."\n\nArticle as read from the box, as JSON:\n".json_encode(array_filter($fields, static fn (?string $value) => $value !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ."\n\nWrite the Dutch article description of this article in the style of the examples. Use only facts from the article above; invent nothing."
            .' Answer as JSON: {"description": "..."}.';

        try {
            $second = $this->reader->read([], self::SYSTEM, $prompt, $this->schema(['description']));
        } catch (ProductPhotoReadException) {
            return null;
        }

        return self::text($second->data['description'] ?? null, self::MAX_LENGTH['description']);
    }

    /** @param  list<string>  $brands */
    private function firstPrompt(array $brands, array $units, array $examples): string
    {
        return "Photos: the box or label of one product (the same product from different sides).\n\n"
            ."Return JSON with exactly these fields; null when you cannot read it:\n"
            ."- description: the article description in Dutch (CAFCA style)\n"
            ."- brand: the manufacturer or brand printed on the box. If it is one of the brands below, write it exactly like this list\n"
            ."- supplier_reference: the manufacturer's article or type number\n"
            .'- unit: the unit the article is sold in, one of: '.($units === [] ? 'st, m' : implode(', ', $units))." (null if none fits)\n"
            ."- barcode: the digits of the EAN/UPC barcode, only if you can read every digit\n\n"
            ."Brands in our catalogue:\n".($brands === [] ? '(none)' : implode(', ', $brands))
            ."\n\nExamples of real article descriptions in our catalogue (follow their style):\n".$this->list($examples);
    }

    /** @param  list<string>  $lines */
    private function list(array $lines): string
    {
        return implode("\n", array_map(static fn (string $line) => '- '.$line, $lines));
    }

    /** @return list<string> */
    private function brands(): array
    {
        return Product::query()->where('is_active', true)->whereNotNull('brand')->where('brand', '!=', '')
            ->selectRaw('brand, count(*) as n')->groupBy('brand')->orderByDesc('n')->orderBy('brand')
            ->limit(self::MAX_BRANDS)->pluck('brand')->map(fn ($brand) => (string) $brand)->all();
    }

    /** @return list<string> */
    private function units(): array
    {
        return Product::query()->where('is_active', true)->whereNotNull('unit')->where('unit', '!=', '')
            ->selectRaw('unit, count(*) as n')->groupBy('unit')->orderByDesc('n')->orderBy('unit')
            ->limit(self::MAX_UNITS)->pluck('unit')->map(fn ($unit) => (string) $unit)->all();
    }

    /** Up to EXAMPLES descriptions, one brand after the other so the style is not that of a single supplier. @return list<string> */
    private function genericExamples(): array
    {
        $rows = Product::query()->where('is_active', true)->whereNotNull('name')->where('name', '!=', '')
            ->orderBy('id')->limit(300)->get(['name', 'brand']);

        $perBrand = $rows->groupBy(fn ($row) => (string) $row->brand)->map(fn ($group) => $group->pluck('name')->values()->all())->values()->all();

        $examples = [];
        for ($round = 0; count($examples) < self::EXAMPLES; $round++) {
            $added = false;
            foreach ($perBrand as $names) {
                if (isset($names[$round]) && count($examples) < self::EXAMPLES) {
                    $examples[] = $names[$round];
                    $added = true;
                }
            }
            if (! $added) {
                break;
            }
        }

        return $examples;
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return list<array{media_type: string, data: string}>
     */
    private function images(array $photos): array
    {
        return array_map(static function (UploadedFile $photo): array {
            $type = $photo->getMimeType();

            return [
                'media_type' => in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) ? $type : 'image/jpeg',
                'data' => base64_encode((string) file_get_contents($photo->getRealPath())),
            ];
        }, $photos);
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function schema(array $fields): array
    {
        return [
            'type' => 'object',
            'properties' => array_fill_keys($fields, ['type' => ['string', 'null']]),
            'required' => $fields,
        ];
    }
}
