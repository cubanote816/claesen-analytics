<?php

namespace Modules\Magazijn\Exceptions;

use Illuminate\Http\JsonResponse;
use Modules\Magazijn\Http\Resources\ProductResource;
use Modules\Magazijn\Models\Product;

/** Otra persona contó el producto después de que este usuario lo abriera. */
class StockChangedException extends \RuntimeException
{
    public function __construct(private readonly Product $product)
    {
        parent::__construct('stock_changed');
    }

    public function report(): bool
    {
        return true; // conflicto esperado: no llena el log de errores
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'error' => 'stock_changed',
            'product' => new ProductResource($this->product->fresh(Product::PAYLOAD)),
        ], 409);
    }
}
