<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Modules\Magazijn\Http\Requests\StoreCountRequest;
use Modules\Magazijn\Http\Resources\ProductResource;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Services\Barcode;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\StockCounter;

class ProductController extends Controller
{
    public function lookup(Request $request, ProductMirror $mirror): JsonResponse
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:64']]);
        abort_if(Barcode::normalize($data['barcode']) === '', 422);
        $result = $mirror->lookup($data['barcode']);

        return response()->json([
            'products' => ProductResource::collection($result['products']),
            'cafca_available' => $result['cafca_available'],
        ]);
    }

    public function search(Request $request, ProductMirror $mirror): JsonResponse
    {
        // Dos caracteres como mínimo, salvo un ID de una sola cifra
        $data = $request->validate(['term' => ['required', 'string', 'max:100', 'regex:/^(\d|.{2,})$/u']]);
        $result = $mirror->search(trim($data['term']));

        return response()->json([
            'products' => ProductResource::collection($result['products']),
            'cafca_available' => $result['cafca_available'],
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'in:all,counted,pending'],
        ]);
        $filter = $data['filter'] ?? 'all';
        $search = addcslashes($data['search'] ?? '', '%_\\');

        return ProductResource::collection(
            Product::with('stock.user')
                ->where('is_active', true)
                ->when($search !== '', fn ($q) => $q->whereAny(['cafca_id', 'reference', 'barcode', 'name', 'location', 'other_locations'], 'like', "%$search%"))
                ->when($filter === 'counted', fn ($q) => $q->whereHas('stock'))
                ->when($filter === 'pending', fn ($q) => $q->whereDoesntHave('stock'))
                ->orderBy('location')->orderBy('reference')->orderBy('id')
                ->paginate(30)
        );
    }

    public function storeCount(StoreCountRequest $request, Product $product, StockCounter $counter): JsonResponse
    {
        $data = $request->validated();
        $count = $counter->record($product, $request->user(), (string) $data['quantity'], (int) $data['expected_version'], $data['client_uuid']);

        return response()->json(new ProductResource($product->fresh('stock.user')), $count->wasRecentlyCreated ? 201 : 200);
    }

    public function summary(): JsonResponse
    {
        return response()->json([
            'total' => Product::where('is_active', true)->count(),
            'counted' => Product::where('is_active', true)->whereHas('stock')->count(),
            'counted_today' => StockLevel::where('counted_at', '>=', today())->count(),
            'last_sync' => SyncRun::whereIn('status', ['ok', 'partial'])->latest('id')->first()?->finished_at?->toIso8601String(),
        ]);
    }
}
