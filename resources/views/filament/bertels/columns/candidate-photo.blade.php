{{-- MAG-17 B3: 40x40 thumbnail, or a dashed box with an image icon when the candidate has no photo. Styled in content-theme.blade.php. --}}
@php($media = $getRecord()->getFirstMedia('photos'))
<div class="bertels-photo-cell">
    @if ($media)
        <img src="{{ $media->getUrl() }}" alt="{{ __('magazijn.candidates.fields.photo') }}" class="bertels-photo" loading="lazy">
    @else
        <span class="bertels-photo bertels-photo-empty" role="img" aria-label="{{ __('magazijn.candidates.no_photo') }}">
            <x-filament::icon icon="heroicon-o-photo" class="bertels-photo-icon" />
        </span>
    @endif
</div>
