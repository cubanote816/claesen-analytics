{{-- MAG-30: every photo of a new product (160px high); each opens its own image large. --}}
<div class="bertels-photo-entry">
    @foreach ($getRecord()->getMedia('photos') as $media)
        <x-bertels.photo-viewer :id="'photo-candidate-'.$getRecord()->getKey().'-'.$media->getKey()" :url="$media->getUrl()" :heading="$getRecord()->description">
            <img src="{{ $media->getUrl() }}" alt="{{ __('magazijn.candidates.fields.photo') }}" class="bertels-photo bertels-photo-md" loading="lazy">
        </x-bertels.photo-viewer>
    @endforeach
</div>
