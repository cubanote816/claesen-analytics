{{-- MAG-30: the latest photo of the product on its Stock view; a click opens it large. --}}
@php($product = $getRecord())
@php($media = $product->getMedia('photos')->last())
@if ($media)
    <div class="bertels-photo-entry">
        <x-bertels.photo-viewer :id="'photo-product-'.$product->getKey()" :url="$media->getUrl()" :heading="$product->reference.' — '.$product->name">
            <img src="{{ $media->getUrl() }}" alt="{{ __('magazijn.suggestions.fields.photo') }}" class="bertels-photo bertels-photo-md" loading="lazy">
        </x-bertels.photo-viewer>
    </div>
@endif
