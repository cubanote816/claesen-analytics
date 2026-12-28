{{-- MAG-17 B3: 40x40 thumbnail, or a dashed box with an image icon when the candidate has no photo. MAG-30: a click opens it large. Styled in content-theme.blade.php. --}}
@php($record = $getRecord())
@php($media = $record->getFirstMedia('photos'))
<div class="bertels-photo-cell">
    @if ($media)
        <x-bertels.photo-viewer :id="'photo-candidate-'.$record->getKey()" :url="$media->getUrl()" :heading="$record->description">
            <img src="{{ $media->getUrl() }}" alt="{{ __('magazijn.candidates.fields.photo') }}" class="bertels-photo" loading="lazy">
        </x-bertels.photo-viewer>
    @else
        <span class="bertels-photo bertels-photo-empty" role="img" aria-label="{{ __('magazijn.candidates.no_photo') }}">
            <x-filament::icon icon="heroicon-o-photo" class="bertels-photo-icon" />
        </span>
    @endif
</div>
