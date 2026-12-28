<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MAG-28: the photos of products and candidates through /api — the app origin proxies only /api and /sanctum,
 * so the public `/storage` URL never reaches the phone. The file is chosen by the database (never by a path in
 * the request) and read from the media's own disk; nothing here redirects to /storage.
 */
class PhotoController extends Controller
{
    /** The latest `photos` file of the product (the same one `Product::apiPhotoUrl()` points at). */
    public function product(Product $product): StreamedResponse
    {
        return $this->stream($product->getMedia('photos')->last());
    }

    /** One `photos` file, only when it belongs to that candidate (another candidate's, a product's or unknown → 404). */
    public function candidate(Candidate $candidate, int $media): StreamedResponse
    {
        return $this->stream($candidate->media()->where('collection_name', 'photos')->whereKey($media)->first());
    }

    private function stream(?Media $media): StreamedResponse
    {
        abort_if($media === null, 404);

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            // The stored mime type is the only truth: the browser never sniffs another type
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
