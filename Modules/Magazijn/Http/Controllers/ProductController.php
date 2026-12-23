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
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Services\Barcode;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\StockCounter;
use Modules\Magazijn\Support\MagazijnAccess;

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
            Product::with(['stock.user', 'appLocationBy'])
                ->where('is_active', true)
                ->when($search !== '', fn ($q) => $q->whereAny(['cafca_id', 'reference', 'barcode', 'name', 'location', 'other_locations', 'app_position', 'app_warehouse'], 'like', "%$search%"))
                ->when($filter === 'counted', fn ($q) => $q->whereHas('stock'))
                ->when($filter === 'pending', fn ($q) => $q->whereDoesntHave('stock'))
                // The location shown: the one from the app when CAFCA has no position (KNX-83)
                ->orderByRaw('case when cafca_position is null and app_position is not null then app_position else location end')->orderBy('reference')->orderBy('id')
                ->paginate(30)
        );
    }

    public function storeCount(StoreCountRequest $request, Product $product, StockCounter $counter, GuestMode $guest, CafcaWriteBack $writer): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $count = $counter->record($product, $user, (string) $data['quantity'], (int) $data['expected_version'], $data['client_uuid']);

        // MAG-12 S6: "todo el trabajo que haga se guarda directamente a cafca" — a guest count goes straight to
        // CAFCA with the MAG-9 write-back (same switch, allowlist and audit); the count stays saved whatever happens
        $cafca = $guest->isGuestAccount($user) ? $writer->send($product, $user)->only() : null;

        $body = (new ProductResource($product->fresh(['stock.user', 'appLocationBy'])))->resolve($request);

        return response()->json($cafca === null ? $body : $body + ['cafca' => $cafca], $count->wasRecentlyCreated ? 201 : 200);
    }

    /** KNX-83: the CAFCA warehouses an app location can be put in. */
    public function warehouses(AppLocation $locations): JsonResponse
    {
        return response()->json(['warehouses' => $locations->warehouses()]);
    }

    /** KNX-83: 422 when the product has a CAFCA position, the warehouse is not a CAFCA one or the position is empty or too long. */
    public function setLocation(Request $request, Product $product, AppLocation $locations): ProductResource
    {
        return new ProductResource($locations->assign($product, $request->user(), $request->input('warehouse'), $request->input('position'))->load('stock.user', 'appLocationBy'));
    }

    public function removeLocation(Request $request, Product $product, AppLocation $locations): ProductResource
    {
        return new ProductResource($locations->remove($product, $request->user())->load('stock.user', 'appLocationBy'));
    }

    /**
     * KNX-85: `preview` returns the exact values a send would write (nothing is written); otherwise the
     * count is written to CAFCA signed with the user's CAFCA login. 403 when the kill switch is off or the
     * user lacks `magazijn.write_cafca`; 409 changed in CAFCA / moved after the count / already sent;
     * 422 no CAFCA login or not sendable; 502 CAFCA failed (nothing written).
     */
    public function sendToCafca(Request $request, Product $product, CafcaWriteBack $writer): JsonResponse
    {
        if (! CafcaWriteBack::enabled()) {
            return response()->json(['error' => 'cafca_writeback_disabled', 'message' => __('magazijn.cafca.status.disabled')], 403);
        }
        if (! MagazijnAccess::mayWriteCafca($request->user())) {
            return response()->json(['error' => 'cafca_write_forbidden', 'message' => __('magazijn.cafca.forbidden')], 403);
        }

        $request->validate(['preview' => ['sometimes', 'boolean'], 'force' => ['sometimes', 'boolean']]);
        $preview = $request->boolean('preview');

        $outcome = $preview
            ? $writer->preview($product, $request->user(), $request->boolean('force'))
            : $writer->send($product, $request->user(), $request->boolean('force'));

        $body = ['preview' => $preview] + $outcome->toArray();
        if ($outcome->wasSent()) {
            $body['product'] = new ProductResource($product->fresh(['stock.user', 'appLocationBy']));
        }

        return response()->json($body, $preview ? 200 : match ($outcome->status) {
            'sent' => 200,
            'changed', 'moved', 'already_sent' => 409,
            'failed' => 502,
            'disabled' => 403,
            default => 422,
        });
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
