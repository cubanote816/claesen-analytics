{{-- MAG-21: 40x40 thumbnail of the latest photo of the product (a suggestion row or a stock row), or a dashed box with an image icon. Styled in content-theme.blade.php. --}}
@php($record = $getRecord())
@php($media = ($record instanceof \Modules\Magazijn\Models\Product ? $record : $record->product)?->getMedia('photos')->last())
<div class="bertels-photo-cell">
    @if ($media)
        <img src="{{ $media->getUrl() }}" alt="{{ __('magazijn.suggestions.fields.photo') }}" class="bertels-photo" loading="lazy">
    @else
        <span class="bertels-photo bertels-photo-empty" role="img" aria-label="{{ __('magazijn.suggestions.no_photo') }}">
            <x-filament::icon icon="heroicon-o-photo" class="bertels-photo-icon" />
        </span>
    @endif
</div>
