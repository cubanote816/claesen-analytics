<?php

namespace Modules\Magazijn\Exceptions;

use Illuminate\Http\JsonResponse;
use Modules\Magazijn\Models\Product;

/** MAG-21 S5: the barcode already belongs to another product of the mirror; the app shows which one. */
class BarcodeTakenException extends \RuntimeException
{
    public function __construct(public readonly Product $product)
    {
        parent::__construct('barcode_taken');
    }

    public function report(): bool
    {
        return true; // expected conflict
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => 'barcode_taken', 'product' => [
            'id' => $this->product->id,
            'reference' => $this->product->reference,
            'name' => $this->product->name,
        ]], 409);
    }
}
