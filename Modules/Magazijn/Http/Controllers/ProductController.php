<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Magazijn\Http\Requests\StoreCountRequest;
use Modules\Magazijn\Http\Resources\ProductResource;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;
use Modules\Magazijn\Models\StockLevel;
use Modules\Magazijn\Models\SyncRun;
use Modules\Magazijn\Services\AppLocation;
use Modules\Magazijn\Services\Barcode;
use Modules\Magazijn\Services\CafcaWriteBack;
use Modules\Magazijn\Services\GuestMode;
use Modules\Magazijn\Services\LastCounted;
use Modules\Magazijn\Services\ProductAutocomplete;
use Modules\Magazijn\Services\ProductMirror;
use Modules\Magazijn\Services\ProductSuggestions;
use Modules\Magazijn\Services\StockCounter;
use Modules\Magazijn\Services\Zones;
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

    /** MAG-29 S2: the typeahead of the app — up to 8 active products from the mirror, never CAFCA. Same term rules as search. MAG-31: optional `zone` ranks that zone's products first (after an exact match). */
    public function suggest(Request $request, ProductAutocomplete $autocomplete): JsonResponse
    {
        $data = $request->validate([
            'term' => ['required', 'string', 'max:100', 'regex:/^(\d|.{2,})$/u'],
            // MAG-31: the zone being counted comes first after an exact match (same validation as `products?zone=`)
            'zone' => ['nullable', 'string', 'max:'.Zones::MAX_NAME],
        ]);

        return response()->json(['products' => ProductResource::collection($autocomplete->suggest(trim($data['term']), trim((string) ($data['zone'] ?? ''))))]);
    }

    /** MAG-29 S3: the brands the mirror already knows, for the brand fields of the app. */
    public function brands(ProductAutocomplete $autocomplete): JsonResponse
    {
        return response()->json(['brands' => $autocomplete->brands()]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'in:all,counted,pending'],
            // MAG-23 S6: «counted» means a combined last count (app or CAFCA) at or after this day
            'counted_since' => ['nullable', 'date_format:Y-m-d'],
            // MAG-24: only the products of this zone (the name of a CAFCA warehouse or of an own zone)
            'zone' => ['nullable', 'string', 'max:'.Zones::MAX_NAME],
        ]);
        $zone = trim((string) ($data['zone'] ?? ''));
        $filter = $data['filter'] ?? 'all';
        $search = addcslashes($data['search'] ?? '', '%_\\');
        $since = $data['counted_since'] ?? null;

        return ProductResource::collection(
            Product::with(Product::PAYLOAD)
                ->where('is_active', true)
                ->when($search !== '', fn ($q) => $q->whereAny(['cafca_id', 'reference', 'barcode', 'name', 'location', 'other_locations', 'app_position', 'app_warehouse'], 'like', "%$search%"))
                ->when($zone !== '', fn ($q) => $q->whereRaw(Zones::zoneSql().' = ?', [$zone]))
                ->when($filter === 'counted', fn ($q) => LastCounted::scope($q, 'counted', $since))
                ->when($filter === 'pending', fn ($q) => LastCounted::scope($q, 'pending', $since))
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

        $body = (new ProductResource($product->fresh(Product::PAYLOAD)))->resolve($request);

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
        return new ProductResource($locations->assign($product, $request->user(), $request->input('warehouse'), $request->input('position'))->load(Product::PAYLOAD));
    }

    public function removeLocation(Request $request, Product $product, AppLocation $locations): ProductResource
    {
        return new ProductResource($locations->remove($product, $request->user())->load(Product::PAYLOAD));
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
            $body['product'] = new ProductResource($product->fresh(Product::PAYLOAD));
        }

        return response()->json($body, $preview ? 200 : match ($outcome->status) {
            'sent' => 200,
            'changed', 'moved', 'already_sent' => 409,
            'failed' => 502,
            'disabled' => 403,
            default => 422,
        });
    }

    /**
     * MAG-21 S6: the barcode and/or brand the warehouse found while counting. Nothing is written to CAFCA or to
     * the product: the office enters it in CAFCA by hand. 201 made now, 200 the retry of a request that already
     * made it, 409 the uuid belongs to somebody else or `barcode_taken` (with the other product), 422 invalid.
     */
    public function storeSuggestions(Request $request, Product $product, ProductSuggestions $suggestions): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'brand' => ['nullable', 'string', 'max:100'],
            'source' => ['required', Rule::in(ProductSuggestion::SOURCES)],
        ]);

        [$rows, $created] = $suggestions->suggest($product, $request->user(), $data);

        return response()->json(['suggestions' => $rows->map(fn (ProductSuggestion $row) => [
            'id' => $row->id,
            'field' => $row->field,
            'value' => $row->value,
            'source' => $row->source,
            'status' => $row->status,
            'suggested_at' => $row->suggested_at->toIso8601String(),
        ])->values()->all()], $created ? 201 : 200);
    }

    /** MAG-21 S6: the photo of the article itself (multipart `photo`, an image up to 5 MB); answers with the product payload. */
    public function storePhoto(Request $request, Product $product): JsonResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        $product->addMediaFromRequest('photo')->withCustomProperties(['uploaded_by' => $request->user()->getAuthIdentifier()])->toMediaCollection('photos');

        return response()->json((new ProductResource($product->fresh(Product::PAYLOAD)))->resolve($request), 201);
    }

    public function summary(Request $request): JsonResponse
    {
        $since = $request->validate(['counted_since' => ['nullable', 'date_format:Y-m-d']])['counted_since'] ?? null;

        return response()->json([
            'total' => Product::where('is_active', true)->count(),
            // MAG-23 S6: counted by the combined last count (app or CAFCA), from the given day when there is one
            'counted' => LastCounted::scope(Product::where('is_active', true), 'counted', $since)->count(),
            'counted_today' => StockLevel::where('counted_at', '>=', today())->count(),
            'last_sync' => SyncRun::whereIn('status', ['ok', 'partial'])->latest('id')->first()?->finished_at?->toIso8601String(),
        ]);
    }
}
