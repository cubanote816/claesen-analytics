<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Magazijn\Exceptions\CandidateNotPendingException;
use Modules\Magazijn\Exceptions\ProductPhotoReadException;
use Modules\Magazijn\Http\Resources\CandidateResource;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Services\CandidateMatcher;
use Modules\Magazijn\Services\CandidateRegistry;
use Modules\Magazijn\Services\ProductPhotoAnalyzer;

/** MAG-11: products that are not in CAFCA, reported and counted from the app. Nothing here touches CAFCA. */
class CandidateController extends Controller
{
    private const WITH = ['latestCount.user', 'reporter', 'matchedProduct', 'media'];

    /** "Is het een van deze?": existing articles and pending candidates that look like the reported one. */
    public function suggest(Request $request, CandidateMatcher $matcher): JsonResponse
    {
        $data = $request->validate([
            'barcode' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
        ]);
        $filled = array_filter(array_map(static fn ($value) => trim((string) $value), $data), static fn (string $value) => $value !== '');
        abort_if($filled === [], 422, 'Give a barcode, a description or a reference to search with.');

        return response()->json(['suggestions' => $matcher->suggest(
            $filled['barcode'] ?? null, $filled['description'] ?? null, $filled['reference'] ?? null, $filled['supplier_reference'] ?? null,
        )]);
    }

    /**
     * MAG-15 S4: "Invullen met AI". 1–3 photos in, five fields out (null = not readable); nothing is stored,
     * the app uploads the same photos to the candidate it creates.
     */
    public function analyze(Request $request, ProductPhotoAnalyzer $analyzer): JsonResponse
    {
        if (! ProductPhotoAnalyzer::enabled()) {
            return response()->json(['error' => 'ai_disabled'], 503);
        }

        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:3'],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        try {
            return response()->json($analyzer->analyze($request->file('photos')));
        } catch (ProductPhotoReadException) {
            return response()->json(['error' => 'ai_failed'], 502);
        }
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Candidate::STATUSES)],
        ]);
        $search = addcslashes(trim($data['search'] ?? ''), '%_\\');

        return CandidateResource::collection(
            Candidate::with(self::WITH)
                ->when($search !== '', fn ($q) => $q->whereAny(['description', 'barcode', 'brand', 'supplier_reference'], 'like', "%$search%"))
                ->when(($data['status'] ?? null) !== null, fn ($q) => $q->where('status', $data['status']))
                ->orderByDesc('id')
                ->paginate(30)
        );
    }

    /**
     * 201 created, 200 the retry of a request that already made it, 409 the uuid belongs to somebody else.
     * MAG-32: 200 with `repeated: true` when the same reporter just reported the same article (unless `force`).
     */
    public function store(Request $request, CandidateRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'description' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'brand' => ['nullable', 'string', 'max:100'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
            'warehouse' => ['nullable', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:100'],
            // decimal: some material is counted by the metre (like StoreCountRequest)
            'quantity' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            // MAG-32 S3: report it as new even though it looks like a recent report of this user
            'force' => ['nullable', 'boolean'],
        ]);

        [$candidate, $created, $repeated] = $registry->report($request->user(), $data);

        return response()->json((new CandidateResource($candidate->load(self::WITH)))->resolve($request) + ['repeated' => $repeated], $created ? 201 : 200);
    }

    /** Countable while pending (409 `candidate_not_pending` otherwise). */
    public function storeCount(Request $request, Candidate $candidate, CandidateRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'client_uuid' => ['required', 'uuid'],
        ]);

        [, $created] = $registry->count($candidate, $request->user(), (string) $data['quantity'], $data['client_uuid']);

        return response()->json(new CandidateResource($candidate->fresh(self::WITH)), $created ? 201 : 200);
    }

    /** The photo is optional (S2): multipart `photo`, an image up to 5 MB, five per candidate, while pending. */
    public function storePhoto(Request $request, Candidate $candidate): JsonResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        throw_unless($candidate->isPending(), CandidateNotPendingException::class);
        abort_if($candidate->getMedia('photos')->count() >= Candidate::MAX_PHOTOS, 422, 'A candidate has at most '.Candidate::MAX_PHOTOS.' photos.');

        $candidate->addMediaFromRequest('photo')->toMediaCollection('photos');

        return response()->json(new CandidateResource($candidate->fresh(self::WITH)), 201);
    }
}
